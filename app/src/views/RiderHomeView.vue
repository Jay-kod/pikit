<script setup>
import { onMounted, onUnmounted, ref, computed } from 'vue';
import { useRouter } from 'vue-router';
import { useRiderStore } from '../stores/rider';
import { useAuthStore } from '../stores/auth';
import { useActionNoticesStore } from '../stores/actionNotices';
import LoadingState from '../components/common/LoadingState.vue';
import ErrorState from '../components/common/ErrorState.vue';
import OfflineState from '../components/common/OfflineState.vue';
import AppUpdateBanner from '../components/common/AppUpdateBanner.vue';

const router = useRouter();
const riderStore = useRiderStore();
const authStore = useAuthStore();
const actionNotices = useActionNoticesStore();

const isOffline = ref(!navigator.onLine);
const isLoading = ref(true);
const isRefreshing = ref(false);
const errorMessage = ref('');
const activeScope = ref('active');
const isTogglingAvailability = ref(false);

const firstName = computed(() => authStore.user?.name?.trim().split(/\s+/)[0] || 'Rider');
const timeGreeting = computed(() => {
  const hour = new Date().getHours();
  if (hour < 12) return 'Good morning';
  if (hour < 17) return 'Good afternoon';
  return 'Good evening';
});

const isAvailable = computed(() => !!riderStore.profile?.is_available);
const isSuspended = computed(() => riderStore.profile?.status === 'suspended');
const isPendingApproval = computed(() =>
  riderStore.profile?.status === 'pending'
  || (!riderStore.profile && authStore.riderStatus === 'pending')
);
const isHeroEmerald = computed(() => isAvailable.value && !isSuspended.value && !isPendingApproval.value);
let pollingInterval = null;

const statusLabels = {
  rider_assigned: ['bg-sky-100 text-sky-800 dark:bg-sky-950/70 dark:text-sky-300', 'Assigned'],
  at_depot: ['bg-sky-100 text-sky-800 dark:bg-sky-950/70 dark:text-sky-300', 'At depot'],
  picked_up: ['bg-orange-100 text-orange-800 dark:bg-orange-950/70 dark:text-orange-300', 'Picked up'],
  in_transit: ['bg-orange-100 text-orange-800 dark:bg-orange-950/70 dark:text-orange-300', 'In transit'],
  arrived: ['bg-purple-100 text-purple-800 dark:bg-purple-950/70 dark:text-purple-300', 'Arrived'],
  delivered: ['bg-emerald-100 text-emerald-800 dark:bg-emerald-950/70 dark:text-emerald-300', 'Delivered'],
  completed: ['bg-emerald-100 text-emerald-800 dark:bg-emerald-950/70 dark:text-emerald-300', 'Completed'],
  failed_pickup: ['bg-rose-100 text-rose-800 dark:bg-rose-950/70 dark:text-rose-300', 'Failed pickup'],
  failed_delivery: ['bg-rose-100 text-rose-800 dark:bg-rose-950/70 dark:text-rose-300', 'Failed delivery'],
  cancelled: ['bg-slate-200 text-slate-700 dark:bg-slate-800 dark:text-slate-300', 'Cancelled'],
};

function badge(status) {
  return statusLabels[status] || ['bg-slate-100 text-slate-800 dark:bg-slate-800 dark:text-slate-200', status];
}

function updateOnlineStatus() {
  isOffline.value = !navigator.onLine;
}

async function loadDashboard(silent = false) {
  if (silent) {
    if (isRefreshing.value || isOffline.value || document.hidden) return;
    isRefreshing.value = true;
  } else {
    isLoading.value = true;
    errorMessage.value = '';
  }

  const requestOptions = silent ? { backgroundPoll: true } : {};

  try {
    await Promise.all([
      riderStore.fetchProfile(requestOptions),
      riderStore.fetchJobs(activeScope.value, requestOptions),
    ]);
    if (riderStore.profile?.status === 'approved' && authStore.user?.role !== 'rider') {
      authStore.fetchUser().catch(() => {});
    }
    errorMessage.value = '';
  } catch (err) {
    if (!silent) {
      errorMessage.value = err.message || 'Could not load your rider dashboard.';
    }
  } finally {
    isLoading.value = false;
    isRefreshing.value = false;
  }
}

