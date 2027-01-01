<template>
  <span class="relative block">
    <input
      :id="id"
      :value="modelValue"
      :type="isVisible ? 'text' : 'password'"
      :autocomplete="autocomplete"
      :placeholder="placeholder"
      :required="required"
      :minlength="minlength"
      :maxlength="maxlength"
      :aria-label="ariaLabel"
      class="w-full rounded-xl border border-slate-200 text-sm text-slate-900 placeholder:text-slate-400 transition focus:border-emerald-600 focus:bg-white focus:outline-none focus:ring-2 focus:ring-emerald-600/15 dark:border-slate-700 dark:text-slate-100 dark:placeholder:text-slate-500 dark:focus:bg-slate-800"
      :class="compact ? 'h-10 bg-slate-50/70 px-3 pr-10 dark:bg-slate-800/80' : 'min-h-12 bg-white px-3.5 py-3 pr-12 dark:bg-slate-800'"
      @input="$emit('update:modelValue', $event.target.value)"
    >
    <button
      type="button"
      class="absolute inset-y-0 right-0 grid place-items-center text-slate-400 hover:text-slate-700 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-emerald-600 dark:text-slate-400 dark:hover:text-slate-100"
      :class="compact ? 'w-10' : 'w-12'"
      :aria-label="isVisible ? 'Hide password' : 'Show password'"
      :aria-pressed="isVisible"
      @click="isVisible = !isVisible"
    >
      <svg v-if="isVisible" :class="compact ? 'h-4 w-4' : 'h-5 w-5'" viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true">
        <path d="M3 3l18 18M10.6 10.7A2 2 0 0012 14a2 2 0 001.4-.6M9.9 4.2A10.7 10.7 0 0112 4c5.5 0 9 4.5 10 8a11.7 11.7 0 01-2.1 3.7M6.6 6.6A11.8 11.8 0 002 12c1 3.5 4.5 8 10 8 1.6 0 3-.3 4.2-.8" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" />
      </svg>
    <svg v-else :class="compact ? 'h-4 w-4' : 'h-5 w-5'" viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true">
        <path d="M2 12c1-3.5 4.5-8 10-8s9 4.5 10 8c-1 3.5-4.5 8-10 8S3 15.5 2 12z" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" />
        <circle cx="12" cy="12" r="3" stroke-width="1.8" />
      </svg>
    </button>
  </span>
</template>

<script setup>
import { ref } from 'vue';

defineProps({
  id: { type: String, required: true },
  modelValue: { type: String, default: '' },
  autocomplete: { type: String, default: 'current-password' },
  placeholder: { type: String, default: '' },
  compact: { type: Boolean, default: false },
  required: { type: Boolean, default: false },
  minlength: { type: Number, default: undefined },
  maxlength: { type: Number, default: 255 },
  ariaLabel: { type: String, required: true },
});

defineEmits(['update:modelValue']);

const isVisible = ref(false);
</script>
