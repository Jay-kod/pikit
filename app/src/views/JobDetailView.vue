<script setup>
import { ref, computed, onMounted, onUnmounted } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { Capacitor } from '@capacitor/core';
import { useJobsStore } from '../stores/jobs';
import { useActionNoticesStore } from '../stores/actionNotices';
import LoadingState from '../components/common/LoadingState.vue';
import ErrorState from '../components/common/ErrorState.vue';

const route = useRoute();
const router = useRouter();
const jobsStore = useJobsStore();
const actionNotices = useActionNoticesStore();

const jobId = Number(route.params.id);
const isLoading = ref(true);
const errorMessage = ref(null);
const isCancelling = ref(false);
const showCancelModal = ref(false);
const selectedCancelReason = ref('');
const customCancelReason = ref('');
const isPaying = ref(false);
const isCheckingPayment = ref(false);
const awaitingCheckoutReturn = ref(false);
const isDecidingLoad = ref(false);

const cancellationReasons = [
  'Changed my mind',
  'Sender rescheduled',
  'Incorrect address/details',
  'Recipient unavailable',
  'Other',
];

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

function handleCheckoutReturn() {
  if (document.hidden) return;
  if (awaitingCheckoutReturn.value || job.value?.status === 'awaiting_payment') {
    refreshPaymentStatus(true);
  }
}

async function refreshPaymentStatus(silent = false) {
  if (isCheckingPayment.value) return;
  isCheckingPayment.value = true;
  try {
    const updated = await jobsStore.fetchJob(jobId);
    if (updated?.status && updated.status !== 'awaiting_payment') {
      awaitingCheckoutReturn.value = false;
      actionNotices.show({
        status: 'success',
        title: 'Payment confirmed',
        message: 'Your delivery request is now paid.',
      });
    } else if (!silent) {
      actionNotices.show({
        status: 'info',
        title: 'Still awaiting payment',
        message: 'No confirmed payment yet. If you just paid, give it a moment and check again.',
      });
    }
  } catch (err) {
    if (!silent) {
      actionNotices.show({
        status: 'failure',
        title: 'Could not check status',
        message: err.message || 'Please try again.',
      });
    }
  } finally {
    isCheckingPayment.value = false;
  }
}

function handleBackIntercept(event) {
  if (showCancelModal.value) {
    closeCancelModal();
    event.preventDefault();
  }
}

onMounted(() => {
  loadJobData();
  window.addEventListener('focus', handleCheckoutReturn);
  window.addEventListener('pikit:back-intercept', handleBackIntercept);
  document.addEventListener('visibilitychange', handleCheckoutReturn);
  // Poll every 20 seconds while viewing active delivery
  pollingInterval = setInterval(() => {
    if (!document.hidden && navigator.onLine && job.value && !['delivered', 'completed', 'cancelled', 'refunded'].includes(job.value.status)) {
      jobsStore.fetchJob(jobId, { backgroundPoll: true }).catch(() => {});
    }
  }, 20000);
});

onUnmounted(() => {
  if (pollingInterval) clearInterval(pollingInterval);
  window.removeEventListener('focus', handleCheckoutReturn);
  window.removeEventListener('pikit:back-intercept', handleBackIntercept);
  document.removeEventListener('visibilitychange', handleCheckoutReturn);
});

const job = computed(() => jobsStore.currentJob);

const formattedTotal = computed(() => {
  if (!job.value) return '₦0.00';
  return jobsStore.formatKoboToNaira(job.value.total_kobo);
});

// Status badge styling with full light & dark mode parity
const statusBadgeConfig = computed(() => {
  const status = job.value?.status;
  const config = {
    awaiting_payment: {
      bg: 'bg-amber-100 dark:bg-amber-950/70',
      text: 'text-amber-800 dark:text-amber-300',
      dot: 'bg-amber-500',
      label: 'Awaiting Payment',
    },
    paid: {
      bg: 'bg-blue-100 dark:bg-blue-950/70',
      text: 'text-blue-800 dark:text-blue-300',
      dot: 'bg-blue-500',
      label: 'Paid • Assigning Rider',
    },
    rider_assigned: {
      bg: 'bg-sky-100 dark:bg-sky-950/70',
      text: 'text-sky-800 dark:text-sky-300',
      dot: 'bg-sky-500',
      label: 'Rider Dispatched',
    },
    at_depot: {
      bg: 'bg-sky-100 dark:bg-sky-950/70',
      text: 'text-sky-800 dark:text-sky-300',
      dot: 'bg-sky-500',
      label: 'Rider at Depot',
    },
    picked_up: {
      bg: 'bg-orange-100 dark:bg-orange-950/70',
      text: 'text-orange-800 dark:text-orange-300',
      dot: 'bg-orange-500',
      label: 'Waybill Picked Up',
    },
    in_transit: {
      bg: 'bg-orange-100 dark:bg-orange-950/70',
      text: 'text-orange-800 dark:text-orange-300',
      dot: 'bg-orange-500',
      label: 'In Transit',
    },
    arrived: {
      bg: 'bg-purple-100 dark:bg-purple-950/70',
      text: 'text-purple-800 dark:text-purple-300',
      dot: 'bg-purple-500',
      label: 'Rider Arrived',
    },
    delivered: {
      bg: 'bg-emerald-100 dark:bg-emerald-950/80',
      text: 'text-emerald-800 dark:text-emerald-300',
      dot: 'bg-emerald-600 dark:bg-emerald-400',
      label: 'Delivered',
    },
    completed: {
      bg: 'bg-emerald-100 dark:bg-emerald-950/80',
      text: 'text-emerald-800 dark:text-emerald-300',
      dot: 'bg-emerald-600 dark:bg-emerald-400',
      label: 'Completed',
    },
    failed_pickup: {
      bg: 'bg-rose-100 dark:bg-rose-950/70',
      text: 'text-rose-800 dark:text-rose-300',
      dot: 'bg-rose-500',
      label: 'Pickup Issue',
    },
    failed_delivery: {
      bg: 'bg-rose-100 dark:bg-rose-950/70',
      text: 'text-rose-800 dark:text-rose-300',
      dot: 'bg-rose-500',
      label: 'Delivery Failed',
    },
    disputed: {
      bg: 'bg-purple-100 dark:bg-purple-950/70',
      text: 'text-purple-800 dark:text-purple-300',
      dot: 'bg-purple-500',
      label: 'Disputed',
    },
    cancelled: {
      bg: 'bg-slate-100 dark:bg-slate-800',
      text: 'text-slate-700 dark:text-slate-300',
      dot: 'bg-slate-400',
      label: 'Cancelled',
    },
    refunded: {
      bg: 'bg-rose-100 dark:bg-rose-950/70',
      text: 'text-rose-800 dark:text-rose-300',
      dot: 'bg-rose-500',
      label: 'Refunded',
    },
  };

  return config[status] || {
    bg: 'bg-slate-100 dark:bg-slate-800',
    text: 'text-slate-800 dark:text-slate-200',
    dot: 'bg-slate-400',
    label: status,
  };
});