function handleVisibilityChange() {
  if (!document.hidden && !isOffline.value) {
    loadDashboard(true);
  }
}

async function switchScope(scope) {
  if (activeScope.value === scope) return;
  activeScope.value = scope;
  isLoading.value = true;
  errorMessage.value = '';
  try {
    await riderStore.fetchJobs(scope);
  } catch (err) {
    errorMessage.value = err.message || 'Could not load jobs.';
  } finally {
    isLoading.value = false;
  }
}

async function toggleAvailability() {
  if (isTogglingAvailability.value) return;
  isTogglingAvailability.value = true;
  try {
    const next = !isAvailable.value;
    await riderStore.toggleAvailability(next);
    actionNotices.show({
      status: 'success',
      title: next ? 'You are now on duty' : 'You are now off duty',
      message: next ? 'Operations can assign pickups to you.' : 'You will not receive new assignments until you go back on duty.',
    });
  } catch (err) {
    actionNotices.show({
      status: 'failure',
      title: 'Could not update status',
      message: err.serverMessage || err.message || 'Please try again.',
    });
  } finally {
    isTogglingAvailability.value = false;
  }
}

function openJob(id) {
  router.push({ name: 'rider-job-detail', params: { id } });
}

onMounted(() => {
  window.addEventListener('online', updateOnlineStatus);
  window.addEventListener('offline', updateOnlineStatus);
  document.addEventListener('visibilitychange', handleVisibilityChange);
  loadDashboard();
  pollingInterval = window.setInterval(() => {
    if (!document.hidden && navigator.onLine && !isLoading.value && !isRefreshing.value) {
      loadDashboard(true);
    }
  }, 25000);
});

onUnmounted(() => {
  if (pollingInterval) window.clearInterval(pollingInterval);
  window.removeEventListener('online', updateOnlineStatus);
  window.removeEventListener('offline', updateOnlineStatus);
  document.removeEventListener('visibilitychange', handleVisibilityChange);
});
</script>

