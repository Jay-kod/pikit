<script setup>
import { ref, computed, onMounted, onUnmounted } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { useJobsStore } from '../stores/jobs';
import LoadingState from '../components/common/LoadingState.vue';
import ErrorState from '../components/common/ErrorState.vue';

const route = useRoute();
const router = useRouter();
const jobsStore = useJobsStore();

const jobId = Number(route.params.id);
const isLoading = ref(true);
const errorMessage = ref(null);
const isCancelling = ref(false);
const showCancelModal = ref(false);
const cancelReason = ref('');
const isPaying = ref(false);

let pollingInterval = null;

async function loadJobData() {
  try {
    await jobsStore.fetchJob(jobId);
    errorMessage.value = null;
  } catch (err) {
    errorMessage.value = err.message || 'Could not load delivery details.';
  } finally {
    isLoading.value = false;
  }
}

onMounted(() => {
  loadJobData();
  // Poll every 12 seconds while viewing active delivery
  pollingInterval = setInterval(() => {
    if (job.value && !['delivered', 'completed', 'cancelled', 'refunded'].includes(job.value.status)) {
      jobsStore.fetchJob(jobId).catch(() => {});
    }
  }, 12000);
});

onUnmounted(() => {
  if (pollingInterval) clearInterval(pollingInterval);
});

const job = computed(() => jobsStore.currentJob);

const formattedTotal = computed(() => {
  if (!job.value) return '₦0.00';
  return jobsStore.formatKoboToNaira(job.value.total_kobo);
});

// Status badge styling per UI_GUIDELINES.md
const statusBadgeConfig = computed(() => {
  const status = job.value?.status;
  const config = {
    awaiting_payment: { bg: 'bg-amber-100', text: 'text-amber-800', label: 'Awaiting Payment' },
    paid: { bg: 'bg-blue-100', text: 'text-blue-800', label: 'Paid • Assigning Rider' },
    rider_assigned: { bg: 'bg-sky-100', text: 'text-sky-800', label: 'Rider Dispatched' },
    at_depot: { bg: 'bg-sky-100', text: 'text-sky-800', label: 'Rider at Depot' },
    picked_up: { bg: 'bg-orange-100', text: 'text-orange-800', label: 'Waybill Picked Up' },
    in_transit: { bg: 'bg-orange-100', text: 'text-orange-800', label: 'In Transit' },
    arrived: { bg: 'bg-purple-100', text: 'text-purple-800', label: 'Rider Arrived' },
    delivered: { bg: 'bg-emerald-100', text: 'text-emerald-800', label: 'Delivered' },
    completed: { bg: 'bg-emerald-100', text: 'text-emerald-800', label: 'Completed' },
    failed_pickup: { bg: 'bg-rose-100', text: 'text-rose-800', label: 'Pickup Issue' },
    failed_delivery: { bg: 'bg-rose-100', text: 'text-rose-800', label: 'Delivery Failed' },
    disputed: { bg: 'bg-purple-100', text: 'text-purple-800', label: 'Disputed' },
    cancelled: { bg: 'bg-slate-100', text: 'text-slate-700', label: 'Cancelled' },
    refunded: { bg: 'bg-rose-100', text: 'text-rose-800', label: 'Refunded' },
  };

  return config[status] || { bg: 'bg-slate-100', text: 'text-slate-800', label: status };
});

const canCancel = computed(() => {
  if (!job.value) return false;
  return ['awaiting_payment', 'paid', 'rider_assigned', 'at_depot'].includes(job.value.status);
});

async function handlePayNow() {
  if (!job.value) return;
  isPaying.value = true;
  try {
    const res = await jobsStore.initializePayment(job.value.id);
    if (res.authorization_url) {
      window.location.href = res.authorization_url;
    }
  } catch (err) {
    alert(err.message || 'Payment initialization failed. Please try again.');
  } finally {
    isPaying.value = false;
  }
}

async function confirmCancel() {
  isCancelling.value = true;
  try {
    await jobsStore.cancelJob(jobId, cancelReason.value);
    showCancelModal.value = false;
  } catch (err) {
    alert(err.message || 'Failed to cancel delivery.');
  } finally {
    isCancelling.value = false;
  }
}

const whatsappHelpLink = computed(() => {
  if (!job.value) return '#';
  const text = encodeURIComponent(`Hello Pikit Support, I need assistance with delivery #${job.value.reference}`);
  return `https://wa.me/2348000000000?text=${text}`;
});

