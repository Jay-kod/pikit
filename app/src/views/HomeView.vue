<script setup>
import { ref, computed, onMounted, onUnmounted } from 'vue';
import { useRouter } from 'vue-router';
import { useJobsStore } from '../stores/jobs';
import { useAuthStore } from '../stores/auth';
import LoadingState from '../components/common/LoadingState.vue';
import EmptyState from '../components/common/EmptyState.vue';
import ErrorState from '../components/common/ErrorState.vue';
import OfflineState from '../components/common/OfflineState.vue';

const router = useRouter();
const jobsStore = useJobsStore();
const authStore = useAuthStore();

const isOffline = ref(!navigator.onLine);
const isLoading = ref(true);
const hasError = ref(false);
const errorMessage = ref('');

function updateOnlineStatus() {
  isOffline.value = !navigator.onLine;
}

function checkNetwork() {
  isOffline.value = !navigator.onLine;
  if (!isOffline.value) {
    loadDeliveries();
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

function goToCreateJob() {
  router.push({ name: 'create-job' });
}

function goToJobDetail(jobId) {
  router.push({ name: 'job-detail', params: { id: jobId } });
}

function handleLogout() {
  if (confirm('Are you sure you want to sign out?')) {
    authStore.logout();
    router.push({ name: 'login' });
  }
}

const activeJobs = computed(() => jobsStore.activeJobs);
const pastJobs = computed(() => jobsStore.pastJobs);

// Status badge styling per UI_GUIDELINES.md
function getStatusBadge(status) {
  const map = {
    awaiting_payment: { bg: 'bg-amber-100', text: 'text-amber-800', label: 'Awaiting Payment' },
    paid: { bg: 'bg-blue-100', text: 'text-blue-800', label: 'Paid • Matching Rider' },
    rider_assigned: { bg: 'bg-sky-100', text: 'text-sky-800', label: 'Rider Dispatched' },
    at_depot: { bg: 'bg-sky-100', text: 'text-sky-800', label: 'At Depot' },
    picked_up: { bg: 'bg-orange-100', text: 'text-orange-800', label: 'Picked Up' },
    in_transit: { bg: 'bg-orange-100', text: 'text-orange-800', label: 'In Transit' },
    arrived: { bg: 'bg-purple-100', text: 'text-purple-800', label: 'Rider Outside' },
    delivered: { bg: 'bg-emerald-100', text: 'text-emerald-800', label: 'Delivered' },
    completed: { bg: 'bg-emerald-100', text: 'text-emerald-800', label: 'Completed' },
    failed_pickup: { bg: 'bg-rose-100', text: 'text-rose-800', label: 'Failed Pickup' },
    failed_delivery: { bg: 'bg-rose-100', text: 'text-rose-800', label: 'Failed Delivery' },
    disputed: { bg: 'bg-purple-100', text: 'text-purple-800', label: 'Disputed' },
    cancelled: { bg: 'bg-slate-100', text: 'text-slate-700', label: 'Cancelled' },
    refunded: { bg: 'bg-rose-100', text: 'text-rose-800', label: 'Refunded' },
  };
  return map[status] || { bg: 'bg-slate-100', text: 'text-slate-800', label: status };
}

onMounted(() => {
  window.addEventListener('online', updateOnlineStatus);
  window.addEventListener('offline', updateOnlineStatus);
  loadDeliveries();
});

onUnmounted(() => {
  window.removeEventListener('online', updateOnlineStatus);
  window.removeEventListener('offline', updateOnlineStatus);
});
</script>

<template>
  <div class="min-h-screen bg-slate-50 flex flex-col justify-between max-w-lg mx-auto pb-24 shadow-sm">
    <!-- Header -->
    <header class="px-5 pt-4 pb-3 bg-white border-b border-slate-200 flex items-center justify-between sticky top-0 z-20">
      <div class="flex items-center space-x-2.5">
        <div class="w-9 h-9 rounded-xl bg-emerald-700 flex items-center justify-center text-white font-black text-xl shadow-sm">
          P
        </div>
        <div>
          <h1 class="text-base font-bold text-slate-900 leading-tight">Pikit</h1>
          <p class="text-[11px] text-slate-500 font-medium">Keffi Waybill Collection</p>
        </div>
      </div>

      <div class="flex items-center space-x-2">
        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold bg-emerald-50 text-emerald-800 border border-emerald-200">
          Keffi
        </span>
        <button
          @click="handleLogout"
          class="p-2 text-slate-400 hover:text-slate-600 rounded-lg active:bg-slate-100 min-h-[44px] min-w-[44px] flex items-center justify-center"
          title="Sign out"
          aria-label="Sign out"
        >
          <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1" />
          </svg>
        </button>
      </div>
    </header>

    <!-- Main Content Area -->
    <main class="flex-1 px-4 py-4 flex flex-col">
      <!-- Offline State -->
      <OfflineState
        v-if="isOffline"
        @retry="checkNetwork"
      />

      <!-- Error State -->
      <ErrorState
        v-else-if="hasError"
        :message="errorMessage"
        @retry="loadDeliveries"
      />

      <!-- Loading State -->
      <LoadingState
        v-else-if="isLoading"
        message="Loading your deliveries..."
      />

      <!-- Deliveries List / Empty State -->
      <div v-else class="space-y-6 flex-1 flex flex-col">
        <!-- Active Deliveries Section -->
        <section v-if="activeJobs.length > 0" class="space-y-3">
          <div class="flex items-center justify-between">
            <h2 class="text-sm font-bold uppercase tracking-wider text-slate-500">Active Deliveries</h2>
            <span class="text-xs font-semibold bg-emerald-100 text-emerald-800 px-2 py-0.5 rounded-full">
              {{ activeJobs.length }} active
            </span>
          </div>

          <div class="space-y-3">
            <div
              v-for="job in activeJobs"
              :key="job.id"
              @click="goToJobDetail(job.id)"
              class="bg-white rounded-2xl p-4 border border-slate-200 shadow-sm active:scale-[0.99] transition-all cursor-pointer space-y-3 hover:border-emerald-300"
            >
              <div class="flex items-center justify-between">
                <span class="text-xs font-mono font-bold text-slate-500">#{{ job.reference }}</span>
                <span
                  :class="[
                    'px-2.5 py-0.5 rounded-full text-xs font-bold uppercase tracking-wider',
                    getStatusBadge(job.status).bg,
                    getStatusBadge(job.status).text
                  ]"
                >
                  {{ getStatusBadge(job.status).label }}
                </span>
              </div>

              <div>
                <h3 class="text-base font-bold text-slate-900">{{ job.goods_description }}</h3>
                <p class="text-xs text-slate-500 mt-0.5">Depot: {{ job.depot?.name || 'Keffi Depot' }}</p>
              </div>

              <div class="pt-2 border-t border-slate-100 flex items-center justify-between text-xs">
                <span class="text-slate-500 truncate max-w-[200px]">To: {{ job.dropoff_address }}</span>
                <span class="font-bold text-slate-900 font-mono text-sm">
                  {{ jobsStore.formatKoboToNaira(job.total_kobo) }}
                </span>
              </div>
            </div>
          </div>
        </section>

        <!-- Empty State if no active jobs -->
        <EmptyState
          v-else
          title="No active deliveries"
          description="Have goods arriving at a Keffi motor park or depot? Request a rider to collect them for you."
        />

        <!-- Past Deliveries History -->
        <section v-if="pastJobs.length > 0" class="space-y-3 pt-2">
          <h2 class="text-sm font-bold uppercase tracking-wider text-slate-500">Recent Deliveries</h2>
          <div class="space-y-2">
            <div
              v-for="job in pastJobs"
              :key="job.id"
              @click="goToJobDetail(job.id)"
              class="bg-white rounded-xl p-3.5 border border-slate-200 shadow-xs flex items-center justify-between cursor-pointer hover:bg-slate-50 transition-colors"
            >
              <div>
                <div class="font-bold text-sm text-slate-900">{{ job.goods_description }}</div>
                <div class="text-xs text-slate-400 mt-0.5">
                  {{ job.depot?.name }} • {{ new Date(job.created_at).toLocaleDateString() }}
                </div>
              </div>
              <div class="flex items-center space-x-2">
                <span
                  :class="[
                    'px-2 py-0.5 rounded-md text-[11px] font-semibold uppercase',
                    getStatusBadge(job.status).bg,
                    getStatusBadge(job.status).text
                  ]"
                >
                  {{ getStatusBadge(job.status).label }}
                </span>
              </div>
            </div>
          </div>
        </section>

        <!-- Value Prop Card -->
        <div class="bg-gradient-to-br from-emerald-800 to-emerald-950 rounded-2xl p-5 text-white shadow-md space-y-1.5 mt-auto">
          <div class="flex items-center space-x-2">
            <svg class="w-5 h-5 text-emerald-300" fill="none" viewBox="0 0 24 24" stroke="currentColor">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z" />
            </svg>
            <h3 class="text-sm font-bold">Verified Depot Pickup in Keffi</h3>
          </div>
          <p class="text-xs text-emerald-200 leading-relaxed">
            Every pickup is photographed at the park, tracked in real-time, and released only upon your 4-digit PIN verification.
          </p>
        </div>
      </div>
    </main>

    <!-- Fixed Bottom Primary Action Button -->
    <div class="fixed bottom-0 left-0 right-0 p-4 bg-white/95 backdrop-blur-sm border-t border-slate-200 z-30">
      <div class="max-w-lg mx-auto">
        <button
          @click="goToCreateJob"
          :disabled="isOffline"
          class="w-full py-3.5 px-4 rounded-xl text-white font-bold text-sm bg-emerald-700 hover:bg-emerald-800 active:bg-emerald-900 disabled:opacity-50 disabled:cursor-not-allowed shadow-md transition duration-150 flex items-center justify-center space-x-2 min-h-[48px]"
        >
          <span>Request Waybill Pickup</span>
          <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M14 5l7 7m0 0l-7 7m7-7H3" />
          </svg>
        </button>
      </div>
    </div>
  </div>
</template>
