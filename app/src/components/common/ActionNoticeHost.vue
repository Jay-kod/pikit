<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { useActionNoticesStore } from '../../stores/actionNotices';

const actionNotices = useActionNoticesStore();
const pendingNotice = computed(() => actionNotices.notices.find(notice => notice.status === 'pending') || null);
const toastNotices = computed(() => actionNotices.notices.filter(notice => notice.status !== 'pending'));
const prompt = ref(null);
const firstPromptButton = ref(null);

watch(() => pendingNotice.value?.id, async (id) => {
  if (!id) return;
  await nextTick();
  firstPromptButton.value?.focus();
});

function cardClasses(status) {
  return {
    pending: 'border-amber-400/80 bg-gradient-to-r from-amber-100 to-amber-200/85 text-amber-950 shadow-amber-950/15 dark:border-amber-500/60 dark:from-amber-950 dark:to-amber-900/95 dark:text-amber-50 dark:shadow-black/50',
    running: 'border-sky-400/80 bg-gradient-to-r from-sky-100 to-sky-200/85 text-sky-950 shadow-sky-950/15 dark:border-sky-500/60 dark:from-sky-950 dark:to-sky-900/95 dark:text-sky-50 dark:shadow-black/50',
    success: 'border-emerald-400/80 bg-gradient-to-r from-emerald-100 to-emerald-200/85 text-emerald-950 shadow-emerald-950/15 dark:border-emerald-500/60 dark:from-emerald-950 dark:to-emerald-900/95 dark:text-emerald-50 dark:shadow-black/50',
    failure: 'border-rose-400/80 bg-gradient-to-r from-rose-100 to-rose-200/85 text-rose-950 shadow-rose-950/15 dark:border-rose-500/60 dark:from-rose-950 dark:to-rose-900/95 dark:text-rose-50 dark:shadow-black/50',
    warning: 'border-amber-400/80 bg-gradient-to-r from-amber-100 to-amber-200/85 text-amber-950 shadow-amber-950/15 dark:border-amber-500/60 dark:from-amber-950 dark:to-amber-900/95 dark:text-amber-50 dark:shadow-black/50',
    info: 'border-blue-400/80 bg-gradient-to-r from-blue-100 to-blue-200/85 text-blue-950 shadow-blue-950/15 dark:border-blue-500/60 dark:from-blue-950 dark:to-blue-900/95 dark:text-blue-50 dark:shadow-black/50',
    cancelled: 'border-slate-300 bg-gradient-to-r from-slate-100 to-slate-200/85 text-slate-900 shadow-slate-900/15 dark:border-slate-600 dark:from-slate-900 dark:to-slate-800/95 dark:text-slate-100 dark:shadow-black/50',
  }[status] || 'border-slate-300 bg-gradient-to-r from-slate-100 to-slate-200/85 text-slate-900 shadow-slate-900/15 dark:border-slate-600 dark:from-slate-900 dark:to-slate-800/95 dark:text-slate-100 dark:shadow-black/50';
}

function iconClasses(status) {
  return {
    pending: 'bg-amber-600 text-white shadow-sm dark:bg-amber-500 dark:text-amber-950',
    running: 'bg-sky-600 text-white shadow-sm dark:bg-sky-500 dark:text-sky-950',
    success: 'bg-emerald-600 text-white shadow-sm dark:bg-emerald-500 dark:text-emerald-950',
    failure: 'bg-rose-600 text-white shadow-sm dark:bg-rose-500 dark:text-rose-950',
    warning: 'bg-amber-600 text-white shadow-sm dark:bg-amber-500 dark:text-amber-950',
    info: 'bg-blue-600 text-white shadow-sm dark:bg-blue-500 dark:text-blue-950',
    cancelled: 'bg-slate-600 text-white shadow-sm dark:bg-slate-500 dark:text-slate-950',
  }[status] || 'bg-slate-700 text-white dark:bg-slate-600 dark:text-slate-100';
}

function primaryButtonClasses(status) {
  return {
    pending: 'bg-amber-700 text-white hover:bg-amber-800 focus-visible:ring-amber-600',
    running: 'bg-sky-700 text-white hover:bg-sky-800 focus-visible:ring-sky-600',
    success: 'bg-emerald-700 text-white hover:bg-emerald-800 focus-visible:ring-emerald-600',
    failure: 'bg-rose-700 text-white hover:bg-rose-800 focus-visible:ring-rose-600',
    warning: 'bg-amber-700 text-white hover:bg-amber-800 focus-visible:ring-amber-600',
    info: 'bg-blue-700 text-white hover:bg-blue-800 focus-visible:ring-blue-600',
    cancelled: 'bg-slate-700 text-white hover:bg-slate-800 focus-visible:ring-slate-600',
  }[status] || 'bg-slate-800 text-white hover:bg-slate-900 focus-visible:ring-slate-600';
}

