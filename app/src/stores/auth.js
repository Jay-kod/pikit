import { defineStore } from 'pinia';
import { ref, computed } from 'vue';
import { Capacitor } from '@capacitor/core';
import { api } from '../services/api';
import { authService } from '../services/auth';
import { unregisterPushNotifications } from '../services/pushNotifications';

const PENDING_VERIFICATION_KEY = 'pikit_pending_email_verification';

function readPendingVerification() {
  try {
    const raw = sessionStorage.getItem(PENDING_VERIFICATION_KEY);
    return raw ? JSON.parse(raw) : null;
  } catch {
    return null;
  }
}

export const useAuthStore = defineStore('auth', () => {
  const token = ref(localStorage.getItem('pikit_token') || sessionStorage.getItem('pikit_token') || null);
  const user = ref(null);
  const pendingEmailVerification = ref(readPendingVerification());
  const isBiometricEnabled = ref(localStorage.getItem('pikit_biometric') === 'true');
  const hasSeenOnboarding = ref(localStorage.getItem('pikit_onboarding_seen') === 'true');
  const isBiometricPromptCompleted = ref(localStorage.getItem('pikit_biometric_asked') === 'true');

  const isAuthenticated = computed(() => !!token.value);
  const isProfileComplete = computed(() => !!user.value?.profile_completed_at);
  const isRider = computed(() =>
    user.value?.role === 'rider'
    || Boolean(user.value?.is_rider)
    || Boolean(user.value?.has_rider_profile)
  );
  const riderStatus = computed(() => user.value?.rider_status || null);
  const isAdmin = computed(() => user.value?.role === 'admin');
  const canUseBiometricUnlock = computed(() => Capacitor.isNativePlatform() && isBiometricEnabled.value);

  function setToken(newToken, rememberMe = false) {
    token.value = newToken;
    localStorage.removeItem('pikit_token');
    sessionStorage.removeItem('pikit_token');

    if (newToken) {
      const storage = rememberMe ? localStorage : sessionStorage;
      storage.setItem('pikit_token', newToken);

      if (Capacitor.isNativePlatform() && isBiometricEnabled.value) {
        authService.saveSecureToken(newToken).catch(() => {});
      }
    }
  }

  function setUser(userData) {
    user.value = userData;
  }

  function setPendingEmailVerification(challenge) {
    pendingEmailVerification.value = challenge;
    if (challenge) {
      sessionStorage.setItem(PENDING_VERIFICATION_KEY, JSON.stringify(challenge));
    } else {
      sessionStorage.removeItem(PENDING_VERIFICATION_KEY);
    }
  }

  function clearPendingEmailVerification() {
    setPendingEmailVerification(null);
  }

  function setOnboardingSeen() {
    hasSeenOnboarding.value = true;
    localStorage.setItem('pikit_onboarding_seen', 'true');
  }

  function setBiometricAsked(enabled = false) {
    isBiometricPromptCompleted.value = true;
    localStorage.setItem('pikit_biometric_asked', 'true');
    isBiometricEnabled.value = enabled;
    localStorage.setItem('pikit_biometric', enabled ? 'true' : 'false');
  }

  async function enableBiometricLock() {
    const isAvailable = await authService.checkBiometricsAvailable();
    if (isAvailable) {
      await authService.promptBiometricUnlock();
      if (token.value) {
        await authService.saveSecureToken(token.value);
        localStorage.removeItem('pikit_token');
        sessionStorage.setItem('pikit_token', token.value);
      }
      setBiometricAsked(true);
      return true;
    }

    if (!Capacitor.isNativePlatform()) {
      setBiometricAsked(true);
      return true;
    }

    throw new Error('A device biometric authenticator is not available. Enable one in your device settings first.');
  }

  async function disableBiometricLock() {
    setBiometricAsked(false);
    await authService.clearSecureToken();
    if (token.value) {
      localStorage.setItem('pikit_token', token.value);
    }
  }

  async function restoreBiometricSession() {
    if (!Capacitor.isNativePlatform() || !isBiometricEnabled.value) {
      throw new Error('Fingerprint unlock is not enabled on this device.');
    }
    await authService.promptBiometricUnlock();
    const stored = await authService.getSecureToken();
    if (!stored) {
      throw new Error('No saved fingerprint session found. Please sign in with your email or Google account.');
    }
    token.value = stored;
    localStorage.removeItem('pikit_token');
    sessionStorage.setItem('pikit_token', stored);
    return true;
  }

  async function lockSessionForTimeout() {
    clearPendingEmailVerification();
    setToken(null);
    setUser(null);
    await authService.clearSecureToken();
  }

  async function fetchUser() {
    if (!token.value) return null;
    try {
      const res = await api.get('/me');
      user.value = res.data;
      return user.value;
    } catch (err) {
      if (err.status === 401) {
        logout();
      }
      throw err;
    }
  }

  async function loginWithGoogle(rememberMe = false) {
    const res = await authService.loginWithGoogle();
    setToken(res.token, rememberMe);
    setUser(res.user);
    return res;
  }

  async function loginWithEmail(email, password, rememberMe = false, accountType = null) {
    const res = await authService.loginWithEmail(email, password, accountType);
    if (res?.requires_email_verification) {
      setPendingEmailVerification({
        ...res,
        remember_me: rememberMe,
        otp_sent: false,
      });
      return res;
    }

    clearPendingEmailVerification();
    setToken(res.token, rememberMe);
    setUser(res.user);
    return res;
  }

  async function sendEmailVerificationOtp() {
    const tokenValue = pendingEmailVerification.value?.verification_token;
    if (!tokenValue) {
      throw new Error('Your verification session expired. Please sign in again.');
    }

    const res = await authService.sendEmailVerificationOtp(tokenValue);
    setPendingEmailVerification({
      ...pendingEmailVerification.value,
      otp_sent: true,
      masked_email: res.masked_email || pendingEmailVerification.value.masked_email,
    });
    return res;
  }

  async function verifyEmailVerificationOtp(code) {
    const pending = pendingEmailVerification.value;
    if (!pending?.verification_token) {
      throw new Error('Your verification session expired. Please sign in again.');
    }

    const res = await authService.verifyEmailVerificationOtp(pending.verification_token, code);
    const rememberMe = Boolean(pending.remember_me);
    clearPendingEmailVerification();
    setToken(res.token, rememberMe);
    setUser(res.user);
    return res;
  }

  async function simulateEmailVerification(email, password, rememberMe = false) {
    const res = await authService.simulateEmailVerification(email, password);
    setToken(res.token, rememberMe);
    setUser(res.user);
    return res;
  }

  async function loginWithTestCustomer(rememberMe = false) {
    const res = await authService.loginWithTestCustomer();
    setToken(res.token, rememberMe);
    setUser(res.user);
    return res;
  }

  async function updateProfile(phone, name = null) {
    const payload = { phone };
    if (name) payload.name = name;

    const res = await api.patch('/me', payload);
    setUser(res.user);
    return res;
  }

  async function simulatePhoneVerification(phone) {
    const res = await authService.simulatePhoneVerification(phone);
    setUser(res.user);
    return res;
  }

  async function logout() {
    try {
      await unregisterPushNotifications();
    } catch (error) {
      console.error('Could not unregister push notifications before sign-out.', error);
    }

    try {
      if (token.value) {
        await api.post('/auth/logout').catch(() => {});
      }
    } finally {
      await clearLocalAuth();
    }
  }

  async function deactivateAccount() {
    try {
      await unregisterPushNotifications();
    } catch (error) {
      console.error('Could not unregister push notifications before account deactivation.', error);
    }

    await api.delete('/me');
    await clearLocalAuth();
  }

  async function clearLocalAuth() {
    clearPendingEmailVerification();
    setToken(null);
    setUser(null);
    await authService.clearSecureToken();
  }

  return {
    token,
    user,
    pendingEmailVerification,
    isBiometricEnabled,
    hasSeenOnboarding,
    isBiometricPromptCompleted,
    isAuthenticated,
    isProfileComplete,
    isRider,
    riderStatus,
    isAdmin,
    canUseBiometricUnlock,
    setToken,
    setUser,
    setPendingEmailVerification,
    clearPendingEmailVerification,
    setOnboardingSeen,
    setBiometricAsked,
    enableBiometricLock,
    disableBiometricLock,
    restoreBiometricSession,
    lockSessionForTimeout,
    fetchUser,
    loginWithGoogle,
    loginWithEmail,
    sendEmailVerificationOtp,
    verifyEmailVerificationOtp,
    simulateEmailVerification,
    loginWithTestCustomer,
    updateProfile,
    simulatePhoneVerification,
    logout,
    deactivateAccount,
  };
});
