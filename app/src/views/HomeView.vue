<script setup>
import { ref, computed, onMounted, onUnmounted } from 'vue';
import { useRouter } from 'vue-router';
import { useJobsStore } from '../stores/jobs';
import { useAuthStore } from '../stores/auth';
import { appContentImageUrl, loadAppContent } from '../services/appContent';
import LoadingState from '../components/common/LoadingState.vue';
import ErrorState from '../components/common/ErrorState.vue';
import OfflineState from '../components/common/OfflineState.vue';
import AppUpdateBanner from '../components/common/AppUpdateBanner.vue';

const router = useRouter();
const jobsStore = useJobsStore();
const authStore = useAuthStore();

const isOffline = ref(!navigator.onLine);
const isLoading = ref(true);
const hasError = ref(false);
const errorMessage = ref('');
const appContent = ref(null);
const appContentSource = ref('bundled');

const firstName = computed(() => authStore.user?.name?.trim().split(/\s+/)[0] || 'there');
const timeGreeting = computed(() => {
  const hour = new Date().getHours();
  if (hour < 12) return 'Good morning';
  if (hour < 17) return 'Good afternoon';
  return 'Good evening';
});

const deliveryRequests = computed(() => [...jobsStore.activeJobs].sort((a, b) => (
  Number(b.status === 'awaiting_payment') - Number(a.status === 'awaiting_payment')
)));
const pastJobs = computed(() => jobsStore.pastJobs);
const recentPastJobs = computed(() => pastJobs.value.slice(0, 4));
const completedCount = computed(() => (
  pastJobs.value.filter((job) => ['delivered', 'completed'].includes(job.status)).length
));
const needsKycAction = computed(() => {
  const status = authStore.user?.kyc_status;
  return Boolean(status && status !== 'approved');
});

const announcement = computed(() => {
  const content = appContent.value;
  const item = content?.home?.announcement;
  return content?.feature_flags?.home_announcements && item?.enabled ? item : null;
});

function updateOnlineStatus() {
  isOffline.value = !navigator.onLine;
}

function checkNetwork() {
  isOffline.value = !navigator.onLine;
  if (!isOffline.value) {
    loadDeliveries();
    loadCustomerContent();
  }
}

async function loadDeliveries() {
  isLoading.value = true;
  hasError.value = false;
  try {
    await jobsStore.fetchJobs();
  } catch (err) {
    hasError.value = true;
    errorMessage.value = err.message || 'Failed to load delivery status.';
  } finally {
    isLoading.value = false;
  }
}

async function loadCustomerContent() {
  const result = await loadAppContent();
  appContent.value = result.content;
  appContentSource.value = result.source;
}

function goToJobDetail(jobId) {
  router.push({ name: 'job-detail', params: { id: jobId } });
}