function progressBarClasses(status) {
  return {
    pending: 'bg-amber-700 dark:bg-amber-400',
    running: 'bg-sky-700 dark:bg-sky-400',
    success: 'bg-emerald-700 dark:bg-emerald-400',
    failure: 'bg-rose-700 dark:bg-rose-400',
    warning: 'bg-amber-700 dark:bg-amber-400',
    info: 'bg-blue-700 dark:bg-blue-400',
    cancelled: 'bg-slate-600 dark:bg-slate-400',
  }[status] || 'bg-emerald-700 dark:bg-emerald-400';
}

function handlePromptKeydown(event) {
  if (event.key === 'Escape') {
    event.preventDefault();
    actionNotices.runAction(pendingNotice.value.id, 'secondary');
    return;
  }

  if (event.key !== 'Tab') return;
  const buttons = prompt.value?.querySelectorAll('button:not(:disabled)');
  if (!buttons?.length) return;
  const first = buttons[0];
  const last = buttons[buttons.length - 1];

  if (event.shiftKey && document.activeElement === first) {
    event.preventDefault();
    last.focus();
  } else if (!event.shiftKey && document.activeElement === last) {
    event.preventDefault();
    first.focus();
  }
}

function handleBackIntercept(event) {
  if (pendingNotice.value) {
    actionNotices.runAction(pendingNotice.value.id, 'secondary');
    event.preventDefault();
  }
}

onMounted(() => {
  window.addEventListener('pikit:back-intercept', handleBackIntercept);
});

onBeforeUnmount(() => {
  window.removeEventListener('pikit:back-intercept', handleBackIntercept);
  if (pendingNotice.value) {
    actionNotices.runAction(pendingNotice.value.id, 'secondary');
  }
});
</script>

