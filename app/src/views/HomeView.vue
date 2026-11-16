<template>
  <div class="min-h-screen bg-gray-50 flex flex-col justify-between max-w-md mx-auto shadow-sm pb-6">
    <!-- Header -->
    <header class="px-5 pt-4 pb-3 bg-white border-b border-gray-100 flex items-center justify-between sticky top-0 z-10">
      <div class="flex items-center space-x-2">
        <div class="w-8 h-8 rounded-lg bg-primary-500 flex items-center justify-center text-white font-bold text-lg shadow-sm">
          P
        </div>
        <div>
          <h1 class="text-lg font-bold text-gray-900 leading-tight">Pikit</h1>
          <p class="text-[11px] text-gray-500 font-medium">Depot & Waybill Pickup</p>
        </div>
      </div>
      <div class="flex items-center space-x-1.5">
        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-semibold bg-emerald-50 text-emerald-700 border border-emerald-200">
          Keffi
        </span>
      </div>
    </header>

    <!-- Main Content Area -->
    <main class="flex-1 px-5 py-4 flex flex-col">
      <!-- Offline State -->
      <OfflineState
        v-if="isOffline"
        @retry="checkNetwork"
      />

      <!-- Error State -->
      <ErrorState
        v-else-if="hasError"
        :message="errorMessage"
        @retry="fetchActiveJob"
      />

      <!-- Loading State -->
      <LoadingState
        v-else-if="isLoading"
        message="Loading your deliveries..."
      />

      <!-- Active Content / Empty State -->
      <div v-else class="flex-1 flex flex-col justify-between">
        <!-- Active Job Section (or Empty State) -->
        <div v-if="activeJob" class="bg-white rounded-2xl p-5 border border-gray-100 shadow-sm mb-4">
          <div class="flex items-center justify-between mb-3">
            <span class="text-xs font-semibold text-gray-500">Active Request</span>
            <span class="text-xs font-bold text-primary-600 bg-primary-50 px-2.5 py-1 rounded-full uppercase tracking-wider">
              {{ activeJob.status }}
            </span>
          </div>
          <p class="text-base font-bold text-gray-900">{{ activeJob.depot_name }}</p>
          <p class="text-xs text-gray-500 mb-2">Waybill: {{ activeJob.waybill_number || 'N/A' }}</p>
          <div class="text-xs text-gray-700 bg-gray-50 p-2.5 rounded-lg border border-gray-100">
            <span class="font-semibold text-gray-900">Drop-off:</span> {{ activeJob.dropoff_address }}
          </div>
        </div>

        <EmptyState
          v-else
          title="No active deliveries"
          description="Have goods arriving at a motor park or depot? Request a rider to pick them up for you."
        />

        <!-- Value Prop Card -->
        <div class="mt-4 bg-gradient-to-br from-primary-500 to-primary-600 rounded-2xl p-5 text-white shadow-md">
          <h2 class="text-base font-bold mb-1">Fast & Verified Pickup</h2>
          <p class="text-xs text-primary-100 leading-relaxed">
            One clear price, photo proof at the depot, and secure PIN delivery verification.
          </p>
        </div>
      </div>
    </main>

    <!-- Fixed Bottom Primary Action -->
    <div class="px-5 pt-2 sticky bottom-0 bg-gray-50/90 backdrop-blur-sm">
      <button
        @click="handlePrimaryAction"
        :disabled="isOffline || isLoading"
        class="w-full py-3.5 px-4 rounded-xl text-white font-bold text-sm bg-primary-500 hover:bg-primary-600 active:bg-primary-700 disabled:opacity-50 disabled:cursor-not-allowed shadow-md shadow-primary-500/25 transition duration-150 flex items-center justify-center space-x-2"
      >
        <span>Request Waybill Pickup</span>
        <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M14 5l7 7m0 0l-7 7m7-7H3" />
        </svg>
      </button>
    </div>
  </div>
</template>

<script setup>
import { ref, onMounted, onUnmounted } from 'vue';
import LoadingState from '../components/common/LoadingState.vue';
import EmptyState from '../components/common/EmptyState.vue';
import ErrorState from '../components/common/ErrorState.vue';
import OfflineState from '../components/common/OfflineState.vue';

const isOffline = ref(!navigator.onLine);
const isLoading = ref(false);
const hasError = ref(false);
const errorMessage = ref('');
const activeJob = ref(null);

function updateOnlineStatus() {
  isOffline.value = !navigator.onLine;
}

function checkNetwork() {
  isOffline.value = !navigator.onLine;
  if (!isOffline.value) {
    fetchActiveJob();
  }
}

async function fetchActiveJob() {
  isLoading.value = true;
  hasError.value = false;
  try {
    // In later steps, this calls GET /api/v1/jobs
    activeJob.value = null; // Currently empty
  } catch (err) {
    hasError.value = true;
    errorMessage.value = err.message || 'Failed to load delivery status.';
  } finally {
    isLoading.value = false;
  }
}

function handlePrimaryAction() {
  // Primary action: opens job request flow
  alert('Request Pickup flow will start here (Google sign-in + depot selection).');
}

onMounted(() => {
  window.addEventListener('online', updateOnlineStatus);
  window.addEventListener('offline', updateOnlineStatus);
  fetchActiveJob();
});

onUnmounted(() => {
  window.removeEventListener('online', updateOnlineStatus);
  window.removeEventListener('offline', updateOnlineStatus);
});
</script>