function getStatusBadge(status) {
  const map = {
    awaiting_payment: {
      bg: 'bg-amber-100 dark:bg-amber-950/70',
      text: 'text-amber-800 dark:text-amber-300',
      label: 'Awaiting Payment',
    },
    paid: {
      bg: 'bg-blue-100 dark:bg-blue-950/70',
      text: 'text-blue-800 dark:text-blue-300',
      label: 'Matching Rider',
    },
    rider_assigned: {
      bg: 'bg-sky-100 dark:bg-sky-950/70',
      text: 'text-sky-800 dark:text-sky-300',
      label: 'Rider Dispatched',
    },
    at_depot: {
      bg: 'bg-sky-100 dark:bg-sky-950/70',
      text: 'text-sky-800 dark:text-sky-300',
      label: 'At Depot',
    },
    picked_up: {
      bg: 'bg-orange-100 dark:bg-orange-950/70',
      text: 'text-orange-800 dark:text-orange-300',
      label: 'Picked Up',
    },
    in_transit: {
      bg: 'bg-orange-100 dark:bg-orange-950/70',
      text: 'text-orange-800 dark:text-orange-300',
      label: 'In Transit',
    },
    arrived: {
      bg: 'bg-purple-100 dark:bg-purple-950/70',
      text: 'text-purple-800 dark:text-purple-300',
      label: 'Rider Outside',
    },
    delivered: {
      bg: 'bg-emerald-100 dark:bg-emerald-950/70',
      text: 'text-emerald-800 dark:text-emerald-300',
      label: 'Delivered',
    },
    completed: {
      bg: 'bg-emerald-100 dark:bg-emerald-950/70',
      text: 'text-emerald-800 dark:text-emerald-300',
      label: 'Completed',
    },
    failed_pickup: {
      bg: 'bg-rose-100 dark:bg-rose-950/70',
      text: 'text-rose-800 dark:text-rose-300',
      label: 'Failed Pickup',
    },
    failed_delivery: {
      bg: 'bg-rose-100 dark:bg-rose-950/70',
      text: 'text-rose-800 dark:text-rose-300',
      label: 'Failed Delivery',
    },
    disputed: {
      bg: 'bg-purple-100 dark:bg-purple-950/70',
      text: 'text-purple-800 dark:text-purple-300',
      label: 'Disputed',
    },
    cancelled: {
      bg: 'bg-slate-200 dark:bg-slate-800',
      text: 'text-slate-700 dark:text-slate-300',
      label: 'Cancelled',
    },
    refunded: {
      bg: 'bg-rose-100 dark:bg-rose-950/70',
      text: 'text-rose-800 dark:text-rose-300',
      label: 'Refunded',
    },
  };
  return map[status] || {
    bg: 'bg-slate-100 dark:bg-slate-800',
    text: 'text-slate-800 dark:text-slate-200',
    label: status,
  };
}

onMounted(() => {
  window.addEventListener('online', updateOnlineStatus);
  window.addEventListener('offline', updateOnlineStatus);
  loadDeliveries();
  loadCustomerContent();
});

onUnmounted(() => {
  window.removeEventListener('online', updateOnlineStatus);
  window.removeEventListener('offline', updateOnlineStatus);
});
</script>