<template>
  <div class="app-shell-page mx-auto max-w-lg bg-slate-50 dark:bg-slate-950">
    <main class="space-y-4 px-4 pb-8 pt-4">
      <AppUpdateBanner />

      <!-- Rider Fleet Hero & Wallet Card -->
      <section
        class="rounded-3xl p-5 text-white shadow-lg transition-colors"
        :class="isHeroEmerald
          ? 'bg-gradient-to-br from-emerald-800 via-emerald-900 to-emerald-950 shadow-emerald-950/20'
          : 'bg-gradient-to-br from-slate-800 via-slate-900 to-slate-950 shadow-slate-950/20'"
      >
        <div class="flex items-start justify-between gap-3">
          <div class="min-w-0">
            <div class="text-[11px] font-bold uppercase tracking-[0.14em] text-white/75">{{ timeGreeting }}</div>
            <h1 class="mt-0.5 truncate text-2xl font-extrabold tracking-tight text-white">Hi, {{ firstName }}</h1>
            <div class="mt-1 flex items-center gap-1.5 text-xs text-white/80">
              <span
                class="h-2 w-2 rounded-full"
                :class="isSuspended ? 'bg-rose-400' : isPendingApproval ? 'bg-amber-400' : isAvailable ? 'bg-emerald-300' : 'bg-slate-400'"
                aria-hidden="true"
              />
              <span>
                {{ isSuspended ? 'Account suspended' : isPendingApproval ? 'Pending admin approval' : isAvailable ? 'On duty · Receiving jobs' : 'Off duty · Not receiving jobs' }}
              </span>
            </div>
          </div>

          <div class="flex shrink-0 items-center gap-2">
            <button
              type="button"
              :disabled="isRefreshing || isLoading || isOffline"
              class="flex h-10 w-10 items-center justify-center rounded-full bg-white/15 text-white ring-1 ring-inset ring-white/15 transition hover:bg-white/25 disabled:opacity-50"
              aria-label="Refresh jobs"
              title="Refresh jobs"
              @click="loadDashboard(true)"
            >
              <svg class="h-4 w-4" :class="{ 'animate-spin': isRefreshing }" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h5M20 20v-5h-5M5.64 18.36A9 9 0 0019 12m-1.64-6.36A9 9 0 005 12" />
              </svg>
            </button>
            <button
              type="button"
              :disabled="isTogglingAvailability || isOffline || isSuspended || isPendingApproval"
              :aria-pressed="isAvailable"
              class="inline-flex min-h-10 items-center gap-1.5 rounded-full px-3.5 text-xs font-bold shadow-sm transition active:scale-95 disabled:opacity-60"
              :class="isAvailable ? 'bg-white text-emerald-950' : 'bg-emerald-600 text-white hover:bg-emerald-500'"
              @click="toggleAvailability"
            >
              <span>{{ isPendingApproval ? 'Pending' : isAvailable ? 'Go off duty' : 'Go on duty' }}</span>
            </button>
          </div>
        </div>

        <div class="mt-5">
          <div class="text-[11px] font-semibold uppercase tracking-wider text-white/75">Pending payout</div>
          <div class="mt-0.5 font-mono text-3xl font-black tracking-tight text-white">
            {{ riderStore.formatKoboToNaira(riderStore.stats.pending_payout_kobo) }}
          </div>
        </div>

        <div class="mt-4 grid grid-cols-3 gap-2 border-t border-white/15 pt-3.5">
          <div class="rounded-xl bg-white/10 px-2.5 py-2">
            <div class="text-[10px] font-medium text-white/70">Paid out</div>
            <div class="mt-0.5 truncate font-mono text-xs font-bold text-white">
              {{ riderStore.formatKoboToNaira(riderStore.stats.paid_out_kobo) }}
            </div>
          </div>
          <div class="rounded-xl bg-white/10 px-2.5 py-2">
            <div class="text-[10px] font-medium text-white/70">Active jobs</div>
            <div class="mt-0.5 font-mono text-xs font-bold text-white">{{ riderStore.stats.active_jobs_count }}</div>
          </div>
          <div class="rounded-xl bg-white/10 px-2.5 py-2">
            <div class="text-[10px] font-medium text-white/70">Completed</div>
            <div class="mt-0.5 font-mono text-xs font-bold text-white">{{ riderStore.stats.completed_jobs_count }}</div>
          </div>
        </div>
      </section>

      <!-- Account / Duty Banners -->
      <div
        v-if="isSuspended"
        role="alert"
        class="rounded-2xl border border-rose-200 bg-rose-50 px-4 py-3 text-xs font-medium text-rose-800 dark:border-rose-900 dark:bg-rose-950/60 dark:text-rose-200"
      >
        Your rider account is suspended. Contact Pikit operations before taking or updating jobs.
      </div>
      <div
        v-else-if="!isLoading && isPendingApproval"
        role="status"
        class="rounded-2xl border border-amber-200 bg-amber-50 px-4 py-3 text-xs font-medium text-amber-900 dark:border-amber-900 dark:bg-amber-950/50 dark:text-amber-200"
      >
        Your rider account is awaiting administrator approval. Once approved, you can go on duty to receive depot pickups.
      </div>
      <div
        v-else-if="!isLoading && !isAvailable"
        role="status"
        class="flex items-center justify-between gap-3 rounded-2xl border border-amber-200 bg-amber-50 px-4 py-3 text-xs font-medium text-amber-900 dark:border-amber-900 dark:bg-amber-950/50 dark:text-amber-200"
      >
        <span>You are off duty. Tap Go on duty when ready for new dispatches.</span>
        <button
          type="button"
          :disabled="isTogglingAvailability || isOffline"
          class="shrink-0 rounded-xl bg-emerald-700 px-3 py-2 text-xs font-bold text-white shadow-xs transition hover:bg-emerald-800 disabled:opacity-60"
          @click="toggleAvailability"
        >
          {{ isTogglingAvailability ? 'Updating...' : 'Go on duty' }}
        </button>
      </div>

      <!-- Scope Switcher Tabs -->
      <div class="grid grid-cols-2 gap-1.5 rounded-2xl border border-slate-200 bg-slate-200/60 p-1 dark:border-slate-800 dark:bg-slate-900">
        <button
          type="button"
          class="flex min-h-10 items-center justify-center gap-2 rounded-xl text-xs font-bold transition"
          :class="activeScope === 'active'
            ? 'bg-white text-emerald-800 shadow-xs dark:bg-slate-800 dark:text-emerald-300'
            : 'text-slate-600 dark:text-slate-400'"
          @click="switchScope('active')"
        >
          <span>Active queue</span>
          <span
            class="rounded-full px-2 py-0.5 font-mono text-[10px]"
            :class="activeScope === 'active'
              ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300'
              : 'bg-slate-300/70 text-slate-700 dark:bg-slate-800 dark:text-slate-300'"
          >
            {{ riderStore.stats.active_jobs_count }}
          </span>
        </button>
        <button
          type="button"
          class="flex min-h-10 items-center justify-center gap-2 rounded-xl text-xs font-bold transition"
          :class="activeScope === 'completed'
            ? 'bg-white text-emerald-800 shadow-xs dark:bg-slate-800 dark:text-emerald-300'
            : 'text-slate-600 dark:text-slate-400'"
          @click="switchScope('completed')"
        >
          <span>History</span>
          <span
            class="rounded-full px-2 py-0.5 font-mono text-[10px]"
            :class="activeScope === 'completed'
              ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300'
              : 'bg-slate-300/70 text-slate-700 dark:bg-slate-800 dark:text-slate-300'"
          >
            {{ riderStore.stats.completed_jobs_count }}
          </span>
        </button>
      </div>

      <!-- States -->
      <OfflineState v-if="isOffline" @retry="loadDashboard" />
      <LoadingState v-else-if="isLoading" />
      <ErrorState v-else-if="errorMessage" :message="errorMessage" @retry="loadDashboard" />

      <section
        v-else-if="riderStore.jobs.length === 0"
        class="rounded-2xl border border-dashed border-slate-300 bg-white p-6 text-center dark:border-slate-700 dark:bg-slate-900"
      >
        <div class="mx-auto flex h-12 w-12 items-center justify-center rounded-2xl bg-emerald-50 text-emerald-700 dark:bg-emerald-950/70 dark:text-emerald-300">
          <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M9 17a2 2 0 11-4 0 2 2 0 014 0zM19 17a2 2 0 11-4 0 2 2 0 014 0zM13 16V6a1 1 0 00-1-1H4a1 1 0 00-1 1v10a1 1 0 001 1h1m8-1a1 1 0 01-1 1H9m4-1V8a1 1 0 011-1h2.586a1 1 0 01.707.293l3.414 3.414a1 1 0 01.293.707V16a1 1 0 01-1 1h-1" />
          </svg>
        </div>
        <h2 class="mt-3 text-base font-bold text-slate-900 dark:text-slate-100">
          {{ activeScope === 'active' ? 'No active dispatches' : 'No completed jobs yet' }}
        </h2>
        <div class="mx-auto mt-1 max-w-xs text-xs leading-relaxed text-slate-500 dark:text-slate-400">
          {{
            activeScope === 'active'
              ? (isAvailable ? 'You are on duty. New assigned depot pickups will appear here right away.' : 'Switch on duty above so operations can dispatch depot pickups to you.')
              : 'Completed deliveries and closed jobs will show up here.'
          }}
        </div>
        <button
          v-if="activeScope === 'active' && !isAvailable && !isSuspended && !isPendingApproval"
          type="button"
          :disabled="isTogglingAvailability || isOffline"
          class="mt-4 inline-flex min-h-11 items-center justify-center rounded-xl bg-emerald-700 px-5 text-xs font-bold text-white shadow-sm hover:bg-emerald-800 disabled:opacity-60"
          @click="toggleAvailability"
        >
          Go on duty now
        </button>
      </section>

      <!-- Job Dispatch Cards -->
      <div v-else class="space-y-3">
        <button
          v-for="job in riderStore.jobs"
          :key="job.id"
          type="button"
          class="group block w-full space-y-3 rounded-2xl border border-slate-200 bg-white p-4 text-left shadow-sm transition hover:border-emerald-300 active:scale-[0.99] dark:border-slate-800 dark:bg-slate-900 dark:hover:border-emerald-800"
          @click="openJob(job.id)"
        >
          <div class="flex items-start justify-between gap-2">
            <div class="min-w-0 flex-1">
              <div class="text-[11px] font-mono font-semibold tracking-wide text-slate-500 dark:text-slate-400">#{{ job.reference }}</div>
              <div class="mt-0.5 truncate text-base font-bold text-slate-900 dark:text-slate-100">
                {{ job.goods_description || job.depot?.name || 'Assigned parcel' }}
              </div>
            </div>
            <span class="shrink-0 rounded-full px-2.5 py-1 text-[10px] font-bold uppercase tracking-wide" :class="badge(job.status)[0]">
              {{ badge(job.status)[1] }}
            </span>
          </div>

          <div class="grid grid-cols-[minmax(0,1fr)_auto_minmax(0,1fr)] items-center gap-2 rounded-xl bg-slate-50 px-3 py-2.5 dark:bg-slate-800/80">
            <div class="min-w-0">
              <div class="flex items-center gap-1 text-[10px] font-semibold uppercase tracking-wide text-emerald-700 dark:text-emerald-400">
                <span class="h-1.5 w-1.5 rounded-full bg-emerald-600" aria-hidden="true" />
                Pickup
              </div>
              <div class="mt-0.5 truncate text-xs font-semibold text-slate-800 dark:text-slate-200">{{ job.depot?.name || 'Depot' }}</div>
            </div>
            <svg class="h-4 w-4 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 12h14m-6-6 6 6-6 6" />
            </svg>
            <div class="min-w-0">
              <div class="flex items-center gap-1 text-[10px] font-semibold uppercase tracking-wide text-sky-700 dark:text-sky-400">
                <span class="h-1.5 w-1.5 rounded-full bg-sky-600" aria-hidden="true" />
                Drop-off
              </div>
              <div class="mt-0.5 truncate text-xs font-semibold text-slate-800 dark:text-slate-200">
                {{ job.dropoff_landmark || job.dropoff_address }}
              </div>
            </div>
          </div>

          <div class="flex items-center justify-between border-t border-slate-100 pt-2.5 text-xs dark:border-slate-800">
            <div>
              <span class="text-slate-500 dark:text-slate-400">Your earning · </span>
              <span class="font-mono font-extrabold text-emerald-700 dark:text-emerald-400">
                {{ riderStore.formatKoboToNaira(job.rider_earning_kobo ?? 0) }}
              </span>
            </div>
            <span class="inline-flex items-center gap-1 font-bold text-slate-700 group-hover:text-emerald-700 dark:text-slate-200 dark:group-hover:text-emerald-300">
              Open job
              <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7" />
              </svg>
            </span>
          </div>
        </button>
      </div>
    </main>
  </div>
</template>
