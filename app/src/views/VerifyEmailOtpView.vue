<template>
  <div class="screen-safe mx-auto flex max-w-md flex-col justify-between bg-gradient-to-b from-emerald-50/70 via-slate-50 to-white px-5 py-6 text-gray-900 dark:from-emerald-950/25 dark:via-gray-950 dark:to-gray-950 dark:text-gray-100">
    <div class="rounded-3xl border border-emerald-100/90 bg-white/95 p-5 shadow-sm dark:border-emerald-900/50 dark:bg-gray-900/90">
      <div class="flex items-center gap-3">
        <img src="/pikit-mark.svg" alt="Pikit" class="h-11 w-11 shrink-0 rounded-2xl shadow-md shadow-emerald-900/15">
        <div>
          <span class="inline-flex items-center rounded-full bg-emerald-50 px-2.5 py-0.5 text-[10px] font-bold uppercase tracking-wider text-emerald-800 dark:bg-emerald-950/70 dark:text-emerald-300">
            Email verification
          </span>
          <div class="mt-0.5 text-[11px] font-semibold text-gray-500 dark:text-gray-400">Account security check</div>
        </div>
      </div>
      <h1 class="mt-4 text-2xl font-extrabold tracking-tight text-gray-900 dark:text-gray-100">
        {{ otpSent ? 'Enter your 6-digit code' : 'Verify your email' }}
      </h1>
      <div class="mt-1.5 text-xs leading-relaxed text-gray-500 dark:text-gray-400">
        <template v-if="!otpSent">
          Your credentials are verified. Start verification to send a 6-digit code to
          <strong class="font-semibold text-gray-800 dark:text-gray-200">{{ displayEmail }}</strong>.
        </template>
        <template v-else>
          Enter the 6-digit code sent to
          <strong class="font-semibold text-gray-800 dark:text-gray-200">{{ displayEmail }}</strong>.
          Verification completes automatically.
        </template>
      </div>
    </div>

    <div class="my-auto py-6">
      <div
        v-if="isOffline"
        class="mb-4 rounded-xl border border-amber-200 bg-amber-50 p-4 text-xs leading-relaxed text-amber-900 dark:border-amber-900 dark:bg-amber-950/40 dark:text-amber-200"
        role="status"
      >
        You are offline. Reconnect to send or verify your email code.
      </div>

      <div
        v-if="!otpSent"
        class="rounded-2xl border border-gray-100 bg-white p-5 shadow-sm dark:border-gray-800 dark:bg-gray-900"
      >
        <div class="flex items-start gap-3 rounded-xl border border-emerald-100 bg-emerald-50/70 p-3.5 dark:border-emerald-900/60 dark:bg-emerald-950/30">
          <span class="grid h-9 w-9 shrink-0 place-items-center rounded-xl bg-emerald-700 text-white" aria-hidden="true">
            <svg class="h-4.5 w-4.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
              <rect x="2" y="4" width="20" height="16" rx="2" />
              <path d="m22 7-8.97 5.7a1.94 1.94 0 0 1-2.06 0L2 7" />
            </svg>
          </span>
          <div class="min-w-0 text-xs leading-relaxed">
            <div class="font-bold text-gray-900 dark:text-gray-100">Ready to send verification code</div>
            <div class="mt-0.5 text-left text-gray-600 dark:text-gray-300">
              We will send a 6-digit OTP to {{ displayEmail }}. Your code expires in 10 minutes.
            </div>
          </div>
        </div>

        <div
          v-if="sendError"
          class="mt-4 flex items-start gap-2.5 rounded-xl border border-red-200 bg-red-50 p-3.5 text-left text-xs leading-relaxed text-red-700 dark:border-red-900 dark:bg-red-950/40 dark:text-red-300"
          role="alert"
        >
          <svg class="mt-0.5 h-4 w-4 shrink-0" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
            <path fill-rule="evenodd" d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zm-7 4a1 1 0 11-2 0 1 1 0 012 0zm-1-9a1 1 0 00-1 1v4a1 1 0 102 0V6a1 1 0 00-1-1z" clip-rule="evenodd" />
          </svg>
          <div class="min-w-0 flex-1">{{ sendError }}</div>
        </div>

        <button
          type="button"
          class="mt-4 min-h-12 w-full rounded-xl bg-emerald-700 px-4 py-3 text-sm font-bold text-white transition-colors hover:bg-emerald-800 disabled:cursor-not-allowed disabled:opacity-50"
          :disabled="sending || isOffline"
          @click="startVerification"
        >
          {{ sending ? 'Sending verification code...' : 'Start verification' }}
        </button>
      </div>

      <div
        v-else
        class="rounded-2xl border p-5 shadow-sm transition-all duration-200"
        :class="[
          otpCardClasses,
          otpState === 'error' ? 'otp-shake' : '',
        ]"
      >
        <div
          class="grid grid-cols-6 gap-2 sm:gap-2.5"
          role="group"
          aria-label="6-digit email verification code"
        >
          <input
            v-for="(_, index) in digits"
            :key="index"
            :ref="(el) => setInputRef(el, index)"
            :value="digits[index]"
            type="text"
            inputmode="numeric"
            pattern="[0-9]*"
            maxlength="1"
            :autocomplete="index === 0 ? 'one-time-code' : 'off'"
            :aria-label="`Digit ${index + 1} of 6`"
            :disabled="isOffline || otpState === 'verifying' || otpState === 'success'"
            class="h-13 w-full rounded-xl border text-center font-mono text-xl font-extrabold outline-none transition-all duration-150 sm:h-14"
            :class="otpInputClasses(index)"
            @input="onDigitInput($event, index)"
            @keydown="onDigitKeydown($event, index)"
            @paste="onDigitPaste($event, index)"
            @focus="$event.target.select()"
          >
        </div>

        <div
          v-if="statusText"
          class="mt-4 text-center text-xs font-semibold leading-relaxed"
          :class="statusTextClasses"
          :role="otpState === 'error' ? 'alert' : 'status'"
          aria-live="polite"
        >
          {{ statusText }}
        </div>
      </div>

      <div v-if="otpSent" class="mt-4 flex items-center justify-between gap-3 px-1 text-xs">
        <button
          type="button"
          class="font-semibold text-emerald-800 disabled:cursor-not-allowed disabled:opacity-50 dark:text-emerald-300"
          :disabled="sending || resendCooldown > 0 || isOffline || otpState === 'verifying' || otpState === 'success'"
          @click="startVerification"
        >
          <template v-if="sending">Sending new code...</template>
          <template v-else-if="resendCooldown > 0">Resend code in {{ resendCooldown }}s</template>
          <template v-else>Resend 6-digit code</template>
        </button>

        <button
          type="button"
          class="font-semibold text-gray-600 dark:text-gray-300"
          :disabled="otpState === 'verifying' || otpState === 'success'"
          @click="cancelVerification"
        >
          Use another account
        </button>
      </div>

      <button
        v-else
        type="button"
        class="mt-4 w-full py-2 text-xs font-semibold text-gray-600 dark:text-gray-300"
        :disabled="sending"
        @click="cancelVerification"
      >
        Back to sign in
      </button>
    </div>

    <div class="px-4 pb-2 text-center text-[11px] leading-normal text-gray-400 dark:text-gray-500">
      Check your inbox or spam folder if you do not see the code within a minute.
    </div>
  </div>