const isTerminalStatus = computed(() => (
  ['delivered', 'completed', 'cancelled', 'refunded'].includes(job.value?.status)
));

const isDeliveredStatus = computed(() => (
  ['delivered', 'completed'].includes(job.value?.status)
));

const showActiveDeliveryPin = computed(() => (
  Boolean(job.value?.delivery_pin && !isTerminalStatus.value)
));

const milestoneSteps = ['Booked', 'Dispatched', 'In Transit', 'Delivered'];

const activeMilestoneIndex = computed(() => {
  const status = job.value?.status;
  if (!status || ['cancelled', 'refunded', 'failed_pickup', 'failed_delivery', 'disputed'].includes(status)) {
    return -1;
  }
  if (['awaiting_payment', 'paid'].includes(status)) return 0;
  if (['rider_assigned', 'at_depot'].includes(status)) return 1;
  if (['picked_up', 'in_transit', 'arrived'].includes(status)) return 2;
  if (['delivered', 'completed'].includes(status)) return 3;
  return -1;
});

function formatHistoryTimestamp(value) {
  if (!value) return '';
  const date = new Date(value);
  if (Number.isNaN(date.getTime())) return '';
  return date.toLocaleString([], {
    month: 'short',
    day: 'numeric',
    hour: '2-digit',
    minute: '2-digit',
  });
}

const canCancel = computed(() => {
  if (!job.value) return false;
  return ['awaiting_payment', 'paid', 'rider_assigned', 'at_depot'].includes(job.value.status);
});

const pendingLoadApproval = computed(() => (
  job.value?.status === 'at_depot'
  && job.value?.load_verification?.approval_status === 'pending'
));

const formattedLoadDelta = computed(() => {
  const delta = Number(job.value?.load_verification?.adjustment_kobo || 0);
  const sign = delta > 0 ? '+' : (delta < 0 ? '-' : '');
  return `${sign}${jobsStore.formatKoboToNaira(Math.abs(delta))}`;
});

const formattedProposedTotal = computed(() => (
  jobsStore.formatKoboToNaira(job.value?.load_verification?.proposed_total_kobo ?? job.value?.total_kobo ?? 0)
));

async function handleLoadApproval(decision) {
  if (!job.value || isDecidingLoad.value) return;

  if (decision === 'reject') {
    const confirmed = await actionNotices.confirm({
      title: 'Decline & cancel delivery?',
      message: 'Declining the updated load fee will cancel this delivery request.',
      primaryLabel: 'Decline & Cancel',
      secondaryLabel: 'Keep reviewing',
    });
    if (!confirmed) return;
  }

  isDecidingLoad.value = true;
  try {
    const res = await jobsStore.decideLoadApproval(jobId, decision);
    actionNotices.show({
      status: 'success',
      title: decision === 'approve' ? 'Updated fee approved' : 'Delivery cancelled',
      message: res.message || 'Your decision has been saved.',
    });
  } catch (err) {
    actionNotices.show({
      status: 'failure',
      title: 'Could not save decision',
      message: err.serverMessage || err.message || 'Please try again.',
    });
  } finally {
    isDecidingLoad.value = false;
  }
}

function openCancelModal() {
  selectedCancelReason.value = '';
  customCancelReason.value = '';
  showCancelModal.value = true;
}

function closeCancelModal() {
  showCancelModal.value = false;
  selectedCancelReason.value = '';
  customCancelReason.value = '';
}

function selectCancelReason(reason) {
  selectedCancelReason.value = reason;
  if (reason !== 'Other') customCancelReason.value = '';
}

async function handlePayNow() {
  if (!job.value || isPaying.value) return;
  isPaying.value = true;
  const noticeId = actionNotices.show({
    status: 'running',
    title: 'Preparing payment',
    message: 'Connecting to checkout.',
    dismissible: false,
  });

  try {
    const res = await jobsStore.initializePayment(job.value.id);
    if (!res.authorization_url) {
      throw new Error('Checkout is not available right now. Please try again.');
    }
    if (Capacitor.isNativePlatform()) {
      awaitingCheckoutReturn.value = true;
      const opened = window.open(res.authorization_url, '_blank', 'noopener');
      if (!opened) {
        window.location.href = res.authorization_url;
      } else {
        actionNotices.update(noticeId, {
          status: 'success',
          title: 'Checkout opened',
          message: 'Complete payment in your browser, then return here to check status.',
        });
      }
    } else {
      actionNotices.update(noticeId, {
        status: 'success',
        title: 'Checkout ready',
        message: 'Opening secure payment.',
      });
      window.location.href = res.authorization_url;
    }
  } catch (err) {
    actionNotices.update(noticeId, {
      status: 'failure',
      title: 'Payment could not start',
      message: err.message || 'Please try again.',
      primaryLabel: 'Try again',
      secondaryLabel: 'Dismiss',
      dismissible: true,
      onPrimary: () => {
        actionNotices.dismiss(noticeId);
        handlePayNow();
      },
    });
  } finally {
    isPaying.value = false;
  }
}

