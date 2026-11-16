import { defineStore } from 'pinia';
import { ref, computed } from 'vue';
import { api } from '../services/api';
import { authService } from '../services/auth';

export const useAuthStore = defineStore('auth', () => {
  const token = ref(localStorage.getItem('pikit_token') || null);
  const user = ref(null);
  const isBiometricEnabled = ref(localStorage.getItem('pikit_biometric') === 'true');
  const hasSeenOnboarding = ref(localStorage.getItem('pikit_onboarding_seen') === 'true');
  const isBiometricPromptCompleted = ref(localStorage.getItem('pikit_biometric_asked') === 'true');

  const isAuthenticated = computed(() => !!token.value);
  const isProfileComplete = computed(() => !!user.value?.profile_completed_at);
  const isRider = computed(() => user.value?.role === 'rider');
  const isAdmin = computed(() => user.value?.role === 'admin');

  function setToken(newToken) {
    token.value = newToken;
    if (newToken) {
      localStorage.setItem('pikit_token', newToken);
    } else {
      localStorage.removeItem('pikit_token');
    }
  }

  function setUser(userData) {
    user.value = userData;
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

  async function loginWithGoogle() {
    const res = await authService.loginWithGoogle();
    setToken(res.token);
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

  async function logout() {
    try {
      if (token.value) {
        await api.post('/auth/logout').catch(() => {});
      }
    } finally {
      setToken(null);
      setUser(null);
      await authService.clearSecureToken();
    }
  }

  return {
    token,
    user,
    isBiometricEnabled,
    hasSeenOnboarding,
    isBiometricPromptCompleted,
    isAuthenticated,
    isProfileComplete,
    isRider,
    isAdmin,
    setToken,
    setUser,
    setOnboardingSeen,
    setBiometricAsked,
    fetchUser,
    loginWithGoogle,
    updateProfile,
    logout,
  };
});