</template>

<script setup>
import { computed, nextTick, onMounted, onUnmounted, ref } from 'vue';
import { useRouter } from 'vue-router';
import { useAuthStore } from '../stores/auth';

const OTP_LENGTH = 6;

const router = useRouter();
const authStore = useAuthStore();

const digits = ref(Array(OTP_LENGTH).fill(''));
const inputRefs = [];
const otpSent = ref(Boolean(authStore.pendingEmailVerification?.otp_sent));
const sending = ref(false);
const sendError = ref('');
const otpState = ref('idle'); // 'idle' | 'verifying' | 'error' | 'success'
const statusMessage = ref('');
const resendCooldown = ref(0);
const isOffline = ref(!navigator.onLine);

let cooldownTimer = null;
let resetTimer = null;
let redirectTimer = null;

const pending = computed(() => authStore.pendingEmailVerification);
const displayEmail = computed(() => pending.value?.masked_email || pending.value?.email || 'your email');

const statusText = computed(() => {
  if (otpState.value === 'verifying') return 'Verifying code...';
  if (otpState.value === 'success') return statusMessage.value || 'Email verified! Redirecting to dashboard...';
  if (otpState.value === 'error') return statusMessage.value || 'Incorrect verification code. Please try again.';
  return statusMessage.value;
});