async function confirmCancel() {
  if (isCancelling.value) return;
  isCancelling.value = true;
  const noticeId = actionNotices.show({
    status: 'running',
    title: 'Cancelling delivery',
    message: 'Please wait.',
    dismissible: false,
  });

  try {
    const reason = selectedCancelReason.value === 'Other'
      ? customCancelReason.value.trim()
      : selectedCancelReason.value;
    await jobsStore.cancelJob(jobId, reason || null);
    closeCancelModal();
    actionNotices.update(noticeId, {
      status: 'success',
      title: 'Delivery cancelled',
      message: 'Your request has been cancelled.',
    });
  } catch (err) {
    actionNotices.update(noticeId, {
      status: 'failure',
      title: 'Could not cancel delivery',
      message: err.message || 'Please try again.',
      primaryLabel: 'Try again',
      secondaryLabel: 'Dismiss',
      dismissible: true,
      onPrimary: () => {
        actionNotices.dismiss(noticeId);
        confirmCancel();
      },
    });
  } finally {
    isCancelling.value = false;
  }
}

function normalizeWhatsApp(phone, text = '') {
  const clean = String(phone || '').replace(/[^0-9]/g, '');
  const formatted = clean.startsWith('0') && clean.length === 11 ? `234${clean.slice(1)}` : clean;
  if (!formatted) return '#';
  return text ? `https://wa.me/${formatted}?text=${encodeURIComponent(text)}` : `https://wa.me/${formatted}`;
}

const depotDirectionsUrl = computed(() => {
  const lat = job.value?.depot?.lat;
  const lng = job.value?.depot?.lng;
  if (lat != null && lng != null) {
    return `https://www.google.com/maps/dir/?api=1&destination=${encodeURIComponent(`${lat},${lng}`)}`;
  }
  const address = job.value?.depot?.address_text || job.value?.depot?.address || job.value?.depot?.name;
  if (address) {
    return `https://www.google.com/maps/dir/?api=1&destination=${encodeURIComponent(address)}`;
  }
  return null;
});

const dropoffDirectionsUrl = computed(() => {
  const lat = job.value?.dropoff_lat;
  const lng = job.value?.dropoff_lng;
  if (lat != null && lng != null) {
    return `https://www.google.com/maps/dir/?api=1&destination=${encodeURIComponent(`${lat},${lng}`)}`;
  }
  const address = job.value?.dropoff_address || job.value?.dropoff_landmark;
  if (address) {
    return `https://www.google.com/maps/dir/?api=1&destination=${encodeURIComponent(address)}`;
  }
  return null;
});

const whatsappHelpLink = computed(() => {
  if (!job.value) return '#';
  const text = encodeURIComponent(`Hello Pikit Support, I need assistance with delivery #${job.value.reference}`);
  return `https://wa.me/2348000000000?text=${text}`;
});

const riderWhatsAppLink = computed(() => {
  if (!job.value?.rider?.phone) return '#';
  return normalizeWhatsApp(job.value.rider.phone, `Hello, this is regarding delivery #${job.value.reference}`);
});
</script>

