<template>
  <div class="screen-safe mx-auto flex max-w-md select-none flex-col justify-between bg-gradient-to-b from-emerald-50/70 via-slate-50 to-white px-5 py-6 text-gray-900 dark:from-emerald-950/25 dark:via-gray-950 dark:to-gray-950 dark:text-gray-100">
    <!-- Top Step Header Card -->
    <div class="rounded-3xl border border-emerald-100/90 bg-white/95 p-5 shadow-sm dark:border-emerald-900/50 dark:bg-gray-900/90">
      <div class="flex items-center justify-between gap-3">
        <div class="flex items-center gap-3">
          <img src="/pikit-mark.svg" alt="Pikit" class="h-11 w-11 shrink-0 rounded-2xl shadow-md shadow-emerald-900/15">
          <div>
            <span class="inline-flex items-center gap-1.5 rounded-full bg-emerald-50 px-2.5 py-0.5 text-[10px] font-bold uppercase tracking-wider text-emerald-800 dark:bg-emerald-950/70 dark:text-emerald-300">
              Step 1 · Profile
            </span>
            <p class="mt-0.5 text-[11px] font-semibold text-gray-500 dark:text-gray-400">Contact verification</p>
          </div>
        </div>
      </div>

      <h1 class="mt-4 text-2xl font-extrabold tracking-tight text-gray-900 dark:text-white">What's your phone number?</h1>
      <p class="mt-1 text-xs leading-relaxed text-gray-500 dark:text-gray-400">Riders use this to contact you when your goods are collected.</p>
    </div>

    <!-- Form Area -->
    <div class="my-auto py-5">
      <div class="rounded-3xl border border-gray-200/80 bg-white p-5 shadow-md shadow-slate-900/5 dark:border-gray-800 dark:bg-gray-900">
        <!-- User badge -->
        <div v-if="authStore.user" class="mb-5 flex items-center gap-3 rounded-2xl border border-emerald-100 bg-emerald-50/50 p-3.5 dark:border-emerald-900/50 dark:bg-emerald-950/30">
          <img
            v-if="authStore.user.avatar_url"
            :src="authStore.user.avatar_url"
            alt="Avatar"
            class="h-10 w-10 shrink-0 rounded-full border border-emerald-200 object-cover dark:border-emerald-800"
          />
          <div v-else class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-emerald-700 font-bold text-white">
            {{ authStore.user.name?.charAt(0) || 'U' }}
          </div>
          <div class="min-w-0">
            <p class="truncate text-xs font-bold text-gray-900 dark:text-gray-100">{{ authStore.user.name }}</p>
            <p class="truncate text-[11px] text-gray-500 dark:text-gray-400">{{ authStore.user.email }}</p>
          </div>
        </div>

        <!-- Phone Input -->
        <div class="space-y-4">
          <div>
            <label class="mb-1.5 block text-xs font-semibold text-gray-700 dark:text-gray-300">Phone Number</label>
            <div class="relative">
              <span class="pointer-events-none absolute inset-y-0 left-0 flex select-none items-center pl-3.5 text-xs font-semibold text-gray-500 dark:text-gray-400">
                +234
              </span>
              <input
                v-model="phone"
                type="tel"
                placeholder="801 234 5678"
                class="min-h-12 w-full rounded-xl border border-gray-200 bg-white py-3 pl-14 pr-4 text-base font-semibold text-gray-900 transition focus:border-emerald-600 focus:outline-none focus:ring-2 focus:ring-emerald-600/15 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-100"
              />
            </div>
            <p v-if="phoneError" class="mt-1.5 text-[11px] font-medium text-red-600 dark:text-red-400">{{ phoneError }}</p>
          </div>
        </div>
      </div>
    </div>

    <!-- Bottom Submit Button -->
    <div class="pb-2">
      <button
        @click="handleSubmit"
        :disabled="isLoading"
        class="flex min-h-12 w-full items-center justify-center gap-2 rounded-2xl bg-emerald-700 px-4 py-3.5 text-sm font-bold text-white shadow-lg shadow-emerald-700/20 transition hover:bg-emerald-800 active:scale-[0.99] disabled:cursor-not-allowed disabled:opacity-50"
      >
        <div v-if="isLoading" class="h-4 w-4 animate-spin rounded-full border-2 border-white/40 border-t-white"></div>
        <span>{{ isLoading ? 'Saving profile...' : 'Continue' }}</span>
      </button>
      <button
        v-if="showVerificationSimulation"
        type="button"
        :disabled="isLoading"
        class="mt-3 min-h-11 w-full rounded-2xl border border-amber-300 bg-amber-50 px-4 py-3 text-xs font-bold text-amber-900 hover:bg-amber-100 active:bg-amber-200 disabled:cursor-not-allowed disabled:opacity-50 dark:border-amber-900 dark:bg-amber-950/40 dark:text-amber-200"
        @click="handleSimulate"
      >
        {{ isLoading ? 'Simulating...' : 'Simulate phone verification' }}
      </button>
    </div>
  </div>
</template>

<script setup>
import { ref } from 'vue';
import { useRouter } from 'vue-router';
import { useAuthStore } from '../stores/auth';
import { isPrototypeVerificationSimulationEnabled } from '../services/auth';

const router = useRouter();
const authStore = useAuthStore();
const phone = ref('');
const phoneError = ref('');
const isLoading = ref(false);
const showVerificationSimulation = isPrototypeVerificationSimulationEnabled;

function formatPhone() {
  const raw = phone.value.replace(/\s+/g, '');
  if (!raw) return null;

  let formatted = raw;
  if (!formatted.startsWith('+')) {
    if (formatted.startsWith('0')) {
      formatted = '+234' + formatted.substring(1);
    } else if (formatted.startsWith('234')) {
      formatted = '+' + formatted;
    } else {
      formatted = '+234' + formatted;
    }
  }

  return formatted.length >= 13 ? formatted : null;
}

async function handleSubmit() {
  phoneError.value = '';
  const formatted = formatPhone();
  if (!phone.value.replace(/\s+/g, '')) {
    phoneError.value = 'Please enter your phone number';
    return;
  }
  if (!formatted) {
    phoneError.value = 'Please enter a valid 10 or 11 digit phone number';
    return;
  }

  isLoading.value = true;
  try {
    await authStore.updateProfile(formatted);

    // After profile, offer fingerprint if not asked yet
    if (!authStore.isBiometricPromptCompleted) {
      router.replace({ name: 'biometric-prompt' });
    } else {
      router.replace({ name: authStore.isRider ? 'rider-home' : 'home' });
    }
  } catch (err) {
    phoneError.value = err.errors?.phone?.[0]
      || err.serverMessage
      || err.message
      || 'Failed to update phone number. Please try again.';
  } finally {
    isLoading.value = false;
  }
}

async function handleSimulate() {
  phoneError.value = '';
  const formatted = formatPhone();
  if (!phone.value.replace(/\s+/g, '')) {
    phoneError.value = 'Please enter your phone number';
    return;
  }
  if (!formatted) {
    phoneError.value = 'Please enter a valid 10 or 11 digit phone number';
    return;
  }

  isLoading.value = true;
  try {
    await authStore.simulatePhoneVerification(formatted);
    if (!authStore.isBiometricPromptCompleted) {
      router.replace({ name: 'biometric-prompt' });
    } else {
      router.replace({ name: authStore.isRider ? 'rider-home' : 'home' });
    }
  } catch (err) {
    phoneError.value = err.errors?.phone?.[0]
      || err.serverMessage
      || err.message
      || 'Failed to simulate phone verification. Please try again.';
  } finally {
    isLoading.value = false;
  }
}
</script>
