import { Capacitor, registerPlugin } from '@capacitor/core';

const DevicePermissions = registerPlugin('DevicePermissions');

export const REQUIRED_PERMISSIONS = [
  {
    key: 'notifications',
    title: 'Notifications',
    shortTitle: 'Notifications',
    description: 'Receive instant delivery status alerts, OTP notices, and app updates in your phone notification bar.',
    customerNote: 'Get notified the moment your parcel is picked up, arriving, or verified.',
    riderNote: 'Receive new depot assignments, cancellation alerts, and dispatch announcements.',
    required: true,
  },
  {
    key: 'camera',
    title: 'Camera',
    shortTitle: 'Camera',
    description: 'Take live photos for ID clearance, pickup verification, and proof of delivery.',
    customerNote: 'Capture clear ID documents or parcel photos without leaving Pikit.',
    riderNote: 'Snap parcel pickup and drop-off confirmation photos directly on route.',
    required: true,
  },
  {
    key: 'location',
    title: 'Accurate location',
    shortTitle: 'Location',
    description: 'Detect your exact address for accurate pickup pins, fare quotes, and arrival times.',
    customerNote: 'Auto-fill your current pickup point accurately instead of typing every street.',
    riderNote: 'Share live route progress and navigate smoothly to pickup and drop-off depots.',
    required: true,
  },
  {
    key: 'photos',
    title: 'Photos & media',
    shortTitle: 'Photos',
    description: 'Choose saved ID documents, receipts, or profile pictures from your device gallery.',
    customerNote: 'Upload saved government ID photos or profile images cleanly.',
    riderNote: 'Attach clear waybill or clearance documents stored on your phone.',
    required: true,
  },
];

function mapWebPermissionState(state) {
  if (state === 'granted') return 'granted';
  if (state === 'denied') return 'denied';
  return 'prompt';
}

async function queryBrowserPermission(name) {
  if (!navigator?.permissions?.query) return 'prompt';

  try {
    const result = await navigator.permissions.query({ name });
    return mapWebPermissionState(result.state);
  } catch {
    return 'prompt';
  }
}

async function checkWebPermissions() {
  const notifications = typeof Notification === 'undefined'
    ? 'granted'
    : mapWebPermissionState(Notification.permission);
  const [camera, location] = await Promise.all([
    queryBrowserPermission('camera'),
    queryBrowserPermission('geolocation'),
  ]);

  return {
    notifications,
    camera,
    location,
    locationAccuracy: location === 'granted' ? 'precise' : 'none',
    photos: 'granted',
    firebaseConfigured: false,
    sdkInt: 0,
    isNative: false,
  };
}

export async function checkDevicePermissions() {
  if (!Capacitor.isNativePlatform()) {
    return checkWebPermissions();
  }

  try {
    const status = await DevicePermissions.checkAll();
    return {
      notifications: status.notifications || 'prompt',
      camera: status.camera || 'prompt',
      location: status.location || 'prompt',
      locationAccuracy: status.locationAccuracy || 'none',
      photos: status.photos || 'prompt',
      firebaseConfigured: Boolean(status.firebaseConfigured),
      sdkInt: Number(status.sdkInt || 0),
      isNative: true,
    };
  } catch {
    return {
      notifications: 'prompt',
      camera: 'prompt',
      location: 'prompt',
      locationAccuracy: 'none',
      photos: 'prompt',
      firebaseConfigured: false,
      sdkInt: 0,
      isNative: true,
    };
  }
}

export async function requestDevicePermission(key) {
  if (!Capacitor.isNativePlatform()) {
    try {
      if (key === 'notifications' && typeof Notification !== 'undefined') {
        await Notification.requestPermission();
      } else if (key === 'camera' && navigator?.mediaDevices?.getUserMedia) {
        const stream = await navigator.mediaDevices.getUserMedia({ video: true });
        stream.getTracks().forEach((track) => track.stop());
      } else if (key === 'location' && navigator?.geolocation) {
        await new Promise((resolve) => {
          navigator.geolocation.getCurrentPosition(resolve, resolve, {
            enableHighAccuracy: true,
            timeout: 8000,
          });
        });
      }
    } catch {
      // Fall through to status check
    }

    return checkWebPermissions();
  }

  const status = await DevicePermissions.requestPermission({ permission: key });
  return {
    notifications: status.notifications || 'prompt',
    camera: status.camera || 'prompt',
    location: status.location || 'prompt',
    locationAccuracy: status.locationAccuracy || 'none',
    photos: status.photos || 'prompt',
    firebaseConfigured: Boolean(status.firebaseConfigured),
    sdkInt: Number(status.sdkInt || 0),
    isNative: true,
  };
}

export async function requestAllCorePermissions() {
  if (!Capacitor.isNativePlatform()) {
    await requestDevicePermission('notifications');
    await requestDevicePermission('location');
    return checkWebPermissions();
  }

  const status = await DevicePermissions.requestCorePermissions();
  return {
    notifications: status.notifications || 'prompt',
    camera: status.camera || 'prompt',
    location: status.location || 'prompt',
    locationAccuracy: status.locationAccuracy || 'none',
    photos: status.photos || 'prompt',
    firebaseConfigured: Boolean(status.firebaseConfigured),
    sdkInt: Number(status.sdkInt || 0),
    isNative: true,
  };
}

export async function openDeviceAppSettings() {
  if (!Capacitor.isNativePlatform()) return { opened: false };
  return DevicePermissions.openAppSettings();
}

export async function showNativeLocalNotification({ id, title, body }) {
  if (!Capacitor.isNativePlatform()) return { shown: false };

  try {
    return await DevicePermissions.showLocalNotification({
      id: String(id || Date.now()),
      title: String(title || 'Pikit update'),
      body: String(body || ''),
    });
  } catch {
    return { shown: false };
  }
}

export async function exitAndroidApp() {
  if (!Capacitor.isNativePlatform()) return;

  try {
    await DevicePermissions.exitApp();
  } catch {
    // Ignore if platform plugin is unavailable
  }
}