<template>
  <Transition name="action-prompt">
    <div
      v-if="pendingNotice"
      class="fixed inset-0 z-[130] flex items-center justify-center bg-slate-950/50 p-4"
    >
      <article
        ref="prompt"
        role="alertdialog"
        aria-modal="true"
        :aria-labelledby="`action-notice-title-${pendingNotice.id}`"
        :aria-describedby="`action-notice-message-${pendingNotice.id}`"
        class="w-full max-w-sm rounded-2xl border p-5 shadow-2xl"
        :class="cardClasses(pendingNotice.status)"
        @keydown="handlePromptKeydown"
      >
        <div class="flex items-start gap-3">
          <span class="grid h-10 w-10 shrink-0 place-items-center rounded-xl" :class="iconClasses(pendingNotice.status)" aria-hidden="true">
            <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor"><path d="M12 9v4m0 4h.01M10.3 3.9 2.6 17.2A2 2 0 0 0 4.3 20h15.4a2 2 0 0 0 1.7-2.8L13.7 3.9a2 2 0 0 0-3.4 0Z" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" /></svg>
          </span>
          <div class="min-w-0 flex-1">
            <h2 :id="`action-notice-title-${pendingNotice.id}`" class="text-sm font-bold">{{ pendingNotice.title }}</h2>
            <p :id="`action-notice-message-${pendingNotice.id}`" class="mt-1 text-xs leading-relaxed opacity-80">{{ pendingNotice.message }}</p>
          </div>
        </div>
        <div class="mt-5 flex flex-row-reverse gap-2">
          <button
            type="button"
            class="min-h-11 flex-1 rounded-xl px-4 py-2.5 text-sm font-bold focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-offset-2"
            :class="primaryButtonClasses(pendingNotice.status)"
            @click="actionNotices.runAction(pendingNotice.id, 'primary')"
          >{{ pendingNotice.primaryLabel }}</button>
          <button
            ref="firstPromptButton"
            type="button"
            class="min-h-11 flex-1 rounded-xl border border-current/20 bg-white/70 px-4 py-2.5 text-sm font-semibold text-slate-700 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-600 dark:bg-slate-900/70 dark:text-slate-100"
            @click="actionNotices.runAction(pendingNotice.id, 'secondary')"
          >{{ pendingNotice.secondaryLabel }}</button>
        </div>
      </article>
    </div>
  </Transition>

  <div class="pointer-events-none fixed inset-x-0 top-[calc(env(safe-area-inset-top)+0.75rem)] z-[120] mx-auto max-h-[calc(100dvh-5rem)] w-full max-w-lg overflow-y-auto px-3">
    <TransitionGroup name="action-toast" tag="div" class="relative flex flex-col items-end gap-2">
      <article
        v-for="notice in toastNotices"
        :key="notice.id"
        :role="notice.status === 'failure' ? 'alert' : 'status'"
        :aria-live="notice.status === 'failure' ? 'assertive' : 'polite'"
        aria-atomic="true"
        class="pointer-events-auto relative w-fit max-w-[min(21rem,calc(100vw-1.5rem))] overflow-hidden rounded-2xl border px-3 py-2.5 shadow-xl backdrop-blur-md"
        :class="cardClasses(notice.status)"
      >
        <div class="flex items-start gap-2.5">
          <span class="grid h-8 w-8 shrink-0 place-items-center rounded-xl" :class="iconClasses(notice.status)" aria-hidden="true">
            <svg v-if="notice.status === 'running'" class="h-4 w-4 animate-spin" viewBox="0 0 24 24" fill="none"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4" /><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 0 1 8-8V0C5.4 0 0 5.4 0 12h4z" /></svg>
            <svg v-else-if="notice.status === 'success'" class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor"><path d="m5 12 4 4L19 6" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" /></svg>
            <svg v-else-if="notice.status === 'failure' || notice.status === 'warning' || notice.status === 'pending'" class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor"><path d="M12 9v4m0 4h.01M10.3 3.9 2.6 17.2A2 2 0 0 0 4.3 20h15.4a2 2 0 0 0 1.7-2.8L13.7 3.9a2 2 0 0 0-3.4 0Z" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" /></svg>
            <svg v-else class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor"><path d="M12 8v4m0 4h.01M22 12a10 10 0 1 1-20 0 10 10 0 0 1 20 0Z" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" /></svg>
          </span>
          <div class="min-w-0 pt-0.5">
            <div class="text-xs font-bold leading-4">{{ notice.title }}</div>
            <div v-if="notice.message" class="mt-0.5 text-[11px] leading-4 opacity-85">{{ notice.message }}</div>
          </div>
          <button
            v-if="notice.dismissible"
            type="button"
            class="-mr-1 -mt-0.5 grid h-7 w-7 shrink-0 place-items-center rounded-lg opacity-70 transition hover:bg-black/5 hover:opacity-100 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-600 dark:hover:bg-white/10"
            aria-label="Dismiss notification"
            @click="actionNotices.dismiss(notice.id)"
          >
            <svg class="h-3.5 w-3.5" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path d="M4.22 4.22a.75.75 0 0 1 1.06 0L10 8.94l4.72-4.72a.75.75 0 1 1 1.06 1.06L11.06 10l4.72 4.72a.75.75 0 1 1-1.06 1.06L10 11.06l-4.72 4.72a.75.75 0 1 1-1.06-1.06L8.94 10 4.22 5.28a.75.75 0 0 1 0-1.06Z" /></svg>
          </button>
        </div>
        <div v-if="notice.primaryLabel || notice.secondaryLabel" class="mt-2 flex justify-end gap-1.5">
          <button
            v-if="notice.secondaryLabel"
            type="button"
            class="min-h-8 rounded-lg border border-current/20 bg-white/60 px-2.5 py-1 text-[11px] font-semibold focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-600 dark:bg-slate-900/50"
            @click="actionNotices.runAction(notice.id, 'secondary')"
          >{{ notice.secondaryLabel }}</button>
          <button
            v-if="notice.primaryLabel"
            type="button"
            class="min-h-8 rounded-lg px-2.5 py-1 text-[11px] font-bold focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-offset-2"
            :class="primaryButtonClasses(notice.status)"
            @click="actionNotices.runAction(notice.id, 'primary')"
          >{{ notice.primaryLabel }}</button>
        </div>
        <div
          v-if="notice.duration > 0"
          class="absolute inset-x-0 bottom-0 h-[3px] bg-black/10 dark:bg-white/15"
          aria-hidden="true"
        >
          <span
            :key="`${notice.id}-${notice.timerKey}`"
            class="action-toast-progress block h-full w-full origin-left"
            :class="progressBarClasses(notice.status)"
            :style="{ animationDuration: `${notice.duration}ms` }"
          />
        </div>
      </article>
    </TransitionGroup>
  </div>
</template>

<style scoped>
.action-prompt-enter-active,
.action-prompt-leave-active,
.action-toast-enter-active,
.action-toast-leave-active,
.action-toast-move {
  transition: opacity 180ms ease, transform 180ms ease;
}

.action-prompt-enter-from,
.action-prompt-leave-to {
  opacity: 0;
  transform: translateY(-8px);
}

.action-toast-enter-from,
.action-toast-leave-to {
  opacity: 0;
  transform: translate3d(12px, -6px, 0);
}

.action-toast-leave-active {
  position: absolute;
  right: 0;
  left: auto;
}

.action-toast-progress {
  animation-name: action-toast-drain;
  animation-timing-function: linear;
  animation-fill-mode: forwards;
  will-change: transform;
}

@keyframes action-toast-drain {
  from {
    transform: scaleX(1);
  }
  to {
    transform: scaleX(0);
  }
}

@media (prefers-reduced-motion: reduce) {
  .action-prompt-enter-active,
  .action-prompt-leave-active,
  .action-toast-enter-active,
  .action-toast-leave-active,
  .action-toast-move {
    transition: none;
  }
}
</style>
