import { defineStore } from 'pinia';
import { ref, computed } from 'vue';
import { Capacitor } from '@capacitor/core';
import { api } from '../services/api';
import { authService } from '../services/auth';
import { unregisterPushNotifications } from '../services/pushNotifications';

const PENDING_VERIFICATION_KEY = 'pikit_pending_email_verification';
const BIOMETRIC_ROLES_KEY = 'pikit_biometric_roles';

function readPendingVerification() {
  try {
    const raw = sessionStorage.getItem(PENDING_VERIFICATION_KEY);
    return raw ? JSON.parse(raw) : null;
  } catch {
    return null;
  }
}

function readBiometricRoles() {
  try {
    const raw = localStorage.getItem(BIOMETRIC_ROLES_KEY);
    const parsed = raw ? JSON.parse(raw) : null;
    return {
      customer: Boolean(parsed?.customer),
      rider: Boolean(parsed?.rider),
    };
  } catch {
    return { customer: false, rider: false };
  }
}

function resolveUserRole(userData) {
  return (
    userData?.role === 'rider'
    || Boolean(userData?.is_rider)
    || Boolean(userData?.has_rider_profile)
  )
    ? 'rider'
    : 'customer';
}

export const useAuthStore = defineStore('auth', () => {
  const token = ref(localStorage.getItem('pikit_token') || sessionStorage.getItem('pikit_token') || null);
  const user = ref(null);
  const pendingEmailVerification = ref(readPendingVerification());
  const biometricRoles = ref(readBiometricRoles());
  const isBiometricEnabled = ref(
    localStorage.getItem('pikit_biometric') === 'true'
    || biometricRoles.value.customer
    || biometricRoles.value.rider
  );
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

  function persistBiometricRoles(nextRoles) {
    const normalized = {
      customer: Boolean(nextRoles?.customer),
      rider: Boolean(nextRoles?.rider),
    };
    biometricRoles.value = normalized;
    localStorage.setItem(BIOMETRIC_ROLES_KEY, JSON.stringify(normalized));
    const anyEnabled = normalized.customer || normalized.rider;
    isBiometricEnabled.value = anyEnabled;
    localStorage.setItem('pikit_biometric', anyEnabled ? 'true' : 'false');
  }

  function setToken(newToken, rememberMe = false, roleHint = null) {
    token.value = newToken;
    localStorage.removeItem('pikit_token');
    sessionStorage.removeItem('pikit_token');

    if (newToken) {
      const storage = rememberMe ? localStorage : sessionStorage;
      storage.setItem('pikit_token', newToken);

      const resolvedRole = roleHint || (user.value ? resolveUserRole(user.value) : null);
      if (Capacitor.isNativePlatform() && resolvedRole && (biometricRoles.value[resolvedRole] || isBiometricEnabled.value)) {
        authService.saveSecureToken(newToken, resolvedRole).catch(() => {});
        persistBiometricRoles({ ...biometricRoles.value, [resolvedRole]: true });
      }
    }
  }

  function setUser(userData) {
    user.value = userData;
    if (userData && token.value && Capacitor.isNativePlatform()) {
      const role = resolveUserRole(userData);
      if (biometricRoles.value[role] || isBiometricEnabled.value) {
        authService.saveSecureToken(token.value, role).catch(() => {});
        if (!biometricRoles.value[role]) {
          persistBiometricRoles({ ...biometricRoles.value, [role]: true });
        }
      }
    }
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
    const currentRole = user.value ? resolveUserRole(user.value) : null;
    if (currentRole) {
      persistBiometricRoles({ ...biometricRoles.value, [currentRole]: Boolean(enabled) });
    } else {
      isBiometricEnabled.value = Boolean(enabled);
      localStorage.setItem('pikit_biometric', enabled ? 'true' : 'false');
    }
  }

  function hasBiometricForRole(role) {
    if (!Capacitor.isNativePlatform()) return false;
    const normalized = role === 'rider' ? 'rider' : 'customer';
    if (biometricRoles.value[normalized]) return true;
    return isBiometricEnabled.value && !biometricRoles.value.customer && !biometricRoles.value.rider;
  }

  function resolveBiometricUnlockRole(preferredRole = null) {
    if (!Capacitor.isNativePlatform()) return null;
    if (preferredRole && biometricRoles.value[preferredRole]) {
      return preferredRole;
    }
    const opposite = preferredRole === 'rider' ? 'customer' : 'rider';
    if (biometricRoles.value[opposite]) {
      return opposite;
    }
    if (isBiometricEnabled.value) {
      return preferredRole === 'rider' ? 'rider' : 'customer';
    }
    return null;
  }

  async function enableBiometricLock() {
    const targetRole = resolveUserRole(user.value);
    const isAvailable = await authService.checkBiometricsAvailable();
    if (isAvailable) {
      await authService.promptBiometricUnlock(targetRole);
      if (token.value) {
        await authService.saveSecureToken(token.value, targetRole);
        localStorage.removeItem('pikit_token');
        sessionStorage.setItem('pikit_token', token.value);
      }
      persistBiometricRoles({ ...biometricRoles.value, [targetRole]: true });
      isBiometricPromptCompleted.value = true;
      localStorage.setItem('pikit_biometric_asked', 'true');
      return true;
    }

    if (!Capacitor.isNativePlatform()) {
      setBiometricAsked(true);
      return true;
    }

    throw new Error('A device biometric authenticator is not available. Enable one in your device settings first.');
  }

  async function disableBiometricLock() {
    const targetRole = user.value ? resolveUserRole(user.value) : null;
    await authService.clearSecureToken(targetRole);
    if (targetRole) {
      persistBiometricRoles({ ...biometricRoles.value, [targetRole]: false });
    } else {
      persistBiometricRoles({ customer: false, rider: false });
    }
    isBiometricPromptCompleted.value = true;
    localStorage.setItem('pikit_biometric_asked', 'true');
    if (token.value) {
      localStorage.setItem('pikit_token', token.value);
    }
  }

  async function restoreBiometricSession(preferredRole = null) {
    if (!Capacitor.isNativePlatform()) {
      throw new Error('Fingerprint unlock is only available in the Pikit mobile app.');
    }

    const targetRole = resolveBiometricUnlockRole(preferredRole);
    if (!targetRole) {
      throw new Error('No fingerprint sign-in saved yet. Sign in once and enable Device Lock in Account → Security.');
    }

    await authService.promptBiometricUnlock(targetRole);
    const stored = await authService.getSecureToken(targetRole);
    if (!stored) {
      persistBiometricRoles({ ...biometricRoles.value, [targetRole]: false });
      throw new Error('Your saved fingerprint session expired. Please sign in with email or Google.');
    }

    token.value = stored;
    localStorage.removeItem('pikit_token');
    sessionStorage.setItem('pikit_token', stored);
    await fetchUser();

    const actualRole = resolveUserRole(user.value);
    if (actualRole !== targetRole || !biometricRoles.value[actualRole]) {
      await authService.saveSecureToken(stored, actualRole).catch(() => {});
      persistBiometricRoles({
        ...biometricRoles.value,
        [targetRole]: targetRole === actualRole ? true : biometricRoles.value[targetRole],
        [actualRole]: true,
      });
    }

    return {
      role: actualRole,
      switchedRole: Boolean(preferredRole && actualRole !== preferredRole),
    };
  }

  async function lockSessionForTimeout() {
    const currentRole = user.value ? resolveUserRole(user.value) : null;
    clearPendingEmailVerification();
    setToken(null);
    setUser(null);
    await authService.clearSecureToken(currentRole);
    if (currentRole) {
      persistBiometricRoles({ ...biometricRoles.value, [currentRole]: false });
    } else {
      persistBiometricRoles({ customer: false, rider: false });
    }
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
    const currentRole = user.value ? resolveUserRole(user.value) : null;
    clearPendingEmailVerification();
    setToken(null);
    setUser(null);
    await authService.clearSecureToken(currentRole);
    if (currentRole) {
      persistBiometricRoles({ ...biometricRoles.value, [currentRole]: false });
    } else {
      persistBiometricRoles({ customer: false, rider: false });
    }
  }

  return {
    token,
    user,
    pendingEmailVerification,
    biometricRoles,
    isBiometricEnabled,
    hasSeenOnboarding,
    isBiometricPromptCompleted,
    isAuthenticated,
    isProfileComplete,
    isRider,
    riderStatus,
    isAdmin,
    canUseBiometricUnlock,
    hasBiometricForRole,
    resolveBiometricUnlockRole,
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
