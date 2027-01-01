<template>
  <div class="min-h-screen bg-slate-50 text-slate-900 dark:bg-slate-950 dark:text-slate-100">
    <AppNavigation v-if="route.meta.appShell" />
    <div :class="{ 'app-shell-content': route.meta.appShell }">
      <router-view />
    </div>
    <ActionNoticeHost />
    <FirstInstallPermissionsModal v-if="route.name !== 'onboarding'" />

    <Transition name="pikit-splash-fade">
      <div
        v-if="showSessionWarning"
        class="fixed inset-0 z-[150] flex items-center justify-center bg-slate-950/60 p-4 backdrop-blur-xs"
      >
        <article
          role="alertdialog"
          aria-modal="true"
          aria-labelledby="pikit-idle-title"
          aria-describedby="pikit-idle-desc"
          class="w-full max-w-sm rounded-3xl border border-amber-200 bg-white p-5 shadow-2xl dark:border-amber-900/70 dark:bg-slate-900"
        >
          <div class="flex items-start gap-3">
            <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-2xl bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-300" aria-hidden="true">
              <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 2m6-2a9 9 0 11-18 0 9 9 0 0118 0z" />
              </svg>
            </span>
            <div class="min-w-0 flex-1">
              <h2 id="pikit-idle-title" class="text-sm font-bold text-slate-900 dark:text-slate-100">Session timing out</h2>
              <div id="pikit-idle-desc" class="mt-1 text-xs leading-relaxed text-slate-600 dark:text-slate-300">
                For your security, you will be signed out after inactivity in
                <strong class="font-mono text-amber-700 dark:text-amber-300">{{ sessionRemainingSeconds }}s</strong>.
              </div>
            </div>
          </div>
          <div class="mt-5 flex gap-2.5">
            <button
              type="button"
              :disabled="isKeepingSessionAlive"
              class="min-h-11 flex-1 rounded-xl border border-slate-200 px-3 text-xs font-semibold text-slate-700 hover:bg-slate-50 disabled:opacity-50 dark:border-slate-700 dark:text-slate-200 dark:hover:bg-slate-800"
              @click="signOutForTimeout"
            >
              Sign out
            </button>
            <button
              type="button"
              :disabled="isKeepingSessionAlive"
              class="min-h-11 flex-1 rounded-xl bg-emerald-700 px-3 text-xs font-bold text-white hover:bg-emerald-800 disabled:opacity-60"
              @click="staySignedIn"
            >
              {{ isKeepingSessionAlive ? 'Refreshing...' : 'Stay signed in' }}
            </button>
          </div>
        </article>
      </div>
    </Transition>

    <Transition name="pikit-splash-fade">
      <div
        v-if="showExitPrompt"
        role="status"
        aria-live="polite"
        class="pointer-events-none fixed inset-x-0 bottom-[calc(5.25rem+env(safe-area-inset-bottom))] z-[140] flex justify-center px-4"
      >
        <div class="rounded-full bg-slate-900/95 px-4 py-2.5 text-xs font-semibold text-white shadow-lg ring-1 ring-white/10 dark:bg-slate-800">
          Press back again to exit Pikit
        </div>
      </div>
    </Transition>
    <Transition name="pikit-splash-fade">
      <SplashIntro v-if="showSplashIntro" />
    </Transition>
  </div>
</template>