const riderWhatsAppLink = computed(() => {
  if (!job.value?.rider?.phone) return '#';
  const cleanPhone = job.value.rider.phone.replace(/[^0-9]/g, '');
  const text = encodeURIComponent(`Hello, this is regarding delivery #${job.value.reference}`);
  return `https://wa.me/${cleanPhone}?text=${text}`;
});
</script>

<template>
  <div class="min-h-screen bg-slate-50 pb-28">
    <!-- Header -->
    <header class="sticky top-0 z-20 bg-white border-b border-slate-200 px-4 py-3.5 flex items-center justify-between">
      <div class="flex items-center space-x-3">
        <button
          @click="router.push({ name: 'home' })"
          class="p-2 -ml-2 text-slate-600 hover:text-slate-900 rounded-lg active:bg-slate-100 min-h-[48px] min-w-[48px] flex items-center justify-center"
          aria-label="Home"
        >
          <svg class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7" />
          </svg>
        </button>
        <div>
          <h1 class="text-base font-bold text-slate-900">Delivery Details</h1>
          <p v-if="job" class="text-xs font-mono text-slate-500">#{{ job.reference }}</p>
        </div>
      </div>

      <button
        @click="loadJobData"
        class="text-slate-600 p-2 rounded-lg active:bg-slate-100 min-h-[48px] min-w-[48px] flex items-center justify-center"
        aria-label="Refresh"
      >
        <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" />
        </svg>
      </button>
    </header>

    <!-- Loading State -->
    <div v-if="isLoading" class="p-8">
      <LoadingState message="Loading delivery progress..." />
    </div>

    <!-- Error State -->
    <div v-else-if="errorMessage" class="p-8">
      <ErrorState :message="errorMessage" @retry="loadJobData" />
    </div>

    <!-- Job Content -->
    <div v-else-if="job" class="p-4 space-y-5 max-w-lg mx-auto">
      <!-- Status Card -->
      <div class="bg-white p-5 rounded-2xl border border-slate-200 shadow-sm space-y-3">
        <div class="flex items-center justify-between">
          <span class="text-xs font-semibold text-slate-500 uppercase tracking-wider">Status</span>
          <span
            :class="[
              'px-3 py-1 rounded-full text-xs font-bold uppercase tracking-wider',
              statusBadgeConfig.bg,
              statusBadgeConfig.text
            ]"
          >
            {{ statusBadgeConfig.label }}
          </span>
        </div>

        <div class="flex items-baseline justify-between pt-1">
          <div>
            <h2 class="text-lg font-bold text-slate-900">{{ job.goods_description }}</h2>
            <p class="text-xs text-slate-500 mt-0.5">Waybill: {{ job.waybill_number || 'None provided' }}</p>
          </div>
          <span class="text-xl font-black text-slate-900 font-mono">{{ formattedTotal }}</span>
        </div>
      </div>

      <!-- Delivery PIN Banner (Visible only to customer/admin) -->
      <div
        v-if="job.delivery_pin"
        class="bg-gradient-to-r from-emerald-800 to-emerald-950 text-white p-5 rounded-2xl shadow-md space-y-2 border border-emerald-700"
      >
        <div class="flex items-center justify-between">
          <span class="text-xs uppercase tracking-wider font-semibold text-emerald-200">Delivery Security PIN</span>
          <span class="text-xs bg-emerald-700/60 text-emerald-100 px-2.5 py-0.5 rounded-full font-medium">Keep Private</span>
        </div>
        <div class="flex items-center justify-between">
          <div class="text-3xl font-black tracking-widest font-mono text-emerald-100">
            {{ job.delivery_pin }}
          </div>
          <div class="text-xs text-emerald-200 max-w-[180px] text-right">
            Give this 4-digit PIN to the rider only after you inspect your package.
          </div>
        </div>
      </div>

      <!-- Assigned Rider Card -->
      <div v-if="job.rider" class="bg-white p-4 rounded-2xl border border-slate-200 shadow-sm space-y-3">
        <div class="text-xs font-semibold text-slate-500 uppercase tracking-wider">Assigned Rider</div>
        <div class="flex items-center justify-between">
          <div class="flex items-center space-x-3">
            <div class="w-12 h-12 rounded-full bg-emerald-100 text-emerald-800 flex items-center justify-center font-bold text-lg">
              {{ job.rider.name?.charAt(0) || 'R' }}
            </div>
            <div>
              <div class="font-bold text-slate-900">{{ job.rider.name }}</div>
              <div class="text-xs text-slate-500">{{ job.rider.phone }}</div>
            </div>
          </div>

          <div class="flex items-center space-x-2">
            <!-- Phone Call -->
            <a
              :href="`tel:${job.rider.phone}`"
              class="w-11 h-11 bg-slate-100 hover:bg-slate-200 text-slate-700 rounded-xl flex items-center justify-center active:scale-95 transition-all"
              aria-label="Call Rider"
            >
              <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 5a2 2 0 012-2h3.28a1 1 0 01.948.684l1.498 4.493a1 1 0 01-.502 1.21l-2.257 1.13a11.042 11.042 0 005.516 5.516l1.13-2.257a1 1 0 011.21-.502l4.493 1.498a1 1 0 01.684.949V19a2 2 0 01-2 2h-1C9.716 21 3 14.284 3 6V5z" />
              </svg>
            </a>

            <!-- WhatsApp -->
            <a
              :href="riderWhatsAppLink"
              target="_blank"
              class="w-11 h-11 bg-emerald-50 hover:bg-emerald-100 text-emerald-700 rounded-xl flex items-center justify-center active:scale-95 transition-all"
              aria-label="WhatsApp Rider"
            >
              <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 24 24">
                <path d="M12.031 6.172c-3.181 0-5.767 2.586-5.768 5.766-.001 1.298.38 2.27 1.019 3.287l-.711 2.598 2.664-.698c.969.53 1.839.81 2.802.81 3.181 0 5.768-2.587 5.768-5.766.001-3.181-2.585-5.797-5.774-5.797zm8.386 5.766c-.003 4.629-3.766 8.391-8.39 8.391-1.42 0-2.766-.36-3.957-1.026l-4.42 1.157 1.182-4.306c-.732-1.258-1.12-2.712-1.12-4.216.003-4.63 3.766-8.392 8.39-8.392 4.628 0 8.392 3.763 8.395 8.392z"/>
              </svg>
            </a>
          </div>
        </div>
      </div>

      <!-- Proof Photos Preview -->
      <div v-if="job.photos && job.photos.length > 0" class="bg-white p-4 rounded-2xl border border-slate-200 shadow-sm space-y-3">
        <div class="text-xs font-semibold text-slate-500 uppercase tracking-wider">Proof Photos</div>
        <div class="grid grid-cols-2 gap-3">
          <div v-for="photo in job.photos" :key="photo.id" class="rounded-xl overflow-hidden border border-slate-200 bg-slate-100">
            <img :src="photo.url" alt="Delivery Photo" class="w-full h-32 object-cover" loading="lazy" />
            <div class="p-2 text-xs capitalize text-slate-600 bg-white font-medium text-center">
              {{ photo.type.replace('_', ' ') }}
            </div>
          </div>
        </div>
      </div>

      <!-- Delivery Route Information -->
      <div class="bg-white p-5 rounded-2xl border border-slate-200 shadow-sm space-y-4">
        <div class="text-xs font-semibold text-slate-500 uppercase tracking-wider">Locations</div>

        <!-- Pickup -->
        <div class="flex items-start space-x-3">
          <div class="w-6 h-6 rounded-full bg-emerald-100 text-emerald-800 flex items-center justify-center text-xs font-bold mt-0.5">
            A
          </div>
          <div class="flex-1">
            <div class="text-xs font-semibold text-slate-500">Pickup Depot</div>
            <div class="font-bold text-slate-900">{{ job.depot?.name }}</div>
            <div class="text-xs text-slate-500">{{ job.depot?.address }}</div>
          </div>
        </div>

        <div class="border-l-2 border-dashed border-slate-200 ml-3 h-4"></div>

        <!-- Drop-off -->
        <div class="flex items-start space-x-3">
          <div class="w-6 h-6 rounded-full bg-blue-100 text-blue-800 flex items-center justify-center text-xs font-bold mt-0.5">
            B
          </div>
          <div class="flex-1">
            <div class="text-xs font-semibold text-slate-500">Drop-Off Location</div>
            <div class="font-bold text-slate-900">{{ job.dropoff_address }}</div>
            <div v-if="job.dropoff_landmark" class="text-xs text-slate-500">Landmark: {{ job.dropoff_landmark }}</div>
            <div class="text-xs text-slate-600 mt-1">Receiver: {{ job.receiver_name }} ({{ job.receiver_phone }})</div>
          </div>
        </div>
      </div>

      <!-- Status Timeline -->
      <div class="bg-white p-5 rounded-2xl border border-slate-200 shadow-sm space-y-4">
        <div class="text-xs font-semibold text-slate-500 uppercase tracking-wider">Tracking Timeline</div>
        <div class="space-y-4">
          <div
            v-for="(history, index) in job.status_history"
            :key="history.id || index"
            class="flex items-start space-x-3"
          >
            <div class="w-3 h-3 rounded-full bg-emerald-600 ring-4 ring-emerald-50 mt-1 flex-shrink-0"></div>
            <div class="flex-1">
              <div class="font-semibold text-sm capitalize text-slate-900">
                {{ history.to_status.replace(/_/g, ' ') }}
              </div>
              <div v-if="history.note" class="text-xs text-slate-600 mt-0.5">{{ history.note }}</div>
              <div class="text-[11px] text-slate-400 mt-0.5 font-mono">
                {{ new Date(history.created_at).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' }) }}
              </div>
            </div>
          </div>
        </div>
      </div>

      <!-- Action Buttons -->
      <div class="pt-2 space-y-3">
        <!-- Pay Now (If awaiting payment) -->
        <button
          v-if="job.status === 'awaiting_payment'"
          @click="handlePayNow"
          :disabled="isPaying"
          class="w-full bg-emerald-700 hover:bg-emerald-800 active:bg-emerald-900 text-white font-bold py-4 px-6 rounded-xl shadow-md transition-all min-h-[48px] flex items-center justify-center space-x-2"
        >
          <span v-if="!isPaying">Pay Now with Paystack ({{ formattedTotal }})</span>
          <span v-else>Redirecting to checkout...</span>
        </button>

        <!-- Cancel Job Button -->
        <button
          v-if="canCancel"
          @click="showCancelModal = true"
          class="w-full bg-slate-100 hover:bg-slate-200 active:bg-slate-300 text-slate-700 font-semibold py-3 px-6 rounded-xl transition-all min-h-[48px]"
        >
          Cancel Delivery
        </button>
      </div>
    </div>

    <!-- Floating WhatsApp Help Button -->
    <a
      v-if="job"
      :href="whatsappHelpLink"
      target="_blank"
      class="fixed bottom-4 right-4 bg-emerald-700 hover:bg-emerald-800 text-white text-xs font-bold py-2.5 px-4 rounded-full shadow-lg flex items-center space-x-2 z-30 transition-transform active:scale-95"
    >
      <svg class="w-4 h-4 fill-current" viewBox="0 0 24 24">
        <path d="M12.031 6.172c-3.181 0-5.767 2.586-5.768 5.766-.001 1.298.38 2.27 1.019 3.287l-.711 2.598 2.664-.698c.969.53 1.839.81 2.802.81 3.181 0 5.768-2.587 5.768-5.766.001-3.181-2.585-5.797-5.774-5.797zm8.386 5.766c-.003 4.629-3.766 8.391-8.39 8.391-1.42 0-2.766-.36-3.957-1.026l-4.42 1.157 1.182-4.306c-.732-1.258-1.12-2.712-1.12-4.216.003-4.63 3.766-8.392 8.39-8.392 4.628 0 8.392 3.763 8.395 8.392z"/>
      </svg>
      <span>Get Help</span>
    </a>

    <!-- Cancel Confirmation Modal -->
    <div
      v-if="showCancelModal"
      class="fixed inset-0 z-50 bg-black/50 flex items-end sm:items-center justify-center p-4"
    >
      <div class="bg-white w-full max-w-sm rounded-2xl p-5 space-y-4">
        <h3 class="text-base font-bold text-slate-900">Cancel Delivery Request?</h3>
        <p class="text-xs text-slate-600">
          Are you sure you want to cancel this delivery request? If you already paid, support will review it for refund.
        </p>

        <div>
          <label class="block text-xs font-medium text-slate-700 mb-1">Reason for cancellation</label>
          <input
            v-model="cancelReason"
            type="text"
            placeholder="e.g. Changed mind / sender rescheduled"
            class="w-full px-3 py-2 rounded-lg border border-slate-300 text-sm focus:outline-none focus:ring-2 focus:ring-emerald-600"
          />
        </div>

        <div class="flex items-center space-x-3 pt-2">
          <button
            @click="showCancelModal = false"
            class="flex-1 py-2.5 rounded-xl border border-slate-300 text-slate-700 text-sm font-semibold"
          >
            Keep Order
          </button>
          <button
            @click="confirmCancel"
            :disabled="isCancelling"
            class="flex-1 py-2.5 rounded-xl bg-rose-600 hover:bg-rose-700 text-white text-sm font-semibold disabled:opacity-60"
          >
            <span v-if="!isCancelling">Yes, Cancel</span>
            <span v-else>Cancelling...</span>
          </button>
        </div>
      </div>
    </div>
  </div>
</template>
