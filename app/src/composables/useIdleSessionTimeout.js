import { computed, onUnmounted, ref, watch } from 'vue';

const LAST_ACTIVITY_STORAGE_KEY = 'pikit_last_activity_at';
const WARNING_WINDOW_SECONDS = 60;
const ACTIVITY_THROTTLE_MS = 5000;

export function useIdleSessionTimeout({ authStore, router, onTimeout = null }) {
  const showWarning = ref(false);
  const remainingSeconds = ref(WARNING_WINDOW_SECONDS);
  const isKeepingAlive = ref(false);

  let checkTimer = null;
  let lastRecordedAt = 0;
  let timingOut = false;

  const timeoutMinutes = computed(() => {
    const serverMinutes = Number(authStore.user?.session_timeout_minutes);
    if (Number.isFinite(serverMinutes) && serverMinutes >= 5) {
      return serverMinutes;
    }
    return authStore.isRider ? 60 : 30;
  });

  function readLastActivity() {
    try {
      const stored = Number(sessionStorage.getItem(LAST_ACTIVITY_STORAGE_KEY));
      return Number.isFinite(stored) && stored > 0 ? stored : Date.now();
    } catch {
      return lastRecordedAt || Date.now();
    }
  }

  function recordActivity(force = false) {
    if (!authStore.isAuthenticated) return;
    if (showWarning.value && !force) return;

    const now = Date.now();
    if (!force && now - lastRecordedAt < ACTIVITY_THROTTLE_MS) return;

    lastRecordedAt = now;
    try {
      sessionStorage.setItem(LAST_ACTIVITY_STORAGE_KEY, String(now));
    } catch {
      // Ignore storage errors
    }

    if (force) {
      showWarning.value = false;
      remainingSeconds.value = WARNING_WINDOW_SECONDS;
    }
  }

  async function expireSession() {
    if (timingOut || !authStore.isAuthenticated) return;
    timingOut = true;
    showWarning.value = false;

    try {
      try {
        sessionStorage.removeItem(LAST_ACTIVITY_STORAGE_KEY);
      } catch {
        // Ignore storage errors
      }
      if (typeof onTimeout === 'function') {
        await onTimeout();
      } else {
        await authStore.logout();
      }
      await router.replace({ name: 'login', query: { timeout: '1' } });
    } finally {
      timingOut = false;
    }
  }

  function evaluateIdleState() {
    if (!authStore.isAuthenticated || timingOut) {
      showWarning.value = false;
      return;
    }

    const timeoutMs = timeoutMinutes.value * 60 * 1000;
    const elapsedMs = Date.now() - readLastActivity();
    const remainingMs = timeoutMs - elapsedMs;

    if (remainingMs <= 0) {
      expireSession();
      return;
    }

    const secsLeft = Math.ceil(remainingMs / 1000);
    if (secsLeft <= WARNING_WINDOW_SECONDS) {
      remainingSeconds.value = secsLeft;
      showWarning.value = true;
    } else if (showWarning.value) {
      showWarning.value = false;
    }
  }

  async function staySignedIn() {
    if (isKeepingAlive.value) return;
    isKeepingAlive.value = true;
    try {
      await authStore.fetchUser();
      recordActivity(true);
    } catch (error) {
      if (error?.status === 401) {
        await expireSession();
      }
    } finally {
      isKeepingAlive.value = false;
    }
  }

  function handleUserEvent() {
    recordActivity(false);
  }

  function handleVisibilityChange() {
    if (document.visibilityState === 'visible') {
      evaluateIdleState();
    }
  }

  function handleServerTimeout() {
    expireSession();
  }

  function startListeners() {
    if (checkTimer) return;
    recordActivity(true);
    window.addEventListener('pointerdown', handleUserEvent, { passive: true });
    window.addEventListener('keydown', handleUserEvent, { passive: true });
    window.addEventListener('touchstart', handleUserEvent, { passive: true });
    window.addEventListener('scroll', handleUserEvent, { passive: true });
    document.addEventListener('visibilitychange', handleVisibilityChange);
    window.addEventListener('focus', evaluateIdleState);
    window.addEventListener('pikit:session-timeout', handleServerTimeout);
    checkTimer = window.setInterval(evaluateIdleState, 1000);
  }

  function stopListeners() {
    window.removeEventListener('pointerdown', handleUserEvent);
    window.removeEventListener('keydown', handleUserEvent);
    window.removeEventListener('touchstart', handleUserEvent);
    window.removeEventListener('scroll', handleUserEvent);
    document.removeEventListener('visibilitychange', handleVisibilityChange);
    window.removeEventListener('focus', evaluateIdleState);
    window.removeEventListener('pikit:session-timeout', handleServerTimeout);
    if (checkTimer) {
      window.clearInterval(checkTimer);
      checkTimer = null;
    }
    showWarning.value = false;
  }

  watch(
    () => authStore.isAuthenticated,
    (authenticated) => {
      if (authenticated) {
        startListeners();
      } else {
        stopListeners();
      }
    },
    { immediate: true },
  );

  onUnmounted(() => {
    stopListeners();
  });

  return {
    timeoutMinutes,
    showWarning,
    remainingSeconds,
    isKeepingAlive,
    staySignedIn,
    signOutForTimeout: expireSession,
  };
}
