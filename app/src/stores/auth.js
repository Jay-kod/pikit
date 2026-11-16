import { defineStore } from 'pinia';
import { ref, computed } from 'vue';

export const useAuthStore = defineStore('auth', () => {
  const token = ref(localStorage.getItem('pikit_token') || null);
  const user = ref(null);
  const isBiometricEnabled = ref(localStorage.getItem('pikit_biometric') === 'true');
  const hasSeenOnboarding = ref(localStorage.getItem('pikit_onboarding_seen') === 'true');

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

  function logout() {
    token.value = null;
    user.value = null;
    localStorage.removeItem('pikit_token');
  }

  return {
    token,
    user,
    isBiometricEnabled,
    hasSeenOnboarding,
    isAuthenticated,
    isProfileComplete,
    isRider,
    isAdmin,
    setToken,
    setUser,
    logout,
  };
});