const otpCardClasses = computed(() => {
  if (otpState.value === 'error') {
    return 'border-red-400 bg-red-50/90 dark:border-red-700 dark:bg-red-950/35';
  }
  if (otpState.value === 'success') {
    return 'border-emerald-500 bg-emerald-50/90 dark:border-emerald-600 dark:bg-emerald-950/35';
  }
  if (otpState.value === 'verifying') {
    return 'border-emerald-300 bg-white dark:border-emerald-800 dark:bg-gray-900';
  }
  return 'border-gray-200 bg-white dark:border-gray-800 dark:bg-gray-900';
});

const statusTextClasses = computed(() => {
  if (otpState.value === 'error') return 'text-red-700 dark:text-red-300';
  if (otpState.value === 'success') return 'text-emerald-700 dark:text-emerald-300';
  if (otpState.value === 'verifying') return 'text-emerald-700 dark:text-emerald-300';
  return 'text-gray-600 dark:text-gray-300';
});

function otpInputClasses(index) {
  if (otpState.value === 'error') {
    return 'border-red-500 bg-white text-red-700 ring-2 ring-red-500/20 dark:border-red-500 dark:bg-gray-900 dark:text-red-300';
  }
  if (otpState.value === 'success') {
    return 'border-emerald-600 bg-emerald-50 text-emerald-800 ring-2 ring-emerald-500/25 dark:border-emerald-500 dark:bg-emerald-950/50 dark:text-emerald-200';
  }
  if (digits.value[index]) {
    return 'border-emerald-600 bg-white text-gray-900 focus:ring-2 focus:ring-emerald-600/20 dark:border-emerald-500 dark:bg-gray-800 dark:text-gray-100';
  }
  return 'border-gray-200 bg-gray-50 text-gray-900 focus:border-emerald-600 focus:bg-white focus:ring-2 focus:ring-emerald-600/20 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-100 dark:focus:border-emerald-500';
}

function setInputRef(el, index) {
  if (el) {
    inputRefs[index] = el;
  }
}

function updateOnlineState() {
  isOffline.value = !navigator.onLine;
}

function startCooldown(seconds = 30) {
  if (cooldownTimer) clearInterval(cooldownTimer);
  resendCooldown.value = Math.max(0, Number(seconds) || 0);
  if (resendCooldown.value === 0) return;

  cooldownTimer = setInterval(() => {
    if (resendCooldown.value <= 1) {
      resendCooldown.value = 0;
      clearInterval(cooldownTimer);
      cooldownTimer = null;
      return;
    }
    resendCooldown.value -= 1;
  }, 1000);
}

function focusBox(index) {
  nextTick(() => {
    inputRefs[index]?.focus();
    inputRefs[index]?.select?.();
  });
}

function clearDigits() {
  digits.value = Array(OTP_LENGTH).fill('');
}

async function startVerification() {
  if (sending.value || isOffline.value) return;

  if (resetTimer) {
    clearTimeout(resetTimer);
    resetTimer = null;
  }

  sending.value = true;
  sendError.value = '';
  otpState.value = 'idle';
  statusMessage.value = '';

  try {
    const response = await authStore.sendEmailVerificationOtp();
    otpSent.value = true;
    clearDigits();
    statusMessage.value = '';
    startCooldown(response.resend_available_in ?? 30);
    focusBox(0);
  } catch (error) {
    const message = error.errors?.verification_token?.[0]
      || error.serverMessage
      || error.message
      || 'Could not send the verification code.';

    if (otpSent.value) {
      otpState.value = 'error';
      statusMessage.value = message;
    } else {
      sendError.value = message;
    }
  } finally {
    sending.value = false;
  }
}

function onDigitInput(event, index) {
  if (otpState.value === 'verifying' || otpState.value === 'success') return;

  if (otpState.value === 'error') {
    if (resetTimer) {
      clearTimeout(resetTimer);
      resetTimer = null;
    }
    otpState.value = 'idle';
    statusMessage.value = '';
  }

  const rawDigits = String(event.target.value || '').replace(/\D/g, '');
  if (rawDigits.length > 1) {
    fillFromDigits(rawDigits, index);
    return;
  }

  const char = rawDigits.slice(-1);
  digits.value[index] = char;
  event.target.value = char;

  if (char && index < OTP_LENGTH - 1) {
    focusBox(index + 1);
  }

  const joined = digits.value.join('');
  if (joined.length === OTP_LENGTH) {
    verifyCode(joined);
  }
}

