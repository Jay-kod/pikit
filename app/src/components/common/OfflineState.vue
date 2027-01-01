<template>
  <div class="flex flex-col items-center justify-center p-8 text-center min-h-[220px]">
    <div class="w-14 h-14 bg-amber-50 text-amber-500 rounded-full flex items-center justify-center mb-4 dark:bg-amber-950/50 dark:text-amber-300">
      <svg class="w-7 h-7" fill="none" viewBox="0 0 24 24" stroke="currentColor">
        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M18.364 5.636a9 9 0 010 12.728m0 0l-2.829-2.829m2.829 2.829L21 21M15.536 8.464a5 5 0 010 7.072m0 0l-2.829-2.829m-4.243 4.243a9 9 0 01-2.829-6.364 9 9 0 012.829-6.364m0 0L3 3m5.464 5.464a5 5 0 00-1.464 3.536 5 5 0 001.464 3.536" />
      </svg>
    </div>
    <h3 class="text-base font-semibold text-gray-800 mb-1 dark:text-gray-100">{{ title || 'You are offline' }}</h3>
    <p class="text-xs text-gray-500 max-w-xs mb-4 dark:text-gray-400">{{ message || 'Check your internet connection to continue.' }}</p>
    <button
      @click="$emit('retry')"
      class="inline-flex min-h-11 items-center rounded-xl bg-emerald-700 px-5 py-2.5 text-sm font-bold text-white shadow-sm transition hover:bg-emerald-800 active:scale-[0.99]"
    >
      {{ retryLabel || 'Reconnect' }}
    </button>
  </div>
</template>

<script setup>
defineProps({
  title: {
    type: String,
    default: 'No Internet Connection'
  },
  message: {
    type: String,
    default: 'Please verify your mobile data or Wi-Fi connection and try again.'
  },
  retryLabel: {
    type: String,
    default: 'Check Connection'
  }
});

defineEmits(['retry']);
</script>
