<template>
  <div class="flex flex-col items-center justify-center p-8 text-center min-h-[220px]">
    <div class="w-10 h-10 border-4 border-primary-200 border-t-primary-500 rounded-full animate-spin mb-4"></div>
    <p class="text-sm font-medium text-gray-600">{{ message || 'Loading...' }}</p>
  </div>
</template>

<script setup>
defineProps({
  message: {
    type: String,
    default: 'Loading...'
  }
});
</script>