<template>
  <div class="screen-safe bg-slate-50 pb-[calc(2rem+var(--sab))] dark:bg-slate-950 md:pb-[calc(4rem+var(--sab))]">
    <!-- Header -->
    <header class="sticky top-0 z-20 flex items-center justify-between gap-3 border-b border-slate-200/90 bg-white/90 px-4 py-3 backdrop-blur-md dark:border-slate-800 dark:bg-slate-900/90">
      <div class="flex min-w-0 flex-1 items-center gap-2.5">
        <button
          @click="router.push({ name: 'home' })"
          class="-ml-2 flex min-h-11 min-w-11 items-center justify-center rounded-xl p-2 text-slate-600 transition hover:bg-slate-100 hover:text-slate-900 active:scale-95 dark:text-slate-300 dark:hover:bg-slate-800 dark:hover:text-white"
          aria-label="Home"
        >
          <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7" />
          </svg>
        </button>
        <div class="min-w-0 flex-1">
          <h1 class="truncate text-base font-bold text-slate-900 dark:text-slate-100">Delivery Details</h1>
          <div v-if="job" class="truncate text-[11px] font-mono text-slate-500 dark:text-slate-400">#{{ job.reference }}</div>
        </div>
      </div>

      <button
        @click="loadJobData"
        class="flex min-h-11 min-w-11 shrink-0 items-center justify-center rounded-xl border border-slate-200 bg-slate-50 p-2 text-slate-600 transition hover:bg-slate-100 active:scale-95 dark:border-slate-800 dark:bg-slate-800/80 dark:text-slate-300 dark:hover:bg-slate-800"
        aria-label="Refresh"
      >
        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" />
        </svg>
      </button>
    </header>

    <!-- Loading State -->
    <div v-if="isLoading" class="p-8">
      <LoadingState message="Loading delivery progress..." variant="detail" />
    </div>

    <!-- Error State -->
    <div v-else-if="errorMessage" class="p-8">
      <ErrorState :message="errorMessage" @retry="loadJobData" />
    </div>

    <!-- Job Content -->
    <div v-else-if="job" class="mx-auto max-w-lg space-y-4 p-4">
      <!-- 1. Delivery Summary Hero -->
      <section class="rounded-3xl border border-slate-200/90 bg-white p-5 shadow-sm dark:border-slate-800 dark:bg-slate-900">
        <div class="flex flex-wrap items-center justify-between gap-2">
          <span
            :class="[
              'inline-flex items-center gap-1.5 rounded-full px-3 py-1 text-[11px] font-bold uppercase tracking-wider',
              statusBadgeConfig.bg,
              statusBadgeConfig.text
            ]"
          >
            <span class="h-1.5 w-1.5 rounded-full" :class="statusBadgeConfig.dot" aria-hidden="true"></span>
            <span>{{ statusBadgeConfig.label }}</span>
          </span>

          <span
            v-if="isDeliveredStatus && job.delivery_pin"
            class="inline-flex items-center gap-1 rounded-full bg-emerald-50 px-2.5 py-1 text-[11px] font-semibold text-emerald-700 ring-1 ring-emerald-200/80 dark:bg-emerald-950/60 dark:text-emerald-300 dark:ring-emerald-800/70"
          >
            <svg class="h-3.5 w-3.5" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
              <path fill-rule="evenodd" d="M16.704 4.153a.75.75 0 0 1 .143 1.052l-8 10.5a.75.75 0 0 1-1.127.075l-4.5-4.5a.75.75 0 0 1 1.06-1.06l3.894 3.893 7.48-9.817a.75.75 0 0 1 1.05-.143Z" clip-rule="evenodd" />
            </svg>
            <span>PIN verified</span>
          </span>
          <span
            v-else
            class="rounded-full bg-slate-100 px-2.5 py-1 font-mono text-[11px] font-semibold text-slate-600 dark:bg-slate-800 dark:text-slate-300"
          >#{{ job.reference }}</span>
        </div>

        <div class="mt-4 flex items-start justify-between gap-3">
          <div class="min-w-0 flex-1">
            <h2 class="text-lg font-extrabold leading-snug text-slate-950 dark:text-white">{{ job.goods_description }}</h2>
            <div class="mt-2 flex flex-wrap items-center gap-2">
              <span class="inline-flex items-center gap-1.5 rounded-lg bg-slate-100 px-2.5 py-1 text-[11px] font-medium text-slate-700 dark:bg-slate-800 dark:text-slate-300">
                <span class="text-slate-400 dark:text-slate-500">Waybill</span>
                <span class="font-mono font-semibold text-slate-900 dark:text-slate-100">{{ job.waybill_number || 'None' }}</span>
              </span>
            </div>
          </div>
          <div class="shrink-0 text-right">
            <div class="text-[10px] font-semibold uppercase tracking-wider text-slate-400 dark:text-slate-500">Total</div>
            <div class="font-mono text-2xl font-black tracking-tight text-emerald-800 dark:text-emerald-300">{{ formattedTotal }}</div>
          </div>
        </div>

        <div
          v-if="job.collector_note"
          class="mt-3 flex items-start gap-2 rounded-2xl bg-slate-50 px-3.5 py-2.5 text-xs text-slate-600 dark:bg-slate-800/70 dark:text-slate-300"
        >
          <span class="shrink-0 font-semibold text-slate-800 dark:text-slate-100">Note:</span>
          <span class="min-w-0 break-words">{{ job.collector_note }}</span>
        </div>

        <!-- 4-step milestone tracker -->
        <div v-if="activeMilestoneIndex >= 0" class="mt-5 border-t border-slate-100 pt-4 dark:border-slate-800">
          <div class="grid grid-cols-4 gap-1.5">
            <div
              v-for="(stepLabel, idx) in milestoneSteps"
              :key="stepLabel"
              class="flex flex-col items-center text-center"
            >
              <div class="relative flex w-full items-center justify-center">
                <span
                  v-if="idx > 0"
                  class="absolute left-0 right-1/2 top-1/2 h-0.5 -translate-y-1/2 rounded-full"
                  :class="idx <= activeMilestoneIndex ? 'bg-emerald-600 dark:bg-emerald-500' : 'bg-slate-200 dark:bg-slate-800'"
                  aria-hidden="true"
                ></span>
                <span
                  v-if="idx < milestoneSteps.length - 1"
                  class="absolute left-1/2 right-0 top-1/2 h-0.5 -translate-y-1/2 rounded-full"
                  :class="idx < activeMilestoneIndex ? 'bg-emerald-600 dark:bg-emerald-500' : 'bg-slate-200 dark:bg-slate-800'"
                  aria-hidden="true"
                ></span>
                <span
                  class="relative z-10 flex h-5 w-5 items-center justify-center rounded-full text-[10px] font-bold transition-colors"
                  :class="idx <= activeMilestoneIndex
                    ? 'bg-emerald-600 text-white shadow-sm ring-2 ring-emerald-100 dark:bg-emerald-500 dark:text-emerald-950 dark:ring-emerald-950'
                    : 'bg-slate-200 text-slate-500 dark:bg-slate-800 dark:text-slate-400'"
                >
                  <svg v-if="idx < activeMilestoneIndex || (idx === 3 && activeMilestoneIndex === 3)" class="h-3 w-3" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                    <path fill-rule="evenodd" d="M16.704 4.153a.75.75 0 0 1 .143 1.052l-8 10.5a.75.75 0 0 1-1.127.075l-4.5-4.5a.75.75 0 0 1 1.06-1.06l3.894 3.893 7.48-9.817a.75.75 0 0 1 1.05-.143Z" clip-rule="evenodd" />
                  </svg>
                  <span v-else>{{ idx + 1 }}</span>
                </span>
              </div>
              <span
                class="mt-1.5 text-[10px] font-semibold leading-tight"
                :class="idx <= activeMilestoneIndex ? 'text-emerald-800 dark:text-emerald-300' : 'text-slate-400 dark:text-slate-500'"
              >{{ stepLabel }}</span>
            </div>
          </div>
        </div>
      </section>

      <!-- 2. Pending Load Verification Fee Approval (urgent customer decision) -->
      <section
        v-if="pendingLoadApproval"
        class="space-y-3 rounded-3xl border border-amber-300 bg-amber-50 p-4 shadow-sm dark:border-amber-800 dark:bg-amber-950/60"
      >
        <div>
          <h2 class="text-sm font-bold text-amber-950 dark:text-amber-100">Load Fee Update — Approval Needed</h2>
          <div class="mt-1 text-xs leading-relaxed text-amber-900 dark:text-amber-200">
            Your rider verified a different physical package size at the depot. Pickup is paused until you approve or decline.
          </div>
        </div>
        <div class="space-y-1 rounded-2xl bg-white/85 p-3 text-xs text-slate-700 dark:bg-slate-900/75 dark:text-slate-200">
          <div><span class="font-semibold">Quoted size:</span> {{ job.size_tier?.name || 'Standard' }}</div>
          <div><span class="font-semibold">Verified size:</span> {{ job.verified_size_tier?.name || 'Updated tier' }}</div>
          <div v-if="job.load_verification?.verified_weight_kg != null">
            <span class="font-semibold">Measured weight:</span> {{ job.load_verification.verified_weight_kg }} kg
          </div>
          <div v-if="job.load_verification?.note">
            <span class="font-semibold">Rider note:</span> {{ job.load_verification.note }}
          </div>
          <div class="flex justify-between border-t border-slate-200 pt-1.5 dark:border-slate-700">
            <span class="font-semibold">Fee change</span>
            <span class="font-bold">{{ formattedLoadDelta }}</span>
          </div>
          <div class="flex justify-between text-sm">
            <span class="font-bold">Proposed total</span>
            <span class="font-extrabold text-emerald-700 dark:text-emerald-300">{{ formattedProposedTotal }}</span>
          </div>
        </div>
        <button
          type="button"
          :disabled="isDecidingLoad"
          class="min-h-12 w-full rounded-xl bg-emerald-700 px-4 py-3 text-sm font-bold text-white transition hover:bg-emerald-800 disabled:opacity-60"
          @click="handleLoadApproval('approve')"
        >
          {{ isDecidingLoad ? 'Saving...' : `Approve Updated Fee (${formattedProposedTotal})` }}
        </button>
        <button
          type="button"
          :disabled="isDecidingLoad"
          class="min-h-11 w-full rounded-xl border border-rose-300 bg-white px-4 py-2.5 text-xs font-bold text-rose-700 transition hover:bg-rose-50 disabled:opacity-60 dark:border-rose-800 dark:bg-slate-900 dark:text-rose-300"
          @click="handleLoadApproval('reject')"
        >
          Decline &amp; Cancel Delivery
        </button>
      </section>

      <!-- 3. Active Delivery Security PIN Banner (hidden on delivered/completed/cancelled/refunded) -->
      <section
        v-if="showActiveDeliveryPin"
        class="space-y-2.5 rounded-3xl border border-emerald-700/80 bg-gradient-to-br from-[#064E3B] to-[#04382B] p-5 text-white shadow-md"
      >
        <div class="flex items-center justify-between gap-2">
          <span class="text-[11px] font-bold uppercase tracking-[0.14em] text-emerald-200">Delivery Security PIN</span>
          <span class="rounded-full bg-white/15 px-2.5 py-0.5 text-[11px] font-semibold text-emerald-50">Keep Private</span>
        </div>
        <div class="flex items-center justify-between gap-3">
          <div class="font-mono text-3xl font-black tracking-[0.2em] text-white tabular-nums">
            {{ job.delivery_pin }}
          </div>
          <div class="max-w-[185px] text-right text-[11px] leading-relaxed text-emerald-100/90">
            Share this 4-digit PIN with the rider only after inspecting your package.
          </div>
        </div>
      </section>

      <!-- 4. Assigned Rider Card -->
      <section v-if="job.rider" class="rounded-3xl border border-slate-200/90 bg-white p-4 shadow-sm dark:border-slate-800 dark:bg-slate-900">
        <div class="mb-2.5 text-[11px] font-bold uppercase tracking-wider text-slate-400 dark:text-slate-500">Assigned Rider</div>
        <div class="flex items-center justify-between gap-3">
          <div class="flex min-w-0 items-center gap-3">
            <div class="flex h-11 w-11 shrink-0 items-center justify-center rounded-2xl bg-emerald-100 text-base font-extrabold text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300">
              {{ job.rider.name?.charAt(0) || 'R' }}
            </div>
            <div class="min-w-0">
              <div class="truncate text-sm font-bold text-slate-900 dark:text-slate-100">{{ job.rider.name }}</div>
              <div class="truncate font-mono text-xs text-slate-500 dark:text-slate-400">{{ job.rider.phone }}</div>
            </div>
          </div>

          <div class="flex shrink-0 items-center gap-2">
            <a
              :href="`tel:${job.rider.phone}`"
              class="flex h-10 w-10 items-center justify-center rounded-xl bg-slate-100 text-slate-700 transition hover:bg-slate-200 active:scale-95 dark:bg-slate-800 dark:text-slate-200 dark:hover:bg-slate-700"
              aria-label="Call Rider"
              title="Call Rider"
            >
              <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 5a2 2 0 012-2h3.28a1 1 0 01.948.684l1.498 4.493a1 1 0 01-.502 1.21l-2.257 1.13a11.042 11.042 0 005.516 5.516l1.13-2.257a1 1 0 011.21-.502l4.493 1.498a1 1 0 01.684.949V19a2 2 0 01-2 2h-1C9.716 21 3 14.284 3 6V5z" />
              </svg>
            </a>

            <a
              :href="riderWhatsAppLink"
              target="_blank"
              rel="noopener"
              class="flex h-10 w-10 items-center justify-center rounded-xl bg-emerald-50 text-emerald-700 transition hover:bg-emerald-100 active:scale-95 dark:bg-emerald-950/70 dark:text-emerald-300 dark:hover:bg-emerald-900/70"
              aria-label="WhatsApp Rider"
              title="WhatsApp Rider"
            >
              <svg class="h-4 w-4" fill="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                <path d="M12.031 6.172c-3.181 0-5.767 2.586-5.768 5.766-.001 1.298.38 2.27 1.019 3.287l-.711 2.598 2.664-.698c.969.53 1.839.81 2.802.81 3.181 0 5.768-2.587 5.768-5.766.001-3.181-2.585-5.797-5.774-5.797zm8.386 5.766c-.003 4.629-3.766 8.391-8.39 8.391-1.42 0-2.766-.36-3.957-1.026l-4.42 1.157 1.182-4.306c-.732-1.258-1.12-2.712-1.12-4.216.003-4.63 3.766-8.392 8.39-8.392 4.628 0 8.392 3.763 8.395 8.392z"/>
              </svg>
            </a>
          </div>
        </div>
      </section>

      <!-- 5. Pickup & Drop-off Side-by-Side (above Proof Photos) -->
      <div class="grid grid-cols-2 gap-3">
        <!-- Pickup Card -->
        <section class="flex flex-col justify-between rounded-3xl border border-slate-200/90 bg-white p-3.5 shadow-sm dark:border-slate-800 dark:bg-slate-900">
          <div class="min-w-0 space-y-1.5">
            <div class="flex items-center gap-1.5">
              <span class="flex h-5 w-5 shrink-0 items-center justify-center rounded-full bg-emerald-100 text-[10px] font-bold text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300" aria-hidden="true">A</span>
              <h2 class="text-[11px] font-bold uppercase tracking-wider text-emerald-700 dark:text-emerald-400">Pickup</h2>
            </div>
            <div class="break-words text-sm font-bold leading-snug text-slate-900 dark:text-slate-100">{{ job.depot?.name || 'Depot' }}</div>
            <div v-if="job.depot?.address_text || job.depot?.address" class="break-words text-xs leading-snug text-slate-500 dark:text-slate-400">
              {{ job.depot?.address_text || job.depot?.address }}
            </div>
            <div v-if="job.collector_name || job.collector_phone" class="break-words pt-1 text-[11px] leading-snug text-slate-600 dark:text-slate-300">
              <span class="font-semibold text-slate-700 dark:text-slate-200">Collector:</span>
              <div class="truncate font-medium">{{ job.collector_name || 'Not specified' }}</div>
              <div v-if="job.collector_phone" class="font-mono text-[10px] text-slate-500 dark:text-slate-400">{{ job.collector_phone }}</div>
            </div>
          </div>

          <div v-if="job.collector_phone || depotDirectionsUrl" class="mt-3 flex items-center gap-1.5 border-t border-slate-100 pt-2.5 dark:border-slate-800">
            <a
              v-if="job.collector_phone"
              :href="`tel:${job.collector_phone}`"
              class="flex h-9 flex-1 items-center justify-center rounded-xl bg-slate-100 text-slate-700 transition hover:bg-slate-200 active:scale-95 dark:bg-slate-800 dark:text-slate-100 dark:hover:bg-slate-700"
              aria-label="Call Collector"
              title="Call Collector"
            >
              <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 5a2 2 0 012-2h3.28a1 1 0 01.948.684l1.498 4.493a1 1 0 01-.502 1.21l-2.257 1.13a11.042 11.042 0 005.516 5.516l1.13-2.257a1 1 0 011.21-.502l4.493 1.498a1 1 0 01.684.949V19a2 2 0 01-2 2h-1C9.716 21 3 14.284 3 6V5z" />
              </svg>
            </a>
            <a
              v-if="job.collector_phone"
              :href="normalizeWhatsApp(job.collector_phone)"
              target="_blank"
              rel="noopener"
              class="flex h-9 flex-1 items-center justify-center rounded-xl bg-emerald-50 text-emerald-700 transition hover:bg-emerald-100 active:scale-95 dark:bg-emerald-950/70 dark:text-emerald-300 dark:hover:bg-emerald-900/70"
              aria-label="WhatsApp Collector"
              title="WhatsApp Collector"
            >
              <svg class="h-4 w-4" fill="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                <path d="M12.031 6.172c-3.181 0-5.767 2.586-5.768 5.766-.001 1.298.38 2.27 1.019 3.287l-.711 2.598 2.664-.698c.969.53 1.839.81 2.802.81 3.181 0 5.768-2.587 5.768-5.766.001-3.181-2.585-5.797-5.774-5.797zm8.386 5.766c-.003 4.629-3.766 8.391-8.39 8.391-1.42 0-2.766-.36-3.957-1.026l-4.42 1.157 1.182-4.306c-.732-1.258-1.12-2.712-1.12-4.216.003-4.63 3.766-8.392 8.39-8.392 4.628 0 8.392 3.763 8.395 8.392z"/>
              </svg>
            </a>
            <a
              v-if="depotDirectionsUrl"
              :href="depotDirectionsUrl"
              target="_blank"
              rel="noopener"
              class="flex h-9 flex-1 items-center justify-center rounded-xl border border-sky-200/70 bg-sky-50 text-sky-700 transition hover:bg-sky-100 active:scale-95 dark:border-sky-800/70 dark:bg-sky-950/60 dark:text-sky-300 dark:hover:bg-sky-900/60"
              aria-label="Open pickup depot in Google Maps"
              title="Open in Google Maps"
            >
              <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z" />
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z" />
              </svg>
            </a>
          </div>
        </section>

        <!-- Drop-off Card -->
        <section class="flex flex-col justify-between rounded-3xl border border-slate-200/90 bg-white p-3.5 shadow-sm dark:border-slate-800 dark:bg-slate-900">
          <div class="min-w-0 space-y-1.5">
            <div class="flex items-center gap-1.5">
              <span class="flex h-5 w-5 shrink-0 items-center justify-center rounded-full bg-sky-100 text-[10px] font-bold text-sky-800 dark:bg-sky-950 dark:text-sky-300" aria-hidden="true">B</span>
              <h2 class="text-[11px] font-bold uppercase tracking-wider text-sky-700 dark:text-sky-400">Drop-off</h2>
            </div>
            <div class="break-words text-sm font-bold leading-snug text-slate-900 dark:text-slate-100">{{ job.dropoff_landmark || job.dropoff_address }}</div>
            <div v-if="job.dropoff_landmark && job.dropoff_address && job.dropoff_address !== job.dropoff_landmark" class="break-words text-xs leading-snug text-slate-500 dark:text-slate-400">
              {{ job.dropoff_address }}
            </div>
            <div v-if="job.receiver_name || job.receiver_phone" class="break-words pt-1 text-[11px] leading-snug text-slate-600 dark:text-slate-300">
              <span class="font-semibold text-slate-700 dark:text-slate-200">Receiver:</span>
              <div class="truncate font-medium">{{ job.receiver_name || 'Not specified' }}</div>
              <div v-if="job.receiver_phone" class="font-mono text-[10px] text-slate-500 dark:text-slate-400">{{ job.receiver_phone }}</div>
            </div>
          </div>

          <div v-if="job.receiver_phone || dropoffDirectionsUrl" class="mt-3 flex items-center gap-1.5 border-t border-slate-100 pt-2.5 dark:border-slate-800">
            <a
              v-if="job.receiver_phone"
              :href="`tel:${job.receiver_phone}`"
              class="flex h-9 flex-1 items-center justify-center rounded-xl bg-slate-100 text-slate-700 transition hover:bg-slate-200 active:scale-95 dark:bg-slate-800 dark:text-slate-100 dark:hover:bg-slate-700"
              aria-label="Call Receiver"
              title="Call Receiver"
            >
              <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 5a2 2 0 012-2h3.28a1 1 0 01.948.684l1.498 4.493a1 1 0 01-.502 1.21l-2.257 1.13a11.042 11.042 0 005.516 5.516l1.13-2.257a1 1 0 011.21-.502l4.493 1.498a1 1 0 01.684.949V19a2 2 0 01-2 2h-1C9.716 21 3 14.284 3 6V5z" />
              </svg>
            </a>
            <a
              v-if="job.receiver_phone"
              :href="normalizeWhatsApp(job.receiver_phone)"
              target="_blank"
              rel="noopener"
              class="flex h-9 flex-1 items-center justify-center rounded-xl bg-emerald-50 text-emerald-700 transition hover:bg-emerald-100 active:scale-95 dark:bg-emerald-950/70 dark:text-emerald-300 dark:hover:bg-emerald-900/70"
              aria-label="WhatsApp Receiver"
              title="WhatsApp Receiver"
            >
              <svg class="h-4 w-4" fill="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                <path d="M12.031 6.172c-3.181 0-5.767 2.586-5.768 5.766-.001 1.298.38 2.27 1.019 3.287l-.711 2.598 2.664-.698c.969.53 1.839.81 2.802.81 3.181 0 5.768-2.587 5.768-5.766.001-3.181-2.585-5.797-5.774-5.797zm8.386 5.766c-.003 4.629-3.766 8.391-8.39 8.391-1.42 0-2.766-.36-3.957-1.026l-4.42 1.157 1.182-4.306c-.732-1.258-1.12-2.712-1.12-4.216.003-4.63 3.766-8.392 8.39-8.392 4.628 0 8.392 3.763 8.395 8.392z"/>
              </svg>
            </a>
            <a
              v-if="dropoffDirectionsUrl"
              :href="dropoffDirectionsUrl"
              target="_blank"
              rel="noopener"
              class="flex h-9 flex-1 items-center justify-center rounded-xl border border-sky-200/70 bg-sky-50 text-sky-700 transition hover:bg-sky-100 active:scale-95 dark:border-sky-800/70 dark:bg-sky-950/60 dark:text-sky-300 dark:hover:bg-sky-900/60"
              aria-label="Open drop-off in Google Maps"
              title="Open in Google Maps"
            >
              <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z" />
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z" />
              </svg>
            </a>
          </div>
        </section>
      </div>

      <!-- 6. Proof Photos Preview -->
      <section v-if="job.photos && job.photos.length > 0" class="space-y-3 rounded-3xl border border-slate-200/90 bg-white p-4 shadow-sm dark:border-slate-800 dark:bg-slate-900">
        <div class="flex items-center justify-between gap-2">
          <div class="text-[11px] font-bold uppercase tracking-wider text-slate-400 dark:text-slate-500">Proof Photos</div>
          <span class="rounded-full bg-slate-100 px-2 py-0.5 text-[10px] font-semibold text-slate-600 dark:bg-slate-800 dark:text-slate-300">
            {{ job.photos.length }}
          </span>
        </div>
        <div class="grid grid-cols-2 gap-3">
          <a
            v-for="photo in job.photos"
            :key="photo.id"
            :href="photo.url"
            target="_blank"
            rel="noopener"
            class="group overflow-hidden rounded-2xl border border-slate-200 bg-slate-100 transition hover:border-emerald-300 dark:border-slate-800 dark:bg-slate-800 dark:hover:border-emerald-700"
          >
            <div class="aspect-[4/3] w-full overflow-hidden">
              <img :src="photo.url" :alt="photo.type.replace('_', ' ')" class="h-full w-full object-cover transition duration-200 group-hover:scale-105" loading="lazy" />
            </div>
            <div class="bg-white px-2.5 py-2 text-center text-[11px] font-semibold capitalize text-slate-700 dark:bg-slate-900 dark:text-slate-200">
              {{ photo.type.replace(/_/g, ' ') }}
            </div>
          </a>
        </div>
      </section>

      <!-- 7. Tracking Timeline -->
      <section v-if="job.status_history && job.status_history.length > 0" class="space-y-4 rounded-3xl border border-slate-200/90 bg-white p-5 shadow-sm dark:border-slate-800 dark:bg-slate-900">
        <div class="text-[11px] font-bold uppercase tracking-wider text-slate-400 dark:text-slate-500">Tracking Timeline</div>
        <div class="space-y-0">
          <div
            v-for="(history, index) in job.status_history"
            :key="history.id || index"
            class="relative flex items-start gap-3.5 pb-4 last:pb-0"
          >
            <span
              v-if="index < job.status_history.length - 1"
              class="absolute bottom-0 left-[5px] top-3.5 w-0.5 bg-slate-200 dark:bg-slate-800"
              aria-hidden="true"
            ></span>
            <span
              class="relative z-10 mt-1 h-3 w-3 shrink-0 rounded-full"
              :class="index === job.status_history.length - 1
                ? 'bg-emerald-600 ring-4 ring-emerald-100 dark:bg-emerald-400 dark:ring-emerald-950'
                : 'bg-emerald-500/75 dark:bg-emerald-600'"
              aria-hidden="true"
            ></span>
            <div class="min-w-0 flex-1">
              <div class="flex flex-wrap items-baseline justify-between gap-2">
                <div class="text-sm font-semibold capitalize text-slate-900 dark:text-slate-100">
                  {{ history.to_status.replace(/_/g, ' ') }}
                </div>
                <div class="font-mono text-[10px] text-slate-400 dark:text-slate-500">
                  {{ formatHistoryTimestamp(history.created_at) }}
                </div>
              </div>
              <div v-if="history.note" class="mt-0.5 text-xs leading-relaxed text-slate-600 dark:text-slate-300">{{ history.note }}</div>
            </div>
          </div>
        </div>
      </section>

      <!-- 8. Action Buttons & Support -->
      <div class="space-y-3 pt-1">
        <!-- Pay Now (If awaiting payment) -->
        <button
          v-if="job.status === 'awaiting_payment'"
          @click="handlePayNow"
          :disabled="isPaying"
          class="flex min-h-12 w-full items-center justify-center gap-2 rounded-2xl bg-emerald-700 px-6 py-4 text-sm font-bold text-white shadow-md transition hover:bg-emerald-800 active:bg-emerald-900 disabled:opacity-60"
        >
          <span v-if="!isPaying">Pay Now with Paystack ({{ formattedTotal }})</span>
          <span v-else>Opening checkout...</span>
        </button>

        <button
          v-if="job.status === 'awaiting_payment'"
          type="button"
          @click="refreshPaymentStatus(false)"
          :disabled="isCheckingPayment"
          class="min-h-12 w-full rounded-2xl border border-slate-200 bg-white px-6 py-3 text-sm font-semibold text-slate-700 transition hover:bg-slate-50 active:bg-slate-100 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200 dark:hover:bg-slate-800"
        >
          {{ isCheckingPayment ? 'Checking payment status...' : 'Check payment status' }}
        </button>

        <!-- Cancel Job Button -->
        <button
          v-if="canCancel"
          @click="openCancelModal"
          class="min-h-12 w-full rounded-2xl bg-slate-100 px-6 py-3 text-sm font-semibold text-slate-700 transition hover:bg-slate-200 active:bg-slate-300 dark:bg-slate-800 dark:text-slate-200 dark:hover:bg-slate-700 dark:active:bg-slate-600"
        >
          Cancel Delivery
        </button>

        <!-- Inline Support Card -->
        <a
          :href="whatsappHelpLink"
          target="_blank"
          rel="noopener"
          class="flex items-center justify-between gap-3 rounded-2xl border border-emerald-200/80 bg-emerald-50/70 px-4 py-3 text-emerald-900 transition hover:bg-emerald-100/70 dark:border-emerald-900/70 dark:bg-emerald-950/35 dark:text-emerald-200 dark:hover:bg-emerald-950/60"
        >
          <div class="flex min-w-0 items-center gap-2.5">
            <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-emerald-700 text-white dark:bg-emerald-600">
              <svg class="h-4 w-4 fill-current" viewBox="0 0 24 24" aria-hidden="true">
                <path d="M12.031 6.172c-3.181 0-5.767 2.586-5.768 5.766-.001 1.298.38 2.27 1.019 3.287l-.711 2.598 2.664-.698c.969.53 1.839.81 2.802.81 3.181 0 5.768-2.587 5.768-5.766.001-3.181-2.585-5.797-5.774-5.797zm8.386 5.766c-.003 4.629-3.766 8.391-8.39 8.391-1.42 0-2.766-.36-3.957-1.026l-4.42 1.157 1.182-4.306c-.732-1.258-1.12-2.712-1.12-4.216.003-4.63 3.766-8.392 8.39-8.392 4.628 0 8.392 3.763 8.395 8.392z"/>
              </svg>
            </span>
            <div class="min-w-0">
              <div class="text-xs font-bold">Need help with this delivery?</div>
              <div class="truncate text-[11px] opacity-80">Chat with Pikit Support on WhatsApp</div>
            </div>
          </div>
          <svg class="h-4 w-4 shrink-0 opacity-70" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7" />
          </svg>
        </a>
      </div>
    </div>

    <!-- Cancel Confirmation Modal -->
    <div
      v-if="showCancelModal"
      class="fixed inset-0 z-50 bg-black/50 flex items-end sm:items-center justify-center p-4"
    >
      <div class="bg-white w-full max-w-sm max-h-[calc(100dvh-2rem)] overflow-y-auto rounded-2xl p-5 space-y-4 dark:bg-slate-900">
        <h3 class="text-base font-bold text-slate-900 dark:text-slate-100">Cancel Delivery Request?</h3>
        <p class="text-xs text-slate-600 dark:text-slate-300">
          Are you sure you want to cancel this delivery request? If you already paid, support will review it for refund.
        </p>

        <fieldset>
          <legend class="block text-xs font-medium text-slate-700 mb-2 dark:text-slate-300">Choose a reason (optional)</legend>
          <div class="max-h-48 overflow-y-auto overscroll-contain space-y-1 pr-1" role="group" aria-label="Cancellation reasons">
            <button
              v-for="reason in cancellationReasons"
              :key="reason"
              type="button"
              :aria-pressed="selectedCancelReason === reason"
              @click="selectCancelReason(reason)"
              class="w-full min-h-8 rounded-lg border px-3 py-1.5 text-left text-xs font-medium transition-colors"
              :class="selectedCancelReason === reason
                ? 'border-emerald-700 bg-emerald-50 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-200'
                : 'border-slate-200 text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:text-slate-200 dark:hover:bg-slate-800'"
            >
              {{ reason }}
            </button>
          </div>
        </fieldset>

        <div v-if="selectedCancelReason === 'Other'">
          <label for="custom-cancel-reason" class="block text-xs font-medium text-slate-700 mb-1 dark:text-slate-300">Tell us why</label>
          <input
            id="custom-cancel-reason"
            v-model="customCancelReason"
            type="text"
            maxlength="500"
            placeholder="Write your reason"
            class="w-full px-3 py-2 rounded-lg border border-slate-300 text-sm focus:outline-none focus:ring-2 focus:ring-emerald-600 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100"
          />
        </div>

        <div class="flex items-center space-x-3 pt-2">
          <button
            @click="closeCancelModal"
            class="flex-1 py-2.5 rounded-xl border border-slate-300 text-slate-700 text-sm font-semibold dark:border-slate-700 dark:text-slate-200"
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
