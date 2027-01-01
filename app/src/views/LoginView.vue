<template>
  <div class="screen-safe mx-auto flex max-w-md flex-col justify-between bg-gradient-to-b from-emerald-50/60 via-slate-50 to-white px-6 py-6 text-slate-900 dark:from-emerald-950/20 dark:via-slate-950 dark:to-slate-950 dark:text-slate-100">
    <!-- Minimal centered brand header -->
    <div class="pt-3 text-center">
      <img src="/pikit-mark.svg" alt="Pikit" class="mx-auto h-11 w-11 rounded-2xl shadow-md shadow-emerald-900/15">
      <h1 class="mt-3 text-xl font-extrabold tracking-tight text-slate-950 dark:text-white">
        {{
          mode === 'register'
            ? 'Create account'
            : mode === 'forgot'
              ? 'Reset password'
              : accountType === 'rider'
                ? 'Rider sign in'
                : 'Sign in to Pikit'
        }}
      </h1>
      <div class="mt-0.5 text-xs text-slate-500 dark:text-slate-400">
        {{
          mode === 'register'
            ? 'Customer account registration'
            : mode === 'forgot'
              ? 'We’ll send a reset link to your email'
              : accountType === 'rider'
                ? 'Access your assigned deliveries'
                : 'Welcome back'
        }}
      </div>
    </div>

    <div class="my-auto py-5">
      <!-- Compact Account Switcher Pill -->
      <div
        v-if="mode === 'login'"
        class="mx-auto mb-5 grid max-w-[232px] grid-cols-2 gap-1 rounded-full border border-slate-200/90 bg-slate-100/90 p-1 shadow-inner dark:border-slate-800 dark:bg-slate-900"
        role="tablist"
        aria-label="Sign-in account type"
      >
        <button
          type="button"
          role="tab"
          :aria-selected="accountType === 'customer'"
          :disabled="isLoading"
          class="flex h-8 items-center justify-center gap-1.5 rounded-full px-3 text-xs font-semibold transition"
          :class="accountType === 'customer'
            ? 'bg-white text-emerald-800 shadow-sm ring-1 ring-emerald-500/20 dark:bg-slate-800 dark:text-emerald-300'
            : 'text-slate-500 hover:text-slate-900 dark:text-slate-400 dark:hover:text-slate-200'"
          @click="selectAccountType('customer')"
        >
          <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM5 21a7 7 0 0114 0" />
          </svg>
          <span>Customer</span>
        </button>
        <button
          type="button"
          role="tab"
          :aria-selected="accountType === 'rider'"
          :disabled="isLoading"
          class="flex h-8 items-center justify-center gap-1.5 rounded-full px-3 text-xs font-semibold transition"
          :class="accountType === 'rider'
            ? 'bg-white text-emerald-800 shadow-sm ring-1 ring-emerald-500/20 dark:bg-slate-800 dark:text-emerald-300'
            : 'text-slate-500 hover:text-slate-900 dark:text-slate-400 dark:hover:text-slate-200'"
          @click="selectAccountType('rider')"
        >
          <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 7h11v8H3zM14 10h4l3 3v2h-7v-5z" />
            <circle cx="7.5" cy="17.5" r="1.8" stroke-width="2" />
            <circle cx="17.5" cy="17.5" r="1.8" stroke-width="2" />
          </svg>
          <span>Rider</span>
        </button>
      </div>

      <div v-if="isOffline" class="mb-3 rounded-xl border border-amber-200 bg-amber-50 px-3.5 py-2.5 text-xs leading-relaxed text-amber-900 dark:border-amber-900 dark:bg-amber-950/40 dark:text-amber-200" role="status">
        You are offline. Reconnect to sign in or create an account.
      </div>

      <div v-if="timeoutNotice" class="mb-3 rounded-xl border border-amber-200 bg-amber-50 px-3.5 py-2.5 text-xs leading-relaxed text-amber-900 dark:border-amber-900 dark:bg-amber-950/40 dark:text-amber-200" role="status">
        {{ timeoutNotice }}
      </div>

      <div v-if="successMessage" class="mb-3 rounded-xl border border-emerald-200 bg-emerald-50 px-3.5 py-2.5 text-xs leading-relaxed text-emerald-900 dark:border-emerald-900 dark:bg-emerald-950/40 dark:text-emerald-200" role="status">
        {{ successMessage }}
      </div>

      <div v-if="errorMessage" class="mb-3 rounded-xl border border-rose-200 bg-rose-50 px-3.5 py-2.5 text-xs leading-relaxed text-rose-700 dark:border-rose-900 dark:bg-rose-950/40 dark:text-rose-300" role="alert">
        {{ errorMessage }}
      </div>

      <form novalidate class="space-y-3.5 rounded-2xl border border-slate-200/80 bg-white/95 p-4 shadow-lg shadow-slate-900/5 dark:border-slate-800 dark:bg-slate-900 sm:p-5" @submit.prevent="handleEmailSubmit">
        <label v-if="mode === 'register'" class="block text-xs font-semibold text-slate-700 dark:text-slate-300">
          Full name
          <input
            v-model="form.name"
            type="text"
            autocomplete="name"
            placeholder="e.g. James Jonathan"
            required
            maxlength="255"
            class="mt-1 h-10 w-full rounded-xl border border-slate-200 bg-slate-50/70 px-3 text-sm text-slate-900 placeholder:text-slate-400 transition focus:border-emerald-600 focus:bg-white focus:outline-none focus:ring-2 focus:ring-emerald-600/15 dark:border-slate-700 dark:bg-slate-800/80 dark:text-slate-100 dark:placeholder:text-slate-500 dark:focus:bg-slate-800"
          >
        </label>

        <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300">
          Email
          <input
            v-model="form.email"
            type="email"
            autocomplete="email"
            :placeholder="accountType === 'rider' ? 'rider@pikit.ng' : 'you@example.com'"
            required
            maxlength="254"
            class="mt-1 h-10 w-full rounded-xl border border-slate-200 bg-slate-50/70 px-3 text-sm text-slate-900 placeholder:text-slate-400 transition focus:border-emerald-600 focus:bg-white focus:outline-none focus:ring-2 focus:ring-emerald-600/15 dark:border-slate-700 dark:bg-slate-800/80 dark:text-slate-100 dark:placeholder:text-slate-500 dark:focus:bg-slate-800"
          >
        </label>

        <label v-if="mode !== 'forgot'" class="block text-xs font-semibold text-slate-700 dark:text-slate-300">
          Password
          <PasswordInput
            id="login-password"
            v-model="form.password"
            :autocomplete="mode === 'register' ? 'new-password' : 'current-password'"
            :placeholder="mode === 'register' ? 'Create a password' : 'Enter your password'"
            compact
            :required="true"
            :minlength="mode === 'register' ? 12 : undefined"
            :maxlength="255"
            aria-label="Password"
            class="mt-1"
          />
          <span v-if="mode === 'register'" class="mt-1 block text-[11px] font-normal text-slate-500 dark:text-slate-400">Use 12+ characters with upper/lowercase, a number, and a symbol.</span>
        </label>

        <label v-if="mode === 'register'" class="block text-xs font-semibold text-slate-700 dark:text-slate-300">
          Confirm password
          <PasswordInput
            id="login-password-confirmation"
            v-model="form.passwordConfirmation"
            autocomplete="new-password"
            placeholder="Confirm your password"
            compact
            :required="true"
            :minlength="12"
            :maxlength="255"
            aria-label="Confirm password"
            class="mt-1"
          />
          <span
            v-if="form.passwordConfirmation"
            class="mt-1 flex items-center gap-1.5 text-[11px]"
            :class="passwordsMatch ? 'text-emerald-700 dark:text-emerald-300' : 'text-amber-700 dark:text-amber-300'"
            role="status"
          >
            <svg v-if="passwordsMatch" class="h-3.5 w-3.5" viewBox="0 0 16 16" fill="none" stroke="currentColor" aria-hidden="true">
              <path d="m3.5 8 3 3 6-6" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
            </svg>
            <svg v-else class="h-3.5 w-3.5" viewBox="0 0 16 16" fill="none" stroke="currentColor" aria-hidden="true">
              <path d="M8 3v6m0 3h.01" stroke-width="2" stroke-linecap="round" />
            </svg>
            {{ passwordsMatch ? 'Passwords match.' : 'Passwords do not match.' }}
          </span>
        </label>

        <div v-if="mode === 'login'" class="flex items-center justify-between gap-2 pt-0.5 text-xs">
          <label class="flex cursor-pointer items-center gap-2 font-medium text-slate-600 dark:text-slate-300">
            <input v-model="rememberMe" type="checkbox" class="h-3.5 w-3.5 shrink-0 rounded accent-emerald-700" :disabled="isLoading">
            <span>Remember me</span>
          </label>
          <button type="button" class="font-semibold text-emerald-800 hover:underline dark:text-emerald-300" :disabled="isLoading" @click="switchMode('forgot')">
            Forgot password?
          </button>
        </div>

        <div v-if="mode === 'register'" class="rounded-xl bg-slate-50 p-3 dark:bg-slate-800" aria-live="polite">
          <div class="flex items-center justify-between gap-3 text-[11px] font-semibold">
            <span class="text-slate-600 dark:text-slate-300">Password strength</span>
            <span :class="passwordStrength >= PASSWORD_STRENGTH_THRESHOLD ? 'text-emerald-700 dark:text-emerald-300' : 'text-amber-700 dark:text-amber-300'">
              {{ passwordStrength }}%
            </span>
          </div>
          <div class="mt-2 h-1.5 overflow-hidden rounded-full bg-slate-200 dark:bg-slate-700">
            <div class="h-full rounded-full transition-all" :class="passwordStrength >= PASSWORD_STRENGTH_THRESHOLD ? 'bg-emerald-600' : 'bg-amber-500'" :style="{ width: `${passwordStrength}%` }"></div>
          </div>
          <div class="mt-2 text-[10px] leading-relaxed text-slate-500 dark:text-slate-400">
            {{ passwordStrength === 100 ? 'All requirements met.' : passwordStrength >= PASSWORD_STRENGTH_THRESHOLD ? 'Strong enough to create your account.' : `Reach ${PASSWORD_STRENGTH_THRESHOLD}% by meeting four of the five requirements.` }}
          </div>
          <ul class="mt-2.5 grid gap-1.5 text-[11px]" aria-label="Password requirements">
            <li v-for="requirement in passwordRequirements" :key="requirement.id" class="flex items-center gap-2" :class="requirement.met ? 'text-emerald-700 dark:text-emerald-300' : 'text-slate-500 dark:text-slate-400'">
              <span class="grid h-4 w-4 shrink-0 place-items-center rounded-full border" :class="requirement.met ? 'border-emerald-600 bg-emerald-600 text-white' : 'border-slate-300 bg-white dark:border-slate-600 dark:bg-slate-900'" aria-hidden="true">
                <svg v-if="requirement.met" class="h-2.5 w-2.5" viewBox="0 0 16 16" fill="none" stroke="currentColor">
                  <path d="m3.5 8 3 3 6-6" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
                </svg>
              </span>
              <span>{{ requirement.label }}</span>
            </li>
          </ul>
        </div>

        <div v-if="mode === 'register'" class="flex items-start gap-2.5 rounded-xl border border-slate-200 bg-slate-50/60 p-3 text-xs leading-relaxed text-slate-700 dark:border-slate-700 dark:bg-slate-800/70 dark:text-slate-300">
          <input id="registration-consent" v-model="registrationConsent" type="checkbox" required class="mt-0.5 h-4 w-4 shrink-0 cursor-pointer accent-emerald-700" :disabled="isLoading">
          <span class="relative min-w-0 flex-1">
            <label
              for="registration-consent"
              :class="showFullRegistrationConsent ? '' : 'block pr-16'"
              :style="showFullRegistrationConsent ? {} : {
                display: '-webkit-box',
                WebkitLineClamp: 2,
                WebkitBoxOrient: 'vertical',
                overflow: 'hidden',
              }"
            >
              I consent to Pikit creating my account and using this email for essential account, delivery, and payment service communications.
            </label>
            <button
              type="button"
              class="font-bold text-emerald-800 underline underline-offset-2 dark:text-emerald-300"
              :class="showFullRegistrationConsent ? 'mt-1 block' : 'absolute bottom-0 right-0'"
              :aria-expanded="showFullRegistrationConsent"
              @click.stop="showFullRegistrationConsent = !showFullRegistrationConsent"
            >
              {{ showFullRegistrationConsent ? 'Read less' : 'Read more' }}
            </button>
          </span>
        </div>

        <button
          type="submit"
          :disabled="isLoading || isOffline || (mode === 'register' && (form.password.length < 12 || passwordStrength < PASSWORD_STRENGTH_THRESHOLD || !passwordsMatch || !registrationConsent))"
          class="flex h-10 w-full items-center justify-center rounded-xl bg-emerald-700 px-4 text-sm font-semibold text-white shadow-sm transition hover:bg-emerald-800 active:scale-[0.99] disabled:cursor-not-allowed disabled:opacity-50"
        >
          {{
            loadingAction === 'email'
              ? 'Signing in...'
              : loadingAction === 'register'
                ? 'Creating account...'
                : loadingAction === 'forgot'
                  ? 'Sending link...'
                  : mode === 'register'
                    ? 'Create account'
                    : mode === 'forgot'
                      ? 'Send reset link'
                      : 'Sign in'
          }}
        </button>
      </form>

      <!-- Icon-only quick sign-in actions -->
      <div v-if="mode === 'login'" class="mt-5">
        <div class="flex items-center gap-3 px-2">
          <span class="h-px flex-1 bg-slate-200 dark:bg-slate-800"></span>
          <span class="text-[10px] font-semibold uppercase tracking-wider text-slate-400">or</span>
          <span class="h-px flex-1 bg-slate-200 dark:bg-slate-800"></span>
        </div>

        <div class="mt-4 flex items-center justify-center gap-3">
          <button
            v-if="accountType === 'customer'"
            type="button"
            :disabled="isLoading || isOffline"
            aria-label="Continue with Google"
            title="Continue with Google"
            class="flex h-11 w-14 items-center justify-center rounded-xl border border-slate-200 bg-white shadow-sm transition hover:bg-slate-50 active:scale-95 disabled:cursor-not-allowed disabled:opacity-50 dark:border-slate-700 dark:bg-slate-900 dark:hover:bg-slate-800"
            @click="handleGoogleSignIn"
          >
            <svg v-if="loadingAction === 'google'" class="h-5 w-5 animate-spin text-emerald-700 dark:text-emerald-300" viewBox="0 0 24 24" fill="none">
              <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4" />
              <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.4 0 0 5.4 0 12h4z" />
            </svg>
            <svg v-else class="h-5 w-5" viewBox="0 0 24 24" aria-hidden="true">
              <path fill="#4285F4" d="M22.56 12.25c0-.78-.07-1.53-.2-2.25H12v4.26h5.92c-.26 1.37-1.04 2.53-2.21 3.31v2.77h3.57c2.08-1.92 3.28-4.74 3.28-8.09z" />
              <path fill="#34A853" d="M12 23c2.97 0 5.46-.98 7.28-2.66l-3.57-2.77c-.98.66-2.23 1.06-3.71 1.06-2.86 0-5.29-1.93-6.16-4.53H2.18v2.84C3.99 20.53 7.7 23 12 23z" />
              <path fill="#FBBC05" d="M5.84 14.09c-.22-.66-.35-1.36-.35-2.09s.13-1.43.35-2.09V7.06H2.18C1.43 8.55 1 10.22 1 12s.43 3.45 1.18 4.94l2.85-2.22.81-.63z" />
              <path fill="#EA4335" d="M12 5.38c1.62 0 3.06.56 4.21 1.64l3.15-3.15C17.45 2.09 14.97 1 12 1 7.7 1 3.99 3.47 2.18 7.06l3.66 2.84c.87-2.6 3.3-4.52 6.16-4.52z" />
            </svg>
          </button>

          <button
            type="button"
            :disabled="isLoading || isOffline"
            :aria-label="biometricButtonLabel"
            :title="biometricButtonLabel"
            class="relative flex h-11 w-14 items-center justify-center rounded-xl border border-emerald-200/90 bg-emerald-50/75 text-emerald-800 shadow-sm transition hover:bg-emerald-100/75 active:scale-95 disabled:cursor-not-allowed disabled:opacity-50 dark:border-emerald-800/70 dark:bg-emerald-950/45 dark:text-emerald-200 dark:hover:bg-emerald-950/75"
            @click="handleBiometricSignIn"
          >
            <svg v-if="loadingAction === 'biometric'" class="h-5 w-5 animate-spin" viewBox="0 0 24 24" fill="none">
              <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4" />
              <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.4 0 0 5.4 0 12h4z" />
            </svg>
            <svg v-else class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M12 11c0 3.517-1.009 6.799-2.753 9.571m-3.44-2.04l.054-.09A13.916 13.916 0 008 11a4 4 0 118 0c0 1.017-.07 2.019-.203 3m-2.118 6.844A21.88 21.88 0 0015.171 17m3.839 1.132c.645-2.266.99-4.659.99-7.132A8 8 0 008 4.07M3 15.364c.64-1.319 1-2.8 1-4.364 0-1.457.39-2.823 1.07-4" />
            </svg>
            <span
              v-if="biometricUnlockRole"
              class="absolute right-1.5 top-1.5 h-1.5 w-1.5 rounded-full bg-emerald-500"
              aria-hidden="true"
            ></span>
          </button>
        </div>

        <button v-if="showTestLogin" type="button" :disabled="isLoading || isOffline" class="mt-3 h-9 w-full rounded-xl bg-emerald-900 px-4 text-xs font-semibold text-white disabled:cursor-not-allowed disabled:opacity-50" @click="handleTestLogin">
          {{ loadingAction === 'test' ? 'Signing in...' : 'Continue with test account' }}
        </button>

        <div v-if="accountType === 'customer'" class="mt-5 text-center text-xs text-slate-500 dark:text-slate-400">
          New to Pikit?
          <button type="button" class="font-semibold text-emerald-800 hover:underline dark:text-emerald-300" :disabled="isLoading" @click="switchMode('register')">
            Create account
          </button>
        </div>
      </div>

      <div v-else class="mt-4 text-center">
        <button type="button" class="py-1.5 text-xs font-semibold text-slate-600 hover:text-slate-900 dark:text-slate-300 dark:hover:text-white" :disabled="isLoading" @click="switchMode('login')">
          Back to sign in
        </button>
      </div>
    </div>

    <div class="px-4 pb-2 text-center text-[11px] leading-normal text-slate-400 dark:text-slate-500">
      Terms · Privacy · v{{ appVersion }}
    </div>
  </div>
