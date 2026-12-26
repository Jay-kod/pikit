import { Capacitor } from '@capacitor/core';
import { PushNotifications } from '@capacitor/push-notifications';
import { api } from './api';
import { checkDevicePermissions, requestDevicePermission } from './devicePermissions';

const TOKEN_STORAGE_KEY = 'pikit_push_token';
const REGISTRATION_TIMEOUT_MS = 20000;

let listenersPromise = null;
let callbacks = {};
let registrationWaiter = null;

function settleRegistration(method, value) {
  if (!registrationWaiter) return;

  const waiter = registrationWaiter;
  registrationWaiter = null;
  window.clearTimeout(waiter.timeoutId);
  waiter[method](value);
}

function notifyRegistrationError(error) {
  if (registrationWaiter) {
    settleRegistration('reject', error);
    return;
  }

  callbacks.onRegistrationError?.(error);
}

async function saveRegistrationToken(token) {
  localStorage.setItem(TOKEN_STORAGE_KEY, token);

  try {
    await api.post('/devices', {
      token,
      platform: Capacitor.getPlatform(),
    });
    settleRegistration('resolve', true);
  } catch (error) {
    notifyRegistrationError(error);
  }
}

async function addPushListeners() {
  if (listenersPromise) return listenersPromise;

  listenersPromise = Promise.all([
    PushNotifications.addListener('registration', ({ value }) => {
      saveRegistrationToken(value).catch(notifyRegistrationError);
    }),
    PushNotifications.addListener('registrationError', ({ error }) => {
      notifyRegistrationError(new Error(error || 'Push notification registration failed.'));
    }),
    PushNotifications.addListener('pushNotificationReceived', (notification) => {
      callbacks.onNotificationReceived?.(notification);
    }),
    PushNotifications.addListener('pushNotificationActionPerformed', (action) => {
      callbacks.onNotificationAction?.(action.notification?.data || {});
    }),
  ]).catch((error) => {
    listenersPromise = null;
    throw error;
  });

  return listenersPromise;
}

async function registerDevice() {
  return new Promise((resolve, reject) => {
    const timeoutId = window.setTimeout(() => {
      settleRegistration('reject', new Error('Push registration timed out. Check the Firebase app configuration and try again.'));
    }, REGISTRATION_TIMEOUT_MS);

    registrationWaiter = { resolve, reject, timeoutId };
    PushNotifications.register().catch((error) => {
      settleRegistration('reject', error);
    });
  });
}

export async function getPushNotificationPermission() {
  if (!Capacitor.isNativePlatform()) {
    return { supported: false, permission: 'unsupported', mode: 'unsupported', firebaseConfigured: false };
  }

  const devicePerms = await checkDevicePermissions();
  return {
    supported: true,
    permission: devicePerms.notifications,
    mode: devicePerms.firebaseConfigured ? 'fcm' : 'local',
    firebaseConfigured: devicePerms.firebaseConfigured,
  };
}

export async function initializePushNotifications(handlers = {}) {
  callbacks = handlers;
  const status = await getPushNotificationPermission();

  if (!status.supported || status.permission !== 'granted') {
    return status;
  }

  // Never call Firebase PushNotifications.register() when Firebase is not configured
  // (missing google-services.json), otherwise Android throws/hangs until notification permission is disabled.
  if (!status.firebaseConfigured) {
    return { ...status, enabled: true, registered: false };
  }

  await addPushListeners();
  await registerDevice();

  return { ...status, enabled: true, registered: true };
}

export async function enablePushNotifications() {
  if (!Capacitor.isNativePlatform()) {
    return { supported: false, enabled: false, permission: 'unsupported', mode: 'unsupported' };
  }

  let devicePerms = await checkDevicePermissions();

  if (devicePerms.notifications !== 'granted') {
    devicePerms = await requestDevicePermission('notifications');
  }

  if (devicePerms.notifications !== 'granted') {
    return {
      supported: true,
      enabled: false,
      permission: devicePerms.notifications,
      mode: devicePerms.firebaseConfigured ? 'fcm' : 'local',
      firebaseConfigured: devicePerms.firebaseConfigured,
    };
  }

  if (!devicePerms.firebaseConfigured) {
    return {
      supported: true,
      enabled: true,
      permission: 'granted',
      mode: 'local',
      firebaseConfigured: false,
    };
  }

  await addPushListeners();
  await registerDevice();
  return {
    supported: true,
    enabled: true,
    permission: 'granted',
    mode: 'fcm',
    firebaseConfigured: true,
  };
}

export async function unregisterPushNotifications() {
  const token = localStorage.getItem(TOKEN_STORAGE_KEY);
  if (!token) return;

  let failure = null;

  try {
    await api.delete('/devices', { body: JSON.stringify({ token }) });
  } catch (error) {
    failure = error;
  }

  if (Capacitor.isNativePlatform()) {
    const devicePerms = await checkDevicePermissions();
    if (devicePerms.firebaseConfigured) {
      try {
        await PushNotifications.unregister();
      } catch (error) {
        failure ||= error;
      }
    }
  }

  localStorage.removeItem(TOKEN_STORAGE_KEY);

  if (failure) throw failure;
}
