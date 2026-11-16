<template>
  <div class="min-h-screen bg-gray-50 flex flex-col justify-between max-w-md mx-auto p-6 select-none">
    <!-- Top Branding -->
    <div class="pt-8">
      <div class="w-12 h-12 rounded-2xl bg-primary-500 flex items-center justify-center text-white font-bold text-2xl shadow-md shadow-primary-500/20 mb-4">
        P
      </div>
      <h1 class="text-2xl font-extrabold text-gray-900 tracking-tight">Sign in to Pikit</h1>
      <p class="text-xs text-gray-500 mt-1">Waybill and goods collection made reliable.</p>
    </div>

    <!-- Center illustration & States -->
    <div class="my-auto py-8">
      <!-- Error Alert -->
      <div v-if="errorMessage" class="mb-6 p-4 rounded-xl bg-red-50 border border-red-100 flex items-start space-x-3 text-left">
        <svg class="w-5 h-5 text-red-500 shrink-0 mt-0.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
        </svg>
        <div>
          <h4 class="text-xs font-bold text-red-800">Sign-in failed</h4>
          <p class="text-xs text-red-600 mt-0.5 leading-relaxed">{{ errorMessage }}</p>
        </div>
      </div>

      <div class="bg-white rounded-2xl p-6 border border-gray-100 shadow-sm text-center">
        <div class="w-16 h-16 mx-auto mb-4 rounded-full bg-primary-50 flex items-center justify-center text-primary-500">
          <svg class="w-8 h-8" fill="none" viewBox="0 0 24 24" stroke="currentColor">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z" />
          </svg>
        </div>
        <h3 class="text-base font-bold text-gray-900 mb-1">Fast & Passwordless</h3>
        <p class="text-xs text-gray-500 leading-relaxed">
          Sign in instantly with your verified Google account. No passwords, no SMS delay.
        </p>
      </div>
    </div>

    <!-- Bottom Actions -->
    <div class="space-y-4 pb-2">
      <!-- Google Sign In Button -->
      <button
        @click="handleGoogleSignIn"
        :disabled="isLoading"
        class="w-full py-3.5 px-4 rounded-xl font-bold text-sm bg-white hover:bg-gray-50 active:bg-gray-100 text-gray-800 border border-gray-200 shadow-sm flex items-center justify-center space-x-3 transition duration-150 disabled:opacity-50 disabled:cursor-not-allowed"
      >
        <!-- Google Logo SVG -->
        <svg v-if="!isLoading" class="w-5 h-5" viewBox="0 0 24 24">
          <path fill="#4285F4" d="M22.56 12.25c0-.78-.07-1.53-.2-2.25H12v4.26h5.92c-.26 1.37-1.04 2.53-2.21 3.31v2.77h3.57c2.08-1.92 3.28-4.74 3.28-8.09z" />
          <path fill="#34A853" d="M12 23c2.97 0 5.46-.98 7.28-2.66l-3.57-2.77c-.98.66-2.23 1.06-3.71 1.06-2.86 0-5.29-1.93-6.16-4.53H2.18v2.84C3.99 20.53 7.7 23 12 23z" />
          <path fill="#FBBC05" d="M5.84 14.09c-.22-.66-.35-1.36-.35-2.09s.13-1.43.35-2.09V7.06H2.18C1.43 8.55 1 10.22 1 12s.43 3.45 1.18 4.94l2.85-2.22.81-.63z" />
          <path fill="#EA4335" d="M12 5.38c1.62 0 3.06.56 4.21 1.64l3.15-3.15C17.45 2.09 14.97 1 12 1 7.7 1 3.99 3.47 2.18 7.06l3.66 2.84c.87-2.6 3.3-4.52 6.16-4.52z" />
        </svg>

        <div v-else class="w-5 h-5 border-2 border-primary-300 border-t-primary-600 rounded-full animate-spin"></div>

        <span>{{ isLoading ? 'Signing in...' : 'Continue with Google' }}</span>
      </button>

      <p class="text-[11px] text-gray-400 text-center leading-normal px-4">
        By continuing, you agree to Pikit's Terms of Service and Privacy Policy.
      </p>
    </div>
  </div>
</template>

<script setup>
import { ref } from 'vue';
import { useRouter } from 'vue-router';
import { useAuthStore } from '../stores/auth';

const router = useRouter();
const authStore = useAuthStore();
const isLoading = ref(false);
const errorMessage = ref('');

async function handleGoogleSignIn() {
  isLoading.value = true;
  errorMessage.value = '';

  try {
    const result = await authStore.loginWithGoogle();

    // Route based on user state
    if (!result.is_profile_complete) {
      router.replace({ name: 'profile-completion' });
    } else if (!authStore.isBiometricPromptCompleted) {
      router.replace({ name: 'biometric-prompt' });
    } else {
      router.replace({ name: 'home' });
    }
  } catch (err) {
    errorMessage.value = err.message || 'Unable to sign in with Google. Please try again.';
  } finally {
    isLoading.value = false;
  }
}
</script>