</template>

<script setup>
import { computed, onMounted, onUnmounted, reactive, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { authService, isLocalTestLoginEnabled } from '../services/auth';
import { useAuthStore } from '../stores/auth';
import { useActionNoticesStore } from '../stores/actionNotices';
import PasswordInput from '../components/common/PasswordInput.vue';
import { getPasswordRequirements, getPasswordStrength, PASSWORD_STRENGTH_THRESHOLD } from '../utils/passwordStrength';
import appPackage from '../../package.json';

const route = useRoute();
const router = useRouter();
const authStore = useAuthStore();
const actionNotices = useActionNoticesStore();
const appVersion = appPackage.version;
const showTestLogin = isLocalTestLoginEnabled;
const mode = ref('login');
const accountType = ref('customer');
const biometricUnlockRole = computed(() => authStore.resolveBiometricUnlockRole(accountType.value));
const biometricButtonLabel = computed(() => (
  biometricUnlockRole.value === 'rider'
    ? 'Sign in with Rider fingerprint'
    : biometricUnlockRole.value === 'customer'
      ? 'Sign in with Customer fingerprint'
      : 'Sign in with fingerprint'
));
const isLoading = ref(false);
const loadingAction = ref(null);
const isOffline = ref(!navigator.onLine);
const errorMessage = ref('');
const rememberMe = ref(false);
const registrationConsent = ref(false);
const showFullRegistrationConsent = ref(false);
const successMessage = ref(route.query.verified === '1' ? 'Your email has been verified. You can now sign in.' : route.query.reset === '1' ? 'Your password has been reset. You can now sign in.' : '');
const timeoutNotice = computed(() => (
  route.query.timeout === '1'
    ? 'Your session timed out due to inactivity. Please sign in again to continue.'
    : ''
));
const form = reactive({
  name: '',
  email: '',
  password: '',
  passwordConfirmation: '',
});
const passwordStrength = computed(() => getPasswordStrength(form.password));
const passwordRequirements = computed(() => getPasswordRequirements(form.password));
const passwordsMatch = computed(() =>
  form.password.length > 0
  && form.passwordConfirmation.length > 0
  && form.password === form.passwordConfirmation
);

function updateOnlineState() {
  isOffline.value = !navigator.onLine;
}

onMounted(() => {
  window.addEventListener('online', updateOnlineState);
  window.addEventListener('offline', updateOnlineState);
});

onUnmounted(() => {
  window.removeEventListener('online', updateOnlineState);
  window.removeEventListener('offline', updateOnlineState);
});

function selectAccountType(nextType) {
  if (accountType.value === nextType) return;
  accountType.value = nextType;
  errorMessage.value = '';
  successMessage.value = '';
  form.password = '';
  form.passwordConfirmation = '';
  if (nextType === 'rider' && mode.value === 'register') {
    mode.value = 'login';
  }
}

function switchMode(nextMode) {
  mode.value = nextMode;
  if (nextMode === 'register') {
    accountType.value = 'customer';
  }
  errorMessage.value = '';
  successMessage.value = '';
  registrationConsent.value = false;
  showFullRegistrationConsent.value = false;
  form.password = '';
  form.passwordConfirmation = '';
}

async function handleEmailSubmit() {
  errorMessage.value = '';
  successMessage.value = '';

  if (mode.value === 'register') {
    isLoading.value = true;
    loadingAction.value = 'register';
    try {
      const response = await authService.registerCustomer({
        name: form.name,
        email: form.email,
        password: form.password,
        passwordConfirmation: form.passwordConfirmation,
      });
      mode.value = 'login';
      errorMessage.value = '';
      form.password = '';
      form.passwordConfirmation = '';
      successMessage.value = response.message || 'Your account was created. Sign in with your email and password to verify your email.';
    } catch (error) {
      errorMessage.value = error.message || 'Could not create your account.';
    } finally {
      isLoading.value = false;
      loadingAction.value = null;
    }
    return;
  }

  if (mode.value === 'forgot') {
    isLoading.value = true;
    loadingAction.value = 'forgot';
    try {
      const response = await authService.requestPasswordReset(form.email);
      successMessage.value = response.message;
    } catch (error) {
      errorMessage.value = error.message || 'Could not send a reset link.';
    } finally {
      isLoading.value = false;
      loadingAction.value = null;
    }
    return;
  }

  await signIn(
    () => authStore.loginWithEmail(form.email, form.password, rememberMe.value, accountType.value),
    'email',
  );
}

async function handleGoogleSignIn() {
  await signIn(() => authStore.loginWithGoogle(rememberMe.value), 'google');
}

async function handleBiometricSignIn() {
  isLoading.value = true;
  loadingAction.value = 'biometric';
  errorMessage.value = '';
  successMessage.value = '';

  try {
    const result = await authStore.restoreBiometricSession(accountType.value);
    if (result?.role) {
      accountType.value = result.role;
    }
    if (!authStore.isProfileComplete) {
      await router.replace({ name: 'profile-completion' });
    } else {
      await router.replace({ name: authStore.isRider ? 'rider-home' : 'home' });
    }
  } catch (error) {
    actionNotices.show({
      status: 'info',
      title: 'Fingerprint unlock',
      message: error?.message || 'Unable to verify fingerprint. Sign in with email or Google.',
    });
  } finally {
    isLoading.value = false;
    loadingAction.value = null;
  }
}

async function handleTestLogin() {
  await signIn(() => authStore.loginWithTestCustomer(rememberMe.value), 'test');
}

async function signIn(authenticate, method) {
  isLoading.value = true;
  loadingAction.value = method;
  errorMessage.value = '';
  successMessage.value = '';

  try {
    const result = await authenticate();
    if (result?.requires_email_verification) {
      await router.push({ name: 'verify-email' });
      return;
    }

    if (!result.is_profile_complete) {
      await router.replace({ name: 'profile-completion' });
    } else {
      await router.replace({ name: authStore.isRider ? 'rider-home' : 'home' });
    }
  } catch (error) {
    errorMessage.value = error.errors?.email?.[0]
      || error.serverMessage
      || error.message
      || 'Unable to sign in. Please try again.';
  } finally {
    isLoading.value = false;
    loadingAction.value = null;
  }
}
</script>