<script setup>
import { onMounted, onUnmounted, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import AppNavigation from './components/navigation/AppNavigation.vue';
import ActionNoticeHost from './components/common/ActionNoticeHost.vue';
import FirstInstallPermissionsModal from './components/common/FirstInstallPermissionsModal.vue';
import SplashIntro from './components/common/SplashIntro.vue';
import { reportAppInstallation } from './services/appInstallation';
import { exitAndroidApp } from './services/devicePermissions';
import { initializePushNotifications } from './services/pushNotifications';
import { useIdleSessionTimeout } from './composables/useIdleSessionTimeout';
import { useAuthStore } from './stores/auth';
import { useNotificationsStore } from './stores/notifications';
import { usePermissionsStore } from './stores/permissions';
import { useThemeStore } from './stores/theme';

const route = useRoute();
const router = useRouter();
const authStore = useAuthStore();
const notificationsStore = useNotificationsStore();
const permissionsStore = usePermissionsStore();
const {
  showWarning: showSessionWarning,
  remainingSeconds: sessionRemainingSeconds,
  isKeepingAlive: isKeepingSessionAlive,
  staySignedIn,
  signOutForTimeout,
} = useIdleSessionTimeout({ authStore, router });
const showSplashIntro = ref(true);
const showExitPrompt = ref(false);
const ROOT_ROUTE_NAMES = new Set(['home', 'rider-home', 'login', 'onboarding']);
const EXIT_WINDOW_MS = 2200;
let lastBackPressAt = 0;
let exitPromptTimer = null;
useThemeStore().initialize();
const editableControlSelector = 'input:not([type="button"]):not([type="submit"]):not([type="reset"]):not([type="checkbox"]):not([type="radio"]):not([type="hidden"]), textarea, select, [contenteditable]:not([contenteditable="false"]), gmp-place-autocomplete';
let focusScrollTimeout = null;
let focusOutTimeout = null;
let viewportHeightAtRest = window.visualViewport?.height || window.innerHeight;
let keyboardViewportShrunk = false;

function isEditableControl(target) {
  return target instanceof HTMLElement && target.matches(editableControlSelector);
}

function scrollFocusedControlIntoView(behavior = 'auto') {
  const control = document.activeElement;
  if (!isEditableControl(control)) return;

  const viewport = window.visualViewport;
  const viewportTop = viewport?.offsetTop || 0;
  const viewportBottom = viewportTop + (viewport?.height || window.innerHeight);
  const stickyHeader = document.querySelector('header.sticky');
  const headerBottom = stickyHeader?.getBoundingClientRect().bottom || viewportTop;
  const visibleTop = Math.max(viewportTop + 12, headerBottom + 12);
  const visibleBottom = viewportBottom - 32;
  const bounds = control.getBoundingClientRect();

  let scrollBy = 0;
  if (bounds.height > visibleBottom - visibleTop || bounds.top < visibleTop) {
    scrollBy = bounds.top - visibleTop;
  } else if (bounds.bottom > visibleBottom) {
    scrollBy = bounds.bottom - visibleBottom;
  }

  if (scrollBy) {
    window.scrollBy({ top: scrollBy, behavior });
  }
}

function handleEditableFocus(event) {
  if (!isEditableControl(event.target)) return;

  window.clearTimeout(focusOutTimeout);
  viewportHeightAtRest = Math.max(viewportHeightAtRest, window.visualViewport?.height || window.innerHeight);
  document.documentElement.classList.add('pikit-keyboard-open');
  window.requestAnimationFrame(() => scrollFocusedControlIntoView('smooth'));
  focusScrollTimeout = window.setTimeout(() => scrollFocusedControlIntoView('auto'), 300);
}

function handleEditableBlur() {
  window.clearTimeout(focusScrollTimeout);
  focusOutTimeout = window.setTimeout(() => {
    if (!isEditableControl(document.activeElement)) {
      document.documentElement.classList.remove('pikit-keyboard-open');
    }
  }, 100);
}

function handleKeyboardViewportResize() {
  const currentHeight = window.visualViewport?.height || window.innerHeight;
  const controlIsFocused = isEditableControl(document.activeElement);

  if (controlIsFocused && currentHeight < viewportHeightAtRest - 120) {
    keyboardViewportShrunk = true;
    document.documentElement.classList.add('pikit-keyboard-open');
  } else if (keyboardViewportShrunk && currentHeight >= viewportHeightAtRest - 80) {
    keyboardViewportShrunk = false;
    viewportHeightAtRest = currentHeight;
    document.documentElement.classList.remove('pikit-keyboard-open');
  } else if (!controlIsFocused && !keyboardViewportShrunk) {
    viewportHeightAtRest = currentHeight;
    document.documentElement.classList.remove('pikit-keyboard-open');
  }

  if (document.documentElement.classList.contains('pikit-keyboard-open')) {
    window.requestAnimationFrame(() => scrollFocusedControlIntoView('auto'));
  }
}

async function openPushNotification(data) {
  await router.isReady();
  if (data.job_id) {
    await router.push({ name: authStore.isRider ? 'rider-job-detail' : 'job-detail', params: { id: data.job_id } });
  } else if (data.section) {
    await router.push({ name: 'account-section', params: { section: data.section } });
  } else {
    await router.push({ name: 'notifications' });
  }

  if (data.notification_id) {
    await notificationsStore.markAsRead(data.notification_id);
  }
}

watch(() => authStore.isAuthenticated, (isAuthenticated) => {
  if (!isAuthenticated) return;

  initializePushNotifications({
    onNotificationReceived: () => {
      notificationsStore.fetchNotifications();
    },
    onNotificationAction: (data) => {
      openPushNotification(data).catch((error) => {
        console.error('Could not open the selected push notification.', error);
      });
    },
    onRegistrationError: (error) => {
      console.error('Could not register this device for push notifications.', error);
    },
  }).catch((error) => {
    console.error('Could not initialize push notifications.', error);
  });
}, { immediate: true });

function reportInstallation() {
  reportAppInstallation().catch((error) => {
    console.error('Could not report this app installation to the API.', error);
  });
}

function clearExitPrompt() {
  lastBackPressAt = 0;
  showExitPrompt.value = false;
  if (exitPromptTimer) {
    window.clearTimeout(exitPromptTimer);
    exitPromptTimer = null;
  }
}

function fallbackRouteForCurrent() {
  const name = String(route.name || '');
  if (name === 'rider-job-detail') return { name: 'rider-home' };
  if (name === 'job-detail' || name === 'create-job') return { name: 'home' };
  if (name === 'account-section') return { name: 'account' };
  if (name === 'verify-email' || name === 'reset-password') return { name: 'login' };
  if (authStore.isAuthenticated) {
    return { name: authStore.isRider ? 'rider-home' : 'home' };
  }
  return { name: 'login' };
}

async function handleAndroidBack() {
  const interceptEvent = new CustomEvent('pikit:back-intercept', { cancelable: true });
  window.dispatchEvent(interceptEvent);
  if (interceptEvent.defaultPrevented) {
    clearExitPrompt();
    return;
  }

  const currentName = String(route.name || '');
  if (!ROOT_ROUTE_NAMES.has(currentName)) {
    clearExitPrompt();
    if (window.history.state?.back) {
      router.back();
    } else {
      await router.replace(fallbackRouteForCurrent());
    }
    return;
  }

  const now = Date.now();
  if (lastBackPressAt && now - lastBackPressAt < EXIT_WINDOW_MS) {
    clearExitPrompt();
    await exitAndroidApp();
    return;
  }

  lastBackPressAt = now;
  showExitPrompt.value = true;
  if (exitPromptTimer) window.clearTimeout(exitPromptTimer);
  exitPromptTimer = window.setTimeout(() => {
    clearExitPrompt();
  }, EXIT_WINDOW_MS);
}

watch(() => route.fullPath, () => {
  clearExitPrompt();
});

function handleAppVisibilityRefresh() {
  if (document.visibilityState === 'hidden') return;
  permissionsStore.refresh().catch(() => {});
}

onMounted(async () => {
  document.addEventListener('focusin', handleEditableFocus);
  document.addEventListener('focusout', handleEditableBlur);
  document.addEventListener('visibilitychange', handleAppVisibilityRefresh);
  window.addEventListener('focus', handleAppVisibilityRefresh);
  window.addEventListener('resize', handleKeyboardViewportResize);
  window.visualViewport?.addEventListener('resize', handleKeyboardViewportResize);
  window.addEventListener('pikit:android-back', handleAndroidBack);
  reportInstallation();
  permissionsStore.refresh().catch(() => {});
  window.addEventListener('online', reportInstallation);

  const reducedMotion = window.matchMedia?.('(prefers-reduced-motion: reduce)').matches;
  const minSplashDelay = reducedMotion
    ? Promise.resolve()
    : new Promise((resolve) => window.setTimeout(resolve, 450));

  try {
    await Promise.all([router.isReady(), minSplashDelay]);
  } catch (error) {
    console.error('Initial navigation failed while the splash intro was showing.', error);
  }

  showSplashIntro.value = false;
});

onUnmounted(() => {
  document.removeEventListener('focusin', handleEditableFocus);
  document.removeEventListener('focusout', handleEditableBlur);
  document.removeEventListener('visibilitychange', handleAppVisibilityRefresh);
  window.removeEventListener('focus', handleAppVisibilityRefresh);
  window.removeEventListener('resize', handleKeyboardViewportResize);
  window.visualViewport?.removeEventListener('resize', handleKeyboardViewportResize);
  window.removeEventListener('pikit:android-back', handleAndroidBack);
  window.removeEventListener('online', reportInstallation);
  window.clearTimeout(focusScrollTimeout);
  window.clearTimeout(focusOutTimeout);
  clearExitPrompt();
  document.documentElement.classList.remove('pikit-keyboard-open');
});
</script>

<style>
.pikit-splash-fade-leave-active {
  will-change: opacity;
  transition: opacity 220ms cubic-bezier(0.22, 1, 0.36, 1);
}

.pikit-splash-fade-leave-to {
  opacity: 0;
}

@media (prefers-reduced-motion: reduce) {
  .pikit-splash-fade-leave-active {
    transition: none;
  }
}
</style>