function onDigitKeydown(event, index) {
  if (otpState.value === 'verifying' || otpState.value === 'success') return;

  if (event.key === 'Backspace') {
    if (otpState.value === 'error') {
      if (resetTimer) {
        clearTimeout(resetTimer);
        resetTimer = null;
      }
      otpState.value = 'idle';
      statusMessage.value = '';
    }

    if (digits.value[index]) {
      digits.value[index] = '';
      return;
    }

    if (index > 0) {
      digits.value[index - 1] = '';
      focusBox(index - 1);
    }
    return;
  }

  if (event.key === 'ArrowLeft' && index > 0) {
    event.preventDefault();
    focusBox(index - 1);
    return;
  }

  if (event.key === 'ArrowRight' && index < OTP_LENGTH - 1) {
    event.preventDefault();
    focusBox(index + 1);
  }
}

function onDigitPaste(event, index) {
  event.preventDefault();
  if (otpState.value === 'verifying' || otpState.value === 'success') return;

  const pasted = (event.clipboardData?.getData('text') || '').replace(/\D/g, '');
  if (!pasted) return;

  if (otpState.value === 'error') {
    if (resetTimer) {
      clearTimeout(resetTimer);
      resetTimer = null;
    }
    otpState.value = 'idle';
    statusMessage.value = '';
  }

  fillFromDigits(pasted, index);
}

function fillFromDigits(rawDigits, startIndex = 0) {
  const start = rawDigits.length >= OTP_LENGTH ? 0 : startIndex;
  const next = [...digits.value];

  for (let i = 0; i < rawDigits.length && start + i < OTP_LENGTH; i += 1) {
    next[start + i] = rawDigits[i];
  }

  digits.value = next;
  const firstEmpty = next.findIndex((digit) => !digit);
  if (firstEmpty !== -1) {
    focusBox(firstEmpty);
    return;
  }

  const joined = next.join('');
  if (joined.length === OTP_LENGTH) {
    verifyCode(joined);
  }
}

async function verifyCode(code) {
  if (otpState.value === 'verifying' || otpState.value === 'success') return;

  otpState.value = 'verifying';
  statusMessage.value = '';

  try {
    const result = await authStore.verifyEmailVerificationOtp(code);
    otpState.value = 'success';
    statusMessage.value = 'Email verified! Redirecting to dashboard...';

    const targetRoute = !result.is_profile_complete
      ? { name: 'profile-completion' }
      : { name: authStore.isRider ? 'rider-home' : 'home' };

    redirectTimer = setTimeout(() => {
      router.replace(targetRoute);
    }, 650);
  } catch (error) {
    otpState.value = 'error';
    statusMessage.value = error.errors?.code?.[0]
      || error.serverMessage
      || error.message
      || 'Incorrect verification code. Please try again.';

    resetTimer = setTimeout(() => {
      clearDigits();
      otpState.value = 'idle';
      focusBox(0);
    }, 750);
  }
}

function cancelVerification() {
  authStore.clearPendingEmailVerification();
  router.replace({ name: 'login' });
}

onMounted(() => {
  if (!authStore.pendingEmailVerification?.verification_token) {
    router.replace({ name: 'login' });
    return;
  }

  window.addEventListener('online', updateOnlineState);
  window.addEventListener('offline', updateOnlineState);

  if (otpSent.value) {
    focusBox(0);
  }
});

onUnmounted(() => {
  window.removeEventListener('online', updateOnlineState);
  window.removeEventListener('offline', updateOnlineState);
  if (cooldownTimer) clearInterval(cooldownTimer);
  if (resetTimer) clearTimeout(resetTimer);
  if (redirectTimer) clearTimeout(redirectTimer);
});
</script>

<style scoped>
.otp-shake {
  animation: otp-card-shake 0.34s ease-in-out;
}

@keyframes otp-card-shake {
  0%, 100% { transform: translateX(0); }
  20% { transform: translateX(-6px); }
  45% { transform: translateX(6px); }
  70% { transform: translateX(-4px); }
  90% { transform: translateX(3px); }
}
</style>
