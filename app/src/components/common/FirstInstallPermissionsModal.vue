<script setup>
import { computed } from 'vue';
import { usePermissionsStore } from '../../stores/permissions';

const permissionsStore = usePermissionsStore();

const isVisible = computed(() => (
  permissionsStore.isNative
  && permissionsStore.hasLoaded
  && !permissionsStore.hasPromptedOnInstall
  && permissionsStore.needsAction
));

const permissionBadges = computed(() => permissionsStore.missingItems);

async function allowPermissions() {
  try {
    await permissionsStore.requestAll();
  } finally {
    permissionsStore.markInitialPromptHandled();
  }
}

function skipForNow() {
  permissionsStore.markInitialPromptHandled();
}
</script>

<template>
  <Transition name="pikit-modal-fade">
    <div
      v-if="isVisible"
      class="fixed inset-0 z-[900] flex items-end justify-center bg-slate-950/65 p-4 backdrop-blur-[2px] sm:items-center"
      role="dialog"
      aria-modal="true"
      aria-labelledby="first-install-perms-title"
    >
      <div class="w-full max-w-md overflow-hidden rounded-3xl border border-slate-200 bg-white p-5 shadow-2xl dark:border-slate-800 dark:bg-slate-900">
        <div class="flex items-start gap-3.5">
          <div class="flex h-11 w-11 shrink-0 items-center justify-center rounded-2xl bg-emerald-50 text-emerald-700 dark:bg-emerald-950/70 dark:text-emerald-300" aria-hidden="true">
            <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.9" d="M12 3l8 3v5c0 5-3.4 8.5-8 10-4.6-1.5-8-5-8-10V6l8-3z" />
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.9" d="m9 12 2 2 4-4" />
            </svg>
          </div>
          <div class="min-w-0 flex-1">
            <span class="inline-flex items-center rounded-full bg-emerald-50 px-2.5 py-0.5 text-[10px] font-bold uppercase tracking-wider text-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-300">
              First-time setup
            </span>
            <h2 id="first-install-perms-title" class="mt-1.5 text-lg font-extrabold tracking-tight text-slate-900 dark:text-white">
              Allow essential app permissions
            </h2>
            <p class="mt-1 text-xs leading-relaxed text-slate-500 dark:text-slate-400">
              Turn these on now so Pikit can alert you, scan documents, and pinpoint exact delivery locations.
            </p>
          </div>
        </div>

        <ul class="mt-4 space-y-2.5">
          <li
            v-for="item in permissionBadges"
            :key="item.key"
            class="flex items-start gap-3 rounded-2xl border border-slate-100 bg-slate-50/80 p-3 dark:border-slate-800 dark:bg-slate-800/50"
          >
            <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-xl bg-white text-emerald-700 shadow-sm dark:bg-slate-900 dark:text-emerald-300" aria-hidden="true">
              <svg v-if="item.key === 'notifications'" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 17h5l-1.4-1.4A2 2 0 0118 14.2V11a6 6 0 00-4.5-5.8V4a1.5 1.5 0 00-3 0v1.2A6 6 0 006 11v3.2a2 2 0 01-.6 1.4L4 17h5m6 0a3 3 0 01-6 0" /></svg>
              <svg v-else-if="item.key === 'camera'" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 8a2 2 0 012-2h2l1.5-2h7L17 6h2a2 2 0 012 2v10a2 2 0 01-2 2H5a2 2 0 01-2-2V8z" /><circle cx="12" cy="13" r="3.5" stroke-width="2" /></svg>
              <svg v-else-if="item.key === 'location'" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 10c0 5-7 11-7 11S5 15 5 10a7 7 0 1114 0z" /><circle cx="12" cy="10" r="2.2" stroke-width="2" /></svg>
              <svg v-else class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><rect x="3" y="5" width="18" height="14" rx="2" stroke-width="2" /><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="m3 16 5-5 4 4 3-3 6 6" /></svg>
            </span>
            <div class="min-w-0 flex-1">
              <p class="text-xs font-bold text-slate-900 dark:text-slate-100">{{ item.title }}</p>
              <p class="mt-0.5 text-[11px] leading-snug text-slate-500 dark:text-slate-400">{{ item.description }}</p>
            </div>
          </li>
        </ul>

        <p class="mt-3 text-[11px] text-slate-500 dark:text-slate-400">
          If you skip now, a <strong class="font-semibold text-amber-700 dark:text-amber-300">Needs action</strong> reminder will stay on your Profile page until allowed.
        </p>

        <div class="mt-4 space-y-2">
          <button
            type="button"
            class="min-h-12 w-full rounded-xl bg-emerald-700 px-4 py-3 text-sm font-bold text-white shadow-sm transition hover:bg-emerald-800 disabled:opacity-60"
            :disabled="permissionsStore.isRequesting"
            @click="allowPermissions"
          >
            {{ permissionsStore.isRequesting ? 'Requesting permissions...' : 'Allow permissions' }}
          </button>
          <button
            type="button"
            class="min-h-10 w-full rounded-xl px-4 py-2 text-xs font-semibold text-slate-500 transition hover:bg-slate-100 dark:text-slate-400 dark:hover:bg-slate-800"
            :disabled="permissionsStore.isRequesting"
            @click="skipForNow"
          >
            Skip for now
          </button>
        </div>
      </div>
    </div>
  </Transition>
</template>

<style scoped>
.pikit-modal-fade-enter-active,
.pikit-modal-fade-leave-active {
  transition: opacity 200ms ease;
}

.pikit-modal-fade-enter-from,
.pikit-modal-fade-leave-to {
  opacity: 0;
}
</style>
