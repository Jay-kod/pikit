<script setup>
import { computed, onMounted, ref } from 'vue';
import { api } from '../../services/api';
import appPackage from '../../../package.json';

const DISMISSED_STORAGE_KEY = 'pikit.dismissed_broadcasts';

const broadcast = ref(null);
const dismissedIds = ref([]);

function readDismissedIds() {
  try {
    const raw = localStorage.getItem(DISMISSED_STORAGE_KEY);
    const parsed = raw ? JSON.parse(raw) : [];
    return Array.isArray(parsed) ? parsed.map(String) : [];
  } catch {
    return [];
  }
}

function compareSemver(a, b) {
  const partsA = String(a || '').replace(/^v/i, '').split('.').map(n => Number.parseInt(n, 10) || 0);
  const partsB = String(b || '').replace(/^v/i, '').split('.').map(n => Number.parseInt(n, 10) || 0);
  const maxLen = Math.max(partsA.length, partsB.length, 3);
  for (let i = 0; i < maxLen; i += 1) {
    const left = partsA[i] || 0;
    const right = partsB[i] || 0;
    if (left !== right) return left > right ? 1 : -1;
  }
  return 0;
}

const isVisible = computed(() => {
  const item = broadcast.value;
  if (!item) return false;
  if (dismissedIds.value.includes(String(item.id))) return false;
  if (item.type === 'app_update' && item.app_version) {
    return compareSemver(appPackage.version, item.app_version) < 0;
  }
  return true;
});

function dismiss() {
  if (!broadcast.value) return;
  const next = [...new Set([...dismissedIds.value, String(broadcast.value.id)])];
  dismissedIds.value = next;
  try {
    localStorage.setItem(DISMISSED_STORAGE_KEY, JSON.stringify(next));
  } catch {
    // Ignore storage write errors in restricted webviews.
  }
}

onMounted(async () => {
  dismissedIds.value = readDismissedIds();
  if (!navigator.onLine) return;
  try {
    const response = await api.get('/me/broadcast');
    broadcast.value = response?.broadcast || null;
  } catch {
    // Silently ignore banner fetch errors on secondary home check.
  }
});
</script>

<template>
  <aside
    v-if="isVisible"
    role="region"
    :aria-label="broadcast.type === 'app_update' ? 'App update available' : 'Announcement'"
    class="rounded-2xl border border-emerald-200 bg-emerald-50/90 p-4 text-emerald-950 shadow-sm dark:border-emerald-900 dark:bg-emerald-950/50 dark:text-emerald-100"
  >
    <div class="flex items-start justify-between gap-2">
      <div class="flex flex-wrap items-center gap-2">
        <span
          v-if="broadcast.type === 'app_update' && broadcast.app_version"
          class="inline-flex items-center rounded-full bg-emerald-700 px-2.5 py-0.5 text-[10px] font-bold uppercase tracking-wide text-white"
        >
          Update v{{ broadcast.app_version }}
        </span>
        <span
          v-else
          class="inline-flex items-center rounded-full bg-emerald-700 px-2.5 py-0.5 text-[10px] font-bold uppercase tracking-wide text-white"
        >
          Announcement
        </span>
        <h2 class="text-sm font-bold text-slate-900 dark:text-slate-100">{{ broadcast.title }}</h2>
      </div>
      <button
        type="button"
        class="flex h-7 w-7 shrink-0 items-center justify-center rounded-lg text-xs font-bold text-emerald-800 hover:bg-emerald-100 dark:text-emerald-300 dark:hover:bg-emerald-900/60"
        aria-label="Dismiss alert"
        @click="dismiss"
      >
        ✕
      </button>
    </div>

    <p class="mt-1.5 text-xs leading-relaxed text-slate-700 dark:text-slate-300">
      {{ broadcast.body }}
    </p>

    <ul v-if="broadcast.highlights?.length" class="mt-2.5 space-y-1 pl-4 text-xs text-slate-700 dark:text-slate-200 list-disc">
      <li v-for="(item, idx) in broadcast.highlights" :key="idx">{{ item }}</li>
    </ul>

    <div v-if="broadcast.download_url" class="mt-3 flex flex-wrap items-center gap-2">
      <a
        :href="broadcast.download_url"
        target="_blank"
        rel="noopener noreferrer"
        class="inline-flex min-h-9 items-center gap-1.5 rounded-xl bg-emerald-700 px-3.5 py-1.5 text-xs font-bold text-white shadow-sm transition hover:bg-emerald-800"
      >
        Download update
        <span aria-hidden="true">↗</span>
      </a>
    </div>
  </aside>
</template>