<template>
  <div class="app-shell-page mx-auto max-w-lg bg-slate-50 dark:bg-slate-950">
    <AppUpdateBanner class="mx-4 mt-4" />

    <aside
      v-if="announcement"
      class="mx-4 mt-4 rounded-2xl border border-emerald-200 bg-emerald-50 p-4 text-emerald-950 dark:border-emerald-900 dark:bg-emerald-950/50 dark:text-emerald-100"
    >
      <img
        v-if="announcement.image_url"
        :src="appContentImageUrl(announcement.image_url)"
        :alt="announcement.image_alt || ''"
        class="mb-3 max-h-40 w-full rounded-xl object-cover"
      >
      <h2 class="text-sm font-bold">{{ announcement.title }}</h2>
      <div class="mt-1 text-xs leading-relaxed">{{ announcement.body }}</div>
      <div v-if="appContentSource !== 'remote'" class="mt-2 text-[11px] text-emerald-800 dark:text-emerald-300">
        Showing saved content while offline.
      </div>
    </aside>

    <main class="space-y-5 px-4 pb-8 pt-4">
      <!-- Actionable Emerald Hero Card -->
      <section class="relative overflow-hidden rounded-3xl bg-gradient-to-br from-emerald-800 via-emerald-900 to-emerald-950 p-5 text-white shadow-lg shadow-emerald-950/20">
        <div class="flex items-center justify-between gap-2">
          <div class="text-[11px] font-bold uppercase tracking-[0.14em] text-emerald-200/90">{{ timeGreeting }}</div>
          <span class="inline-flex shrink-0 items-center gap-1.5 rounded-full bg-white/15 px-3 py-1 text-[11px] font-bold text-emerald-50 ring-1 ring-inset ring-white/15">
            <span class="h-2 w-2 rounded-full bg-emerald-300" aria-hidden="true" />
            {{ deliveryRequests.length > 0 ? `${deliveryRequests.length} active` : 'Ready' }}
          </span>
        </div>

        <div class="mt-2.5 flex items-center justify-between gap-3">
          <div class="min-w-0">
            <h1 class="truncate text-2xl font-extrabold tracking-tight text-white">Hi, {{ firstName }}</h1>
            <div class="mt-1 text-xs leading-relaxed text-emerald-100/85">Depot pickup to doorstep delivery in Keffi.</div>
          </div>

          <router-link
            :to="{ name: 'create-job' }"
            aria-label="Request a pickup"
            title="Request a pickup"
            class="flex h-14 w-14 shrink-0 items-center justify-center rounded-full bg-white text-emerald-800 shadow-lg shadow-emerald-950/30 ring-4 ring-white/20 transition hover:bg-emerald-50 active:scale-95"
          >
            <svg class="h-7 w-7" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.75" d="M12 5v14m-7-7h14" />
            </svg>
          </router-link>
        </div>

        <div class="mt-4 grid grid-cols-2 gap-3 border-t border-white/15 pt-3.5">
          <div class="flex items-center justify-between rounded-xl bg-white/10 px-3 py-2">
            <span class="text-[11px] font-medium text-emerald-100/85">Active requests</span>
            <span class="font-mono text-sm font-extrabold text-white">{{ deliveryRequests.length }}</span>
          </div>
          <div class="flex items-center justify-between rounded-xl bg-white/10 px-3 py-2">
            <span class="text-[11px] font-medium text-emerald-100/85">Completed</span>
            <span class="font-mono text-sm font-extrabold text-white">{{ completedCount }}</span>
          </div>
        </div>
      </section>

      <!-- Quick Actions Strip -->
      <section aria-label="Quick actions" class="grid grid-cols-3 gap-2.5">
        <router-link
          :to="{ name: 'deliveries' }"
          class="flex min-h-[76px] flex-col items-center justify-center gap-1.5 rounded-2xl border border-slate-200 bg-white p-2.5 text-center shadow-xs transition hover:border-emerald-300 active:scale-95 dark:border-slate-800 dark:bg-slate-900 dark:hover:border-emerald-700"
        >
          <span class="flex h-8 w-8 items-center justify-center rounded-xl bg-emerald-50 text-emerald-700 dark:bg-emerald-950/70 dark:text-emerald-300">
            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20 7l-8-4-8 4m16 0-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4" />
            </svg>
          </span>
          <span class="text-[11px] font-bold text-slate-800 dark:text-slate-100">Deliveries</span>
        </router-link>

        <router-link
          :to="{ name: 'account-section', params: { section: 'locations' } }"
          class="flex min-h-[76px] flex-col items-center justify-center gap-1.5 rounded-2xl border border-slate-200 bg-white p-2.5 text-center shadow-xs transition hover:border-sky-300 active:scale-95 dark:border-slate-800 dark:bg-slate-900 dark:hover:border-sky-700"
        >
          <span class="flex h-8 w-8 items-center justify-center rounded-xl bg-sky-50 text-sky-700 dark:bg-sky-950/70 dark:text-sky-300">
            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z" />
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z" />
            </svg>
          </span>
          <span class="text-[11px] font-bold text-slate-800 dark:text-slate-100">Saved places</span>
        </router-link>

        <router-link
          :to="{ name: 'help-center' }"
          class="flex min-h-[76px] flex-col items-center justify-center gap-1.5 rounded-2xl border border-slate-200 bg-white p-2.5 text-center shadow-xs transition hover:border-amber-300 active:scale-95 dark:border-slate-800 dark:bg-slate-900 dark:hover:border-amber-700"
        >
          <span class="flex h-8 w-8 items-center justify-center rounded-xl bg-amber-50 text-amber-700 dark:bg-amber-950/70 dark:text-amber-300">
            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18.364 5.636l-3.536 3.536m0 5.656l3.536 3.536M9.172 9.172L5.636 5.636m3.536 9.192l-3.536 3.536M21 12a9 9 0 11-18 0 9 9 0 0118 0zm-5 0a4 4 0 11-8 0 4 4 0 018 0z" />
            </svg>
          </span>
          <span class="text-[11px] font-bold text-slate-800 dark:text-slate-100">Help center</span>
        </router-link>
      </section>

      <!-- Actionable ID Verification Nudge -->
      <router-link
        v-if="needsKycAction"
        :to="{ name: 'account-section', params: { section: 'identity' } }"
        class="flex items-center justify-between gap-3 rounded-2xl border border-amber-200 bg-amber-50/90 px-4 py-3 text-amber-950 transition hover:bg-amber-100/80 dark:border-amber-900/70 dark:bg-amber-950/40 dark:text-amber-100"
      >
        <div class="flex min-w-0 items-center gap-3">
          <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-amber-100 text-amber-700 dark:bg-amber-900/70 dark:text-amber-300">
            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H5a2 2 0 00-2 2v9a2 2 0 002 2h14a2 2 0 002-2V8a2 2 0 00-2-2h-5m-4 0V5a2 2 0 114 0v1m-4 0a2 2 0 104 0" />
            </svg>
          </span>
          <div class="min-w-0">
            <div class="text-xs font-bold">Identity check: {{ authStore.user.kyc_status.replaceAll('_', ' ') }}</div>
            <div class="truncate text-[11px] opacity-80">Complete ID verification to speed up pickup requests.</div>
          </div>
        </div>
        <svg class="h-4 w-4 shrink-0 text-amber-700 dark:text-amber-300" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7" />
        </svg>
      </router-link>

      <!-- State Handlers -->
      <OfflineState v-if="isOffline" @retry="checkNetwork" />
      <ErrorState v-else-if="hasError" :message="errorMessage" @retry="loadDeliveries" />
      <LoadingState v-else-if="isLoading" message="Loading your deliveries..." variant="home" />

      <div v-else class="space-y-5">
        <!-- Active Deliveries Section -->
        <section v-if="deliveryRequests.length > 0" class="space-y-3">
          <div class="flex items-center justify-between gap-2">
            <div class="flex items-center gap-2">
              <h2 class="text-sm font-bold uppercase tracking-wider text-slate-600 dark:text-slate-300">Active deliveries</h2>
              <span class="rounded-full bg-emerald-100 px-2 py-0.5 text-[11px] font-bold text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300">
                {{ deliveryRequests.length }}
              </span>
            </div>
            <router-link :to="{ name: 'deliveries' }" class="inline-flex items-center gap-1 text-xs font-bold text-emerald-700 dark:text-emerald-400">
              View all
              <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7" />
              </svg>
            </router-link>
          </div>

          <div class="space-y-3">
            <router-link
              v-for="job in deliveryRequests"
              :key="job.id"
              :to="{ name: 'job-detail', params: { id: job.id } }"
              class="group block space-y-3 rounded-2xl border bg-white p-4 shadow-sm transition-colors focus:outline-none focus-visible:ring-2 focus-visible:ring-emerald-600 dark:bg-slate-900"
              :class="job.status === 'awaiting_payment'
                ? 'border-amber-200 hover:border-amber-400 dark:border-amber-900 dark:hover:border-amber-700'
                : 'border-slate-200 hover:border-emerald-300 dark:border-slate-800 dark:hover:border-emerald-800'"
            >
              <div class="flex items-start justify-between gap-2">
                <div class="min-w-0 flex-1">
                  <div class="text-[11px] font-mono font-semibold tracking-wide text-slate-500 dark:text-slate-400">#{{ job.reference }}</div>
                  <h3 class="mt-0.5 break-words text-base font-bold leading-snug text-slate-900 dark:text-slate-100">{{ job.goods_description }}</h3>
                </div>
                <span
                  :class="[
                    'inline-flex max-w-[46%] shrink-0 justify-center rounded-full px-2.5 py-1 text-center text-[10px] font-bold uppercase tracking-wide',
                    getStatusBadge(job.status).bg,
                    getStatusBadge(job.status).text
                  ]"
                >
                  {{ getStatusBadge(job.status).label }}
                </span>
              </div>

              <div
                v-if="job.status === 'awaiting_payment'"
                class="flex items-center gap-2 rounded-xl bg-amber-50 px-3 py-2 text-amber-950 dark:bg-amber-950/40 dark:text-amber-100"
              >
                <svg class="h-4 w-4 shrink-0 text-amber-700 dark:text-amber-300" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v3m0 4h.01M10.3 3.86 1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.7 3.86a2 2 0 00-3.4 0z" />
                </svg>
                <span class="text-xs font-semibold">Payment needed <span class="font-normal opacity-80">· Complete checkout to confirm</span></span>
              </div>

              <div class="grid grid-cols-[minmax(0,1fr)_auto_minmax(0,1fr)] items-center gap-2 rounded-xl bg-slate-50 px-3 py-2.5 dark:bg-slate-800/80">
                <div class="min-w-0">
                  <div class="text-[10px] font-semibold uppercase tracking-wide text-slate-500 dark:text-slate-400">Pickup</div>
                  <div class="truncate text-xs font-semibold text-slate-800 dark:text-slate-200">{{ job.depot?.name || 'Keffi Depot' }}</div>
                </div>
                <svg class="h-4 w-4 text-emerald-700 dark:text-emerald-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 12h14m-6-6 6 6-6 6" />
                </svg>
                <div class="min-w-0">
                  <div class="text-[10px] font-semibold uppercase tracking-wide text-slate-500 dark:text-slate-400">Drop-off</div>
                  <div class="truncate text-xs font-semibold text-slate-800 dark:text-slate-200">{{ job.dropoff_landmark || job.dropoff_address }}</div>
                </div>
              </div>

              <div class="flex items-center justify-between gap-2 border-t border-slate-100 pt-2.5 dark:border-slate-800">
                <div>
                  <span class="text-[10px] font-semibold uppercase tracking-wide text-slate-500 dark:text-slate-400">Total · </span>
                  <span class="font-mono text-sm font-bold text-slate-900 dark:text-slate-100">
                    {{ jobsStore.formatKoboToNaira(job.total_kobo) }}
                  </span>
                </div>
                <span class="inline-flex shrink-0 items-center gap-1 text-xs font-bold text-emerald-700 group-hover:text-emerald-900 dark:text-emerald-400">
                  {{ job.status === 'awaiting_payment' ? 'Pay now' : 'Track live' }}
                  <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7" />
                  </svg>
                </span>
              </div>
            </router-link>
          </div>
        </section>

        <!-- Compact status strip when user has history but nothing currently in progress -->
        <div
          v-else-if="pastJobs.length > 0"
          class="flex items-center justify-between gap-3 rounded-2xl border border-slate-200 bg-white px-4 py-3 text-xs text-slate-600 shadow-xs dark:border-slate-800 dark:bg-slate-900 dark:text-slate-300"
        >
          <div class="flex items-center gap-2.5">
            <span class="h-2 w-2 rounded-full bg-emerald-500" aria-hidden="true" />
            <span class="font-medium">No active deliveries right now</span>
          </div>
          <router-link :to="{ name: 'create-job' }" class="shrink-0 font-bold text-emerald-700 dark:text-emerald-400">
            New pickup →
          </router-link>
        </div>

        <!-- True First-Time Empty State (0 active AND 0 past deliveries) -->
        <section
          v-else
          class="rounded-2xl border border-dashed border-slate-300 bg-white p-6 text-center dark:border-slate-700 dark:bg-slate-900"
        >
          <div class="mx-auto flex h-12 w-12 items-center justify-center rounded-2xl bg-emerald-50 text-emerald-700 dark:bg-emerald-950/70 dark:text-emerald-300">
            <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M20 7l-8-4-8 4m16 0-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4" />
            </svg>
          </div>
          <h2 class="mt-3 text-base font-bold text-slate-900 dark:text-slate-100">Ready for your first delivery</h2>
          <div class="mx-auto mt-1 max-w-xs text-xs leading-relaxed text-slate-500 dark:text-slate-400">
            Pick a Keffi depot, enter your receiver details, and track every step to delivery.
          </div>
          <router-link
            :to="{ name: 'create-job' }"
            class="mt-4 inline-flex min-h-11 items-center justify-center rounded-xl bg-emerald-700 px-5 text-xs font-bold text-white shadow-sm hover:bg-emerald-800"
          >
            Request your first pickup
          </router-link>
        </section>

        <!-- Recent Deliveries History -->
        <section v-if="recentPastJobs.length > 0" class="space-y-3">
          <div class="flex items-center justify-between gap-2">
            <h2 class="text-sm font-bold uppercase tracking-wider text-slate-600 dark:text-slate-300">Recent deliveries</h2>
            <router-link :to="{ name: 'deliveries' }" class="inline-flex items-center gap-1 text-xs font-bold text-emerald-700 dark:text-emerald-400">
              See all
              <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7" />
              </svg>
            </router-link>
          </div>

          <div class="space-y-2.5">
            <button
              v-for="job in recentPastJobs"
              :key="job.id"
              type="button"
              class="flex w-full items-center justify-between gap-3 rounded-2xl border border-slate-200 bg-white p-3.5 text-left shadow-xs transition hover:border-emerald-300 active:scale-[0.99] dark:border-slate-800 dark:bg-slate-900 dark:hover:border-emerald-800"
              @click="goToJobDetail(job.id)"
            >
              <div class="flex min-w-0 flex-1 items-center gap-3">
                <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-200" aria-hidden="true">
                  <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M20 7l-8-4-8 4m16 0-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4" />
                  </svg>
                </span>
                <div class="min-w-0">
                  <div class="truncate text-sm font-bold text-slate-900 dark:text-slate-100">{{ job.goods_description }}</div>
                  <div class="mt-0.5 truncate text-xs text-slate-500 dark:text-slate-400">
                    {{ job.depot?.name || 'Depot' }} · {{ new Date(job.created_at).toLocaleDateString() }}
                  </div>
                </div>
              </div>

              <div class="flex shrink-0 flex-col items-end gap-1">
                <span class="font-mono text-xs font-bold text-slate-900 dark:text-slate-100">
                  {{ jobsStore.formatKoboToNaira(job.total_kobo) }}
                </span>
                <span
                  :class="[
                    'rounded-full px-2 py-0.5 text-[10px] font-bold uppercase tracking-wide',
                    getStatusBadge(job.status).bg,
                    getStatusBadge(job.status).text
                  ]"
                >
                  {{ getStatusBadge(job.status).label }}
                </span>
              </div>
            </button>
          </div>
        </section>

        <!-- Compact Pikit Protection Strip -->
        <aside class="rounded-2xl border border-emerald-200/80 bg-emerald-50/70 p-4 dark:border-emerald-900/60 dark:bg-emerald-950/35">
          <div class="flex items-center gap-2.5">
            <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-xl bg-emerald-700 text-white">
              <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z" />
              </svg>
            </span>
            <div class="min-w-0">
              <div class="text-xs font-bold text-slate-900 dark:text-slate-100">Protected at every step</div>
              <div class="text-[11px] text-slate-600 dark:text-slate-400">Photo proof · Live tracking · Private 4-digit PIN</div>
            </div>
          </div>
        </aside>
      </div>
    </main>
  </div>
</template>
