<template>
  <div class="screen-safe mx-auto flex max-w-md select-none flex-col justify-between bg-gradient-to-b from-emerald-50/70 via-slate-50 to-white px-5 py-6 text-gray-900 dark:from-emerald-950/25 dark:via-gray-950 dark:to-gray-950 dark:text-gray-100">
    <!-- Top Brand Strip -->
    <header class="flex items-center justify-between gap-3 pt-1">
      <div class="flex items-center gap-2.5">
        <img src="/pikit-mark.svg" alt="Pikit" class="h-9 w-9 shrink-0 rounded-xl shadow-sm shadow-emerald-900/15">
        <div>
          <span class="block text-sm font-extrabold tracking-tight text-gray-900 dark:text-white">Pikit</span>
          <span class="block text-[10px] font-semibold text-gray-500 dark:text-gray-400">Account security</span>
        </div>
      </div>

      <span class="inline-flex items-center gap-1.5 rounded-full border border-emerald-200 bg-emerald-50 px-2.5 py-1 text-[11px] font-bold text-emerald-800 dark:border-emerald-900/70 dark:bg-emerald-950/50 dark:text-emerald-300">
        <span class="h-1.5 w-1.5 rounded-full bg-emerald-500" aria-hidden="true"></span>
        Quick unlock
      </span>
    </header>

    <!-- Centerpiece Security Card -->
    <main class="my-auto py-4">
      <div class="rounded-3xl border border-emerald-100/90 bg-white/95 p-6 shadow-md shadow-emerald-950/5 dark:border-emerald-900/50 dark:bg-gray-900/90">
        <div class="mx-auto flex h-20 w-20 items-center justify-center rounded-3xl bg-gradient-to-br from-emerald-50 to-emerald-100/80 text-emerald-700 shadow-sm ring-1 ring-emerald-200/80 dark:from-emerald-950/80 dark:to-emerald-900/50 dark:text-emerald-300 dark:ring-emerald-800/70">
          <svg class="h-11 w-11" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.6" d="M12 11c0 3.517-1.009 6.799-2.753 9.571m-3.44-2.04l.054-.09A13.916 13.916 0 008 11a4 4 0 118 0c0 1.017-.07 2.019-.203 3m-2.118 6.844A21.88 21.88 0 0015.171 17m3.839 1.132c.645-2.266.99-4.659.99-7.132A8 8 0 004.07 9m5.918 8.006A17.915 17.915 0 0112 19c.67 0 1.326-.05 1.967-.148" />
          </svg>
        </div>

        <h1 class="mt-5 text-center text-2xl font-extrabold tracking-tight text-gray-900 dark:text-white">
          Use fingerprint next time?
        </h1>
        <div class="mx-auto mt-2 max-w-[30ch] text-center text-xs leading-relaxed text-gray-500 dark:text-gray-400">
          Unlock Pikit instantly with your device's biometric sensor instead of signing in again each time.
        </div>

        <div class="mt-6 space-y-2.5">
          <div class="flex items-start gap-3 rounded-2xl border border-emerald-100 bg-emerald-50/60 p-3.5 dark:border-emerald-900/50 dark:bg-emerald-950/30">
            <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-xl bg-emerald-700 text-white shadow-xs" aria-hidden="true">
              <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z" />
              </svg>
            </span>
            <div class="min-w-0">
              <h2 class="text-xs font-bold text-gray-900 dark:text-gray-100">Protected by Hardware Keystore</h2>
              <p class="mt-0.5 text-[11px] leading-relaxed text-gray-600 dark:text-gray-300">
                Your login token stays encrypted inside your phone and never leaves your device.
              </p>
            </div>
          </div>

          <div class="flex items-start gap-3 rounded-2xl border border-gray-100 bg-gray-50/80 p-3.5 dark:border-gray-800 dark:bg-gray-800/50">
            <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-xl bg-white text-emerald-700 shadow-xs ring-1 ring-gray-200/80 dark:bg-gray-900 dark:text-emerald-300 dark:ring-gray-700" aria-hidden="true">
              <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" />
              </svg>
            </span>
            <div class="min-w-0">
              <h2 class="text-xs font-bold text-gray-900 dark:text-gray-100">Change anytime in Settings</h2>
              <p class="mt-0.5 text-[11px] leading-relaxed text-gray-500 dark:text-gray-400">
                You can turn biometric lock on or off whenever you like from Account settings.
              </p>
            </div>
          </div>
        </div>
      </div>
    </main>

    <!-- Actions -->
    <footer class="space-y-2.5 pb-2">
      <button
        type="button"
        :disabled="isLoading"
        class="flex min-h-12 w-full items-center justify-center gap-2 rounded-2xl bg-emerald-700 px-4 py-3.5 text-sm font-bold text-white shadow-lg shadow-emerald-700/20 transition hover:bg-emerald-800 active:scale-[0.99] disabled:cursor-not-allowed disabled:opacity-60"
        @click="enableBiometric"
      >
        <div v-if="isLoading" class="h-4 w-4 animate-spin rounded-full border-2 border-white/40 border-t-white"></div>
        <span>{{ isLoading ? 'Setting up biometric...' : 'Enable Fingerprint' }}</span>
      </button>

      <button
        type="button"
        :disabled="isLoading"
        class="flex min-h-12 w-full items-center justify-center rounded-2xl border border-gray-200 bg-white px-4 py-3 text-sm font-bold text-gray-700 transition hover:bg-gray-50 active:scale-[0.99] disabled:cursor-not-allowed disabled:opacity-60 dark:border-gray-800 dark:bg-gray-900 dark:text-gray-200 dark:hover:bg-gray-800"
        @click="skipBiometric"
      >
        <span>Not Now</span>
      </button>
    </footer>
  </div>
</template>

<script setup>
import { ref } from 'vue';
import { useRouter } from 'vue-router';
import { useAuthStore } from '../stores/auth';

const router = useRouter();
const authStore = useAuthStore();
const isLoading = ref(false);

async function enableBiometric() {
  isLoading.value = true;
  try {
    await authStore.enableBiometricLock();
  } catch (err) {
    console.warn('Biometric registration error or cancelled', err);
    authStore.setBiometricAsked(false);
  } finally {
    isLoading.value = false;
    router.replace({ name: authStore.isRider ? 'rider-home' : 'home' });
  }
}

function skipBiometric() {
  authStore.setBiometricAsked(false);
  router.replace({ name: authStore.isRider ? 'rider-home' : 'home' });
}
</script>
