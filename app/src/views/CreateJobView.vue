<script setup>
import { ref, reactive, computed, onMounted, onUnmounted, nextTick, watch } from 'vue';
import { onBeforeRouteLeave, useRouter } from 'vue-router';
import { useJobsStore } from '../stores/jobs';
import { useAuthStore } from '../stores/auth';
import { useActionNoticesStore } from '../stores/actionNotices';
import LocationPicker from '../components/jobs/LocationPicker.vue';
import LoadingState from '../components/common/LoadingState.vue';
import ErrorState from '../components/common/ErrorState.vue';

const router = useRouter();
const jobsStore = useJobsStore();
const authStore = useAuthStore();
const actionNotices = useActionNoticesStore();

const isSubmitting = ref(false);
const formError = ref(null);
const fieldErrors = ref({});
const isDropoffConfirmed = ref(false);
const isPickupReady = ref(false);
const isQuoteLoading = ref(false);
const quoteError = ref('');
const currentQuote = ref(null);
const isCheckingEligibility = ref(true);
const isChoosingDraft = ref(false);
const isStartingNewDraft = ref(false);
const activeDraftId = ref(null);
const draftSaveStatus = ref('saved');
const draftError = ref('');

function draftCreationKeyStorageName() {
  return `pikit:job-draft-creation:${authStore.user?.id || 'current'}`;
}

function getDraftCreationKey() {
  const storageName = draftCreationKeyStorageName();
  const existingKey = sessionStorage.getItem(storageName);
  if (existingKey) return existingKey;

  const cryptoApi = globalThis.crypto;
  if (!cryptoApi?.getRandomValues) {
    throw new Error('Secure draft creation is unavailable. Restart the app and try again.');
  }

  let creationKey = cryptoApi.randomUUID?.();
  if (!creationKey) {
    const bytes = cryptoApi.getRandomValues(new Uint8Array(16));
    bytes[6] = (bytes[6] & 0x0f) | 0x40;
    bytes[8] = (bytes[8] & 0x3f) | 0x80;
    const hex = Array.from(bytes, (byte) => byte.toString(16).padStart(2, '0')).join('');
    creationKey = `${hex.slice(0, 8)}-${hex.slice(8, 12)}-${hex.slice(12, 16)}-${hex.slice(16, 20)}-${hex.slice(20)}`;
  }

  sessionStorage.setItem(storageName, creationKey);
  return creationKey;
}

function clearDraftCreationKey() {
  sessionStorage.removeItem(draftCreationKeyStorageName());
}

const form = reactive({
  depot_id: null,
  waybill_number: '',
  goods_description: '',
  collector_name: authStore.user?.name || '',
  collector_phone: authStore.user?.phone || '',
  collector_note: '',
  dropoff_address: '',
  dropoff_landmark: '',
  dropoff_lat: null,
  dropoff_lng: null,
  receiver_name: authStore.user?.name || '',
  receiver_phone: authStore.user?.phone || '',
  speed_tier_id: null,
  size_tier_id: null,
});
let draftSaveTimeout = null;
let draftSaveQueue = Promise.resolve();
let draftRevision = 0;
let isRestoringDraft = false;

function hasCoordinates(lat, lng) {
  if (lat === null || lat === undefined || lat === '' || lng === null || lng === undefined || lng === '') {
    return false;
  }

  const latitude = Number(lat);
  const longitude = Number(lng);
  return Number.isFinite(latitude)
    && latitude >= -90
    && latitude <= 90
    && Number.isFinite(longitude)
    && longitude >= -180
    && longitude <= 180;
}

function speedTierSummary(tier) {
  const minutes = Number(tier.sla_minutes);
  if (!Number.isFinite(minutes) || minutes <= 0) return 'Delivery time not set';
  if (minutes % 60 === 0) {
    const hours = minutes / 60;
    return `Within ${hours} ${hours === 1 ? 'hour' : 'hours'}`;
  }

  return `Within ${minutes} minutes`;
}

const pickupLocations = computed(() => jobsStore.depots.filter((depot) => hasCoordinates(depot.lat, depot.lng)));
const hasApprovedKyc = computed(() => authStore.user?.kyc_status === 'approved');
const activeSectionStep = ref(1);
const isPickupStepComplete = computed(() => Boolean(
  form.depot_id
  && String(form.waybill_number || '').trim()
  && String(form.goods_description || '').trim()
  && isPickupReady.value,
));
const isDropoffStepComplete = computed(() => Boolean(
  String(form.dropoff_landmark || '').trim()
  && dropoffLocation.value
  && isDropoffConfirmed.value
  && String(form.receiver_name || '').trim()
  && String(form.receiver_phone || '').trim(),
));
const isOptionsStepComplete = computed(() => Boolean(
  form.speed_tier_id
  && form.size_tier_id
  && currentQuote.value,
));
const completedStepsCount = computed(() => (
  [isPickupStepComplete.value, isDropoffStepComplete.value, isOptionsStepComplete.value].filter(Boolean).length
));
const selectedPickupLocation = computed(() => pickupLocations.value.find(
  (depot) => String(depot.id) === String(form.depot_id),
) || null);
const pickupLocationCoordinates = computed(() => {
  const location = selectedPickupLocation.value;
  if (!location) return null;

  return {
    lat: Number(location.lat),
    lng: Number(location.lng),
  };
});
const dropoffLocation = computed({
  get() {
    if (!hasCoordinates(form.dropoff_lat, form.dropoff_lng)) return null;
    return { lat: Number(form.dropoff_lat), lng: Number(form.dropoff_lng) };
  },
  set(location) {
    form.dropoff_lat = location?.lat ?? null;
    form.dropoff_lng = location?.lng ?? null;
  },
});

onMounted(async () => {
  try {
    await jobsStore.loadReferenceData();
    if (pickupLocations.value.length > 0) {
      form.depot_id = pickupLocations.value[0].id;
    } else {
      formError.value = 'No pickup locations have verified map coordinates yet. Please contact support.';
    }
    if (jobsStore.speedTiers.length > 0) {
      form.speed_tier_id = jobsStore.speedTiers[0].id;
    }
    if (jobsStore.sizeTiers.length > 0) {
      form.size_tier_id = jobsStore.sizeTiers[0].id;
    }
    await initializeDrafts();
    updateQuote();
  } catch (err) {
    formError.value = err.message || 'Could not load delivery options.';
  } finally {
    isCheckingEligibility.value = false;
  }
});

function draftSnapshot() {
  return {
    ...form,
    dropoff_pin_confirmed: isDropoffConfirmed.value,
    pickup_ready_confirmed: isPickupReady.value,
  };
}

function draftTitle(draft) {
  return draft.data?.goods_description
    || draft.data?.waybill_number
    || draft.data?.dropoff_address
    || draftCreatedLabel(draft);
}

function draftCreatedLabel(draft) {
  const createdAt = new Date(draft.created_at);
  if (Number.isNaN(createdAt.getTime())) return 'Draft created recently';

  const day = new Intl.DateTimeFormat(undefined, {
    weekday: 'short',
  }).format(createdAt);
  const time = new Intl.DateTimeFormat(undefined, {
    hour: 'numeric',
    minute: '2-digit',
  }).format(createdAt);

  return `${day} · ${time}`;
}

function draftTimestamp(draft) {
  const createdAt = new Date(draft.created_at);
  const updatedAt = new Date(draft.updated_at);
  if (Number.isNaN(createdAt.getTime()) || Number.isNaN(updatedAt.getTime())) {
    return 'Draft saved previously';
  }

  const wasUpdated = updatedAt.getTime() > createdAt.getTime();
  const timestamp = wasUpdated ? updatedAt : createdAt;
  const label = wasUpdated ? 'Last updated' : 'Draft created';

  return `${label} ${new Intl.DateTimeFormat(undefined, {
    dateStyle: 'medium',
    timeStyle: 'short',
  }).format(timestamp)}`;
}

async function initializeDrafts() {
  try {
    await jobsStore.fetchJobDrafts();
    draftError.value = '';
    if (jobsStore.jobDrafts.length > 0) {
      isChoosingDraft.value = true;
      return;
    }

    await startNewRequest();
  } catch (err) {
    draftError.value = err.message || 'Could not load saved requests.';
    isChoosingDraft.value = true;
  }
}

async function startNewRequest() {
  if (isStartingNewDraft.value) return;
  isStartingNewDraft.value = true;
  draftError.value = '';
  try {
    const creationKey = getDraftCreationKey();
    const draft = await jobsStore.createJobDraft(draftSnapshot(), creationKey);
    clearDraftCreationKey();
    activeDraftId.value = draft.id;
    draftSaveStatus.value = 'saved';
    isChoosingDraft.value = false;
  } catch (err) {
    draftError.value = err.message || 'Could not start a saved request.';
    isChoosingDraft.value = true;
  } finally {
    isStartingNewDraft.value = false;
  }
}

async function resumeDraft(draft) {
  clearDraftCreationKey();
  isRestoringDraft = true;
  activeDraftId.value = draft.id;
  draftSaveStatus.value = 'saved';
  const savedData = draft.data || {};
  for (const key of Object.keys(form)) {
    if (Object.prototype.hasOwnProperty.call(savedData, key)) {
      form[key] = savedData[key] ?? (typeof form[key] === 'string' ? '' : null);
    }
  }
  isDropoffConfirmed.value = Boolean(savedData.dropoff_pin_confirmed);
  isPickupReady.value = Boolean(savedData.pickup_ready_confirmed);
  isChoosingDraft.value = false;
  await nextTick();
  isRestoringDraft = false;
  updateQuote();
}

async function deleteSavedDraft(draftId) {
  const confirmed = await confirmDraftDeletion();
  if (!confirmed) return;

  try {
    await jobsStore.deleteJobDraft(draftId);
    draftError.value = '';
  } catch (err) {
    draftError.value = err.message || 'Could not delete this saved request.';
  }
}

function confirmDraftDeletion() {
  return actionNotices.confirm({
    title: 'Delete saved request?',
    message: 'This will permanently delete this saved request.',
    primaryLabel: 'Delete request',
    secondaryLabel: 'Keep request',
  });
}

async function deleteActiveDraft() {
  if (!activeDraftId.value) return;

  const confirmed = await confirmDraftDeletion();
  if (!confirmed) return;

  try {
    await jobsStore.deleteJobDraft(activeDraftId.value);
    activeDraftId.value = null;
    draftSaveStatus.value = 'saved';
    draftError.value = '';
    isChoosingDraft.value = true;
  } catch (err) {
    draftError.value = err.message || 'Could not delete this saved request.';
  }
}

function scheduleDraftSave() {
  if (!activeDraftId.value || isRestoringDraft) return;
  draftRevision += 1;
  draftSaveStatus.value = 'unsaved';
  clearTimeout(draftSaveTimeout);
  draftSaveTimeout = setTimeout(() => {
    saveDraftNow();
  }, 700);
}

async function saveDraftNow() {
  const draftId = activeDraftId.value;
  if (!draftId) return true;

  const revision = draftRevision;
  const snapshot = draftSnapshot();
  draftSaveStatus.value = 'saving';
  draftError.value = '';

  const saveRequest = draftSaveQueue.then(() => jobsStore.updateJobDraft(draftId, snapshot));
  draftSaveQueue = saveRequest.then(() => undefined, () => undefined);

  try {
    await saveRequest;
    if (activeDraftId.value === draftId) {
      draftSaveStatus.value = revision === draftRevision ? 'saved' : 'unsaved';
    }
    return true;
  } catch (err) {
    if (activeDraftId.value === draftId) {
      draftSaveStatus.value = 'error';
      draftError.value = err.message || 'Could not save your request changes.';
    }
    return false;
  }
}

async function retryDraftInitialization() {
  draftError.value = '';
  await initializeDrafts();
}

async function retryDraftSave() {
  if (activeDraftId.value) {
    await saveDraftNow();
    return;
  }
  await retryDraftInitialization();
}

watch(
  () => [...Object.values(form), isDropoffConfirmed.value, isPickupReady.value],
  scheduleDraftSave,
);

let quoteTimeout = null;
let quoteRequestId = 0;

function updateQuote() {
  clearTimeout(quoteTimeout);
  const requestId = ++quoteRequestId;
  currentQuote.value = null;
  quoteError.value = '';
  isQuoteLoading.value = false;

  if (
    !selectedPickupLocation.value
    || !hasCoordinates(selectedPickupLocation.value.lat, selectedPickupLocation.value.lng)
    || !isDropoffConfirmed.value
    || !hasCoordinates(form.dropoff_lat, form.dropoff_lng)
    || !form.speed_tier_id
    || !form.size_tier_id
  ) {
    return;
  }

  isQuoteLoading.value = true;

  quoteTimeout = setTimeout(async () => {
    try {
      const quote = await jobsStore.calculateQuote({
        depot_id: form.depot_id,
        dropoff_lat: form.dropoff_lat,
        dropoff_lng: form.dropoff_lng,
        speed_tier_id: form.speed_tier_id,
        size_tier_id: form.size_tier_id,
      });
      if (requestId === quoteRequestId) {
        currentQuote.value = quote;
      }
    } catch (error) {
      if (requestId === quoteRequestId) {
        const validationMessage = error?.errors
          ? Object.values(error.errors).flat().find(Boolean)
          : '';
        const rawMessage = validationMessage || error?.serverMessage || error?.message || '';
        quoteError.value = String(rawMessage)
          .replace(/^(GET|POST|PUT|PATCH|DELETE)\s+\S+\s+returned HTTP \d+:\s*/i, '')
          .trim() || 'Could not calculate a delivery quote right now.';
      }
    } finally {
      if (requestId === quoteRequestId) {
        isQuoteLoading.value = false;
      }
    }
  }, 300);
}

watch(
  () => [
    form.depot_id,
    form.speed_tier_id,
    form.size_tier_id,
    form.dropoff_lat,
    form.dropoff_lng,
    isDropoffConfirmed.value,
  ],
  updateQuote,
);

watch(isDropoffConfirmed, (confirmed) => {
  if (confirmed) {
    delete fieldErrors.value.dropoff_location;
  }
});

watch(isPickupReady, (ready) => {
  if (ready) {
    delete fieldErrors.value.pickup_ready;
  }
});

const formattedTotal = computed(() => {
  if (currentQuote.value?.total_kobo !== undefined && currentQuote.value?.total_kobo !== null) {
    return jobsStore.formatKoboToNaira(currentQuote.value.total_kobo);
  }
  return isQuoteLoading.value ? 'Calculating...' : '—';
});

async function handleSubmit() {
  if (isSubmitting.value) return;

  formError.value = null;
  fieldErrors.value = {};

  if (!hasApprovedKyc.value) {
    formError.value = 'Government ID verification must be approved before requesting a delivery.';
    router.push({ name: 'account-section', params: { section: 'identity' } });
    return;
  }

  if (!form.depot_id) {
    fieldErrors.value.depot_id = ['Please select a pickup depot.'];
    return;
  }
  if (!selectedPickupLocation.value) {
    fieldErrors.value.depot_id = ['This pickup location has no verified map coordinates. Choose another location.'];
    return;
  }
  if (!form.goods_description) {
    fieldErrors.value.goods_description = ['Please describe the items to collect.'];
    return;
  }
  if (!hasCoordinates(form.dropoff_lat, form.dropoff_lng) || !isDropoffConfirmed.value) {
    fieldErrors.value.dropoff_location = ['Choose the exact delivery point on the map and confirm the pin.'];
    return;
  }
  if (!form.dropoff_landmark) {
    fieldErrors.value.dropoff_landmark = ['Please enter a nearby landmark.'];
    return;
  }
  if (!isPickupReady.value) {
    fieldErrors.value.pickup_ready = ['Confirm that the item is at the selected pickup location and ready.'];
    return;
  }
  if (!form.receiver_phone) {
    fieldErrors.value.receiver_phone = ['Receiver phone number is required.'];
    return;
  }
  if (!form.receiver_name) {
    fieldErrors.value.receiver_name = ['Receiver name is required.'];
    return;
  }
  if (!currentQuote.value?.quote_token || isQuoteLoading.value) {
    formError.value = 'Wait for the latest delivery quote before submitting your request.';
    return;
  }

  isSubmitting.value = true;
  const noticeId = actionNotices.show({
    status: 'running',
    title: 'Submitting delivery request',
    message: 'Please wait.',
    dismissible: false,
  });
  let createdJob = null;

  try {
    const res = await jobsStore.createJob({
      ...form,
      draft_id: activeDraftId.value,
      dropoff_pin_confirmed: isDropoffConfirmed.value,
      pickup_ready_confirmed: isPickupReady.value,
      quote_token: currentQuote.value.quote_token,
    });
    createdJob = res.job;
  } catch (err) {
    formError.value = err.message || 'Failed to submit delivery request.';
    if (err.errors?.quote_token) {
      currentQuote.value = null;
      updateQuote();
      formError.value = 'Your quote expired or the delivery details changed. Review the refreshed quote before submitting again.';
      actionNotices.update(noticeId, {
        status: 'failure',
        title: 'Quote needs an update',
        message: 'Review the refreshed quote before submitting again.',
        primaryLabel: 'Dismiss',
        dismissible: true,
      });
    }
    if (err.code === 'kyc_required') {
      authStore.setUser({ ...authStore.user, kyc_status: err.kycStatus });
      actionNotices.update(noticeId, {
        status: 'warning',
        title: 'Verification required',
        message: 'Complete identity verification before requesting a delivery.',
        primaryLabel: 'Dismiss',
        dismissible: true,
      });
      await router.push({ name: 'account-section', params: { section: 'identity' } });
    }
    if (err.errors) {
      fieldErrors.value = err.errors;
    } else if (err.code !== 'kyc_required') {
      actionNotices.update(noticeId, {
        status: 'failure',
        title: 'Request not submitted',
        message: err.message || 'Please try again.',
        primaryLabel: 'Dismiss',
        dismissible: true,
      });
    }
  } finally {
    isSubmitting.value = false;
  }

  if (!createdJob) return;
  clearTimeout(draftSaveTimeout);
  const completedDraftId = activeDraftId.value;
  activeDraftId.value = null;
  jobsStore.jobDrafts = jobsStore.jobDrafts.filter((draft) => draft.id !== completedDraftId);
  actionNotices.update(noticeId, {
    status: 'success',
    title: 'Request received',
    message: 'Opening your delivery details.',
  });
  await router.push({ name: 'job-detail', params: { id: createdJob.id } });
}

onBeforeRouteLeave(async () => {
  clearTimeout(draftSaveTimeout);
  await saveDraftNow();
});

onUnmounted(() => {
  clearTimeout(quoteTimeout);
  clearTimeout(draftSaveTimeout);
  quoteRequestId += 1;
});
</script>

<template>
  <div class="screen-safe bg-slate-50 dark:bg-slate-950">
    <header class="sticky top-0 z-20 border-b border-slate-200/90 bg-white/90 px-4 py-2.5 backdrop-blur-md dark:border-slate-800 dark:bg-slate-900/90">
      <div class="mx-auto flex w-full max-w-6xl items-center justify-between gap-3">
        <div class="flex min-w-0 flex-1 items-center gap-2.5">
          <button
            type="button"
            @click="router.back()"
            class="-ml-2 flex min-h-11 min-w-11 shrink-0 items-center justify-center rounded-xl p-2 text-slate-600 transition hover:bg-slate-100 hover:text-slate-900 active:scale-95 dark:text-slate-300 dark:hover:bg-slate-800 dark:hover:text-white"
            aria-label="Back"
          >
            <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7" />
            </svg>
          </button>
          <div class="min-w-0 flex-1">
            <h1 class="truncate text-base font-bold text-slate-950 dark:text-white">Request a pickup</h1>
            <div class="truncate text-[11px] text-slate-500 dark:text-slate-400">Live pricing from pickup to drop-off</div>
          </div>
        </div>

        <span
          v-if="hasApprovedKyc && !isChoosingDraft && !isCheckingEligibility && activeDraftId"
          class="shrink-0 rounded-full px-2.5 py-1 text-[11px] font-bold tracking-tight transition-colors"
          :class="completedStepsCount === 3
            ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950/70 dark:text-emerald-300'
            : 'bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-300'"
        >{{ completedStepsCount }}/3 ready</span>
      </div>
    </header>

    <!-- Loading Reference Data -->
    <div v-if="isCheckingEligibility || (jobsStore.isLoading && !jobsStore.hasReferenceData)" class="p-6">
      <LoadingState message="Checking account verification and loading delivery options..." variant="form" />
    </div>

    <main
      v-else-if="isChoosingDraft"
      class="mx-auto min-h-[calc(100dvh-4.5rem)] w-full max-w-xl px-4 py-8 sm:px-6"
    >
      <section class="space-y-4 rounded-3xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-800 dark:bg-slate-900 sm:p-7">
        <div>
          <div class="text-xs font-bold uppercase tracking-[0.16em] text-emerald-700 dark:text-emerald-400">Saved requests</div>
          <h2 class="mt-1 text-2xl font-bold text-slate-950 dark:text-white">Continue where you left off</h2>
          <p class="mt-2 text-sm leading-6 text-slate-600 dark:text-slate-300">
            Your progress is saved automatically. Choose a draft to resume, or start a fresh request.
          </p>
        </div>

        <div v-if="draftError" class="rounded-xl border border-rose-200 bg-rose-50 p-3 text-sm text-rose-800 dark:border-rose-900 dark:bg-rose-950/50 dark:text-rose-200" role="alert">
          <div>{{ draftError }}</div>
          <button type="button" class="mt-2 font-semibold underline" @click="retryDraftInitialization">Try again</button>
        </div>

        <div v-if="jobsStore.jobDrafts.length" class="space-y-3">
          <article
            v-for="draft in jobsStore.jobDrafts"
            :key="draft.id"
            class="flex flex-col gap-3 rounded-2xl border border-slate-200 p-3.5 dark:border-slate-700 sm:flex-row sm:items-center sm:justify-between"
          >
            <div class="min-w-0 w-full sm:flex-1">
              <div class="truncate text-sm font-semibold text-slate-900 dark:text-slate-100">{{ draftTitle(draft) }}</div>
              <div class="mt-1 text-xs text-slate-500 dark:text-slate-400">{{ draftTimestamp(draft) }}</div>
            </div>
            <div class="flex w-full items-center gap-2 sm:w-auto sm:shrink-0">
              <button
                type="button"
                class="min-h-10 flex-1 rounded-xl bg-emerald-700 px-3 text-xs font-semibold text-white hover:bg-emerald-800 sm:flex-none"
                @click="resumeDraft(draft)"
              >Continue</button>
              <button
                type="button"
                class="min-h-10 flex-1 rounded-xl border border-rose-200 px-3 text-xs font-semibold text-rose-700 hover:bg-rose-50 dark:border-rose-900 dark:text-rose-300 dark:hover:bg-rose-950/40 sm:flex-none"
                @click="deleteSavedDraft(draft.id)"
              >Delete</button>
            </div>
          </article>
        </div>
        <div v-else-if="!draftError" class="rounded-2xl bg-slate-50 p-4 text-sm text-slate-600 dark:bg-slate-800 dark:text-slate-300">
          No saved requests yet.
        </div>

        <button
          type="button"
          class="flex min-h-12 w-full items-center justify-center rounded-2xl bg-emerald-700 px-4 py-3 text-sm font-semibold text-white hover:bg-emerald-800 disabled:cursor-not-allowed disabled:opacity-60"
          :disabled="isStartingNewDraft"
          @click="startNewRequest"
        >{{ isStartingNewDraft ? 'Starting…' : 'Start a new request' }}</button>
      </section>
    </main>

    <main
      v-else-if="!hasApprovedKyc"
      class="mx-auto flex min-h-[calc(100dvh-4.5rem)] w-full max-w-xl items-center px-4 py-8 sm:px-6"
    >
      <section
        aria-labelledby="verification-title"
        class="w-full overflow-hidden rounded-3xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900"
      >
        <div class="p-6 sm:p-8">
          <div class="mb-6 flex h-14 w-14 items-center justify-center rounded-2xl bg-emerald-50 text-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-300">
            <svg class="h-7 w-7" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.7" d="M12 3l8 3v5c0 5-3.4 8.5-8 10-4.6-1.5-8-5-8-10V6l8-3z" />
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.7" d="M9 12l2 2 4-4" />
            </svg>
          </div>

          <div class="mb-2 text-xs font-bold uppercase tracking-[0.16em] text-emerald-800 dark:text-emerald-300">
            One quick step before booking
          </div>
          <h2 id="verification-title" class="text-2xl font-bold tracking-tight text-slate-950 dark:text-white sm:text-3xl">
            Verify your identity
          </h2>
          <p class="mt-3 max-w-md text-sm leading-6 text-slate-600 dark:text-slate-300">
            To request a pickup, submit your NIN or BVN and a photo of your National ID. Our team will review it before your account can book deliveries.
          </p>

          <ol class="mt-6 space-y-3 rounded-2xl bg-slate-50 p-4 text-sm dark:bg-slate-800/70">
            <li class="flex items-start gap-3 text-slate-700 dark:text-slate-200">
              <span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-white text-xs font-bold text-emerald-800 ring-1 ring-slate-200 dark:bg-slate-900 dark:text-emerald-300 dark:ring-slate-700">1</span>
              <span>Send your identity details for review.</span>
            </li>
            <li class="flex items-start gap-3 text-slate-700 dark:text-slate-200">
              <span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-white text-xs font-bold text-emerald-800 ring-1 ring-slate-200 dark:bg-slate-900 dark:text-emerald-300 dark:ring-slate-700">2</span>
              <span>Once approved, come back here to request your pickup.</span>
            </li>
          </ol>

          <button
            type="button"
            class="mt-6 inline-flex min-h-12 items-center justify-center gap-2 rounded-xl bg-emerald-800 px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-emerald-900 focus:outline-none focus:ring-2 focus:ring-emerald-600 focus:ring-offset-2 dark:bg-emerald-300 dark:text-emerald-950 dark:hover:bg-emerald-200 dark:focus:ring-offset-slate-900"
            @click="router.push({ name: 'account-section', params: { section: 'identity' } })"
          >
            Continue to identity verification
            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 12h14m-7-7l7 7-7 7" />
            </svg>
          </button>
        </div>
      </section>
    </main>

    <!-- Main Form -->
    <form v-else @submit.prevent="handleSubmit" class="mx-auto w-full max-w-6xl px-4 pb-[calc(6.25rem+var(--sab))] pt-3.5 sm:px-6 lg:pb-8">
      <!-- Slim inline draft strip -->
      <div class="mb-3 flex items-center justify-between gap-2 rounded-xl border border-slate-200/80 bg-white/85 px-3 py-1.5 text-xs dark:border-slate-800 dark:bg-slate-900/85">
        <div class="flex min-w-0 items-center gap-2 text-slate-600 dark:text-slate-300" role="status" aria-live="polite">
          <span
            class="h-2 w-2 shrink-0 rounded-full"
            :class="{
              'bg-amber-500 animate-pulse': draftSaveStatus === 'saving' || draftSaveStatus === 'unsaved',
              'bg-rose-500': draftSaveStatus === 'error',
              'bg-emerald-500': draftSaveStatus === 'saved',
            }"
            aria-hidden="true"
          ></span>
          <span class="truncate font-medium" v-if="draftSaveStatus === 'saving'">Saving draft…</span>
          <span class="truncate font-medium" v-else-if="draftSaveStatus === 'unsaved'">Unsaved changes</span>
          <span class="truncate font-medium text-rose-600 dark:text-rose-400" v-else-if="draftSaveStatus === 'error'">Save failed</span>
          <span class="truncate font-medium" v-else>Draft saved</span>
        </div>
        <button
          type="button"
          class="shrink-0 rounded-lg px-2 py-1 text-xs font-semibold text-rose-600 transition hover:bg-rose-50 dark:text-rose-400 dark:hover:bg-rose-950/40"
          @click="deleteActiveDraft"
        >Discard</button>
      </div>

      <div v-if="draftError" class="mb-3 flex flex-wrap items-center justify-between gap-2 rounded-2xl border border-rose-200 bg-rose-50 p-3 text-xs text-rose-800 dark:border-rose-900 dark:bg-rose-950/50 dark:text-rose-200" role="alert">
        <span>{{ draftError }}</span>
        <button type="button" class="rounded-lg px-2 py-1 font-semibold underline" @click="retryDraftSave">Try again</button>
      </div>

      <!-- Error Alert -->
      <div v-if="formError" class="mb-3 flex items-start gap-2.5 rounded-2xl border border-rose-200 bg-rose-50 p-3.5 text-rose-800 dark:border-rose-900 dark:bg-rose-950/50 dark:text-rose-200" role="alert">
        <svg class="mt-0.5 h-4 w-4 shrink-0 text-rose-600 dark:text-rose-400" fill="currentColor" viewBox="0 0 20 20">
          <path fill-rule="evenodd" d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zm-7 4a1 1 0 11-2 0 1 1 0 012 0zm-1-9a1 1 0 00-1 1v4a1 1 0 102 0V6a1 1 0 00-1-1z" clip-rule="evenodd" />
        </svg>
        <div class="text-xs font-semibold leading-5">{{ formError }}</div>
      </div>

      <!-- Live Completion-Aware Progress Stepper -->
      <nav class="mb-4" aria-label="Request sections">
        <ol class="grid grid-cols-3 gap-2">
          <li>
            <a
              href="#pickup-details"
              @click="activeSectionStep = 1"
              class="flex min-h-11 items-center gap-1.5 rounded-2xl border px-2.5 py-2 text-[11px] font-semibold transition"
              :class="isPickupStepComplete
                ? 'border-emerald-300 bg-emerald-50/90 text-emerald-900 dark:border-emerald-800 dark:bg-emerald-950/45 dark:text-emerald-200'
                : activeSectionStep === 1
                  ? 'border-emerald-500 bg-white text-emerald-950 ring-2 ring-emerald-500/20 dark:border-emerald-600 dark:bg-slate-900 dark:text-emerald-100'
                  : 'border-slate-200 bg-white text-slate-600 dark:border-slate-800 dark:bg-slate-900 dark:text-slate-300'"
            >
              <span
                class="flex h-5 w-5 shrink-0 items-center justify-center rounded-full text-[10px] font-bold"
                :class="isPickupStepComplete
                  ? 'bg-emerald-600 text-white dark:bg-emerald-500 dark:text-emerald-950'
                  : activeSectionStep === 1
                    ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300'
                    : 'bg-slate-100 text-slate-500 dark:bg-slate-800 dark:text-slate-400'"
              >
                <svg v-if="isPickupStepComplete" class="h-3 w-3" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                  <path fill-rule="evenodd" d="M16.704 4.153a.75.75 0 0 1 .143 1.052l-8 10.5a.75.75 0 0 1-1.127.075l-4.5-4.5a.75.75 0 0 1 1.06-1.06l3.894 3.893 7.48-9.817a.75.75 0 0 1 1.05-.143Z" clip-rule="evenodd" />
                </svg>
                <span v-else>1</span>
              </span>
              <span class="truncate">Pickup</span>
            </a>
          </li>
          <li>
            <a
              href="#destination-details"
              @click="activeSectionStep = 2"
              class="flex min-h-11 items-center gap-1.5 rounded-2xl border px-2.5 py-2 text-[11px] font-semibold transition"
              :class="isDropoffStepComplete
                ? 'border-emerald-300 bg-emerald-50/90 text-emerald-900 dark:border-emerald-800 dark:bg-emerald-950/45 dark:text-emerald-200'
                : activeSectionStep === 2
                  ? 'border-emerald-500 bg-white text-emerald-950 ring-2 ring-emerald-500/20 dark:border-emerald-600 dark:bg-slate-900 dark:text-emerald-100'
                  : 'border-slate-200 bg-white text-slate-600 dark:border-slate-800 dark:bg-slate-900 dark:text-slate-300'"
            >
              <span
                class="flex h-5 w-5 shrink-0 items-center justify-center rounded-full text-[10px] font-bold"
                :class="isDropoffStepComplete
                  ? 'bg-emerald-600 text-white dark:bg-emerald-500 dark:text-emerald-950'
                  : activeSectionStep === 2
                    ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300'
                    : 'bg-slate-100 text-slate-500 dark:bg-slate-800 dark:text-slate-400'"
              >
                <svg v-if="isDropoffStepComplete" class="h-3 w-3" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                  <path fill-rule="evenodd" d="M16.704 4.153a.75.75 0 0 1 .143 1.052l-8 10.5a.75.75 0 0 1-1.127.075l-4.5-4.5a.75.75 0 0 1 1.06-1.06l3.894 3.893 7.48-9.817a.75.75 0 0 1 1.05-.143Z" clip-rule="evenodd" />
                </svg>
                <span v-else>2</span>
              </span>
              <span class="truncate">Drop-off</span>
            </a>
          </li>
          <li>
            <a
              href="#delivery-options"
              @click="activeSectionStep = 3"
              class="flex min-h-11 items-center gap-1.5 rounded-2xl border px-2.5 py-2 text-[11px] font-semibold transition"
              :class="isOptionsStepComplete
                ? 'border-emerald-300 bg-emerald-50/90 text-emerald-900 dark:border-emerald-800 dark:bg-emerald-950/45 dark:text-emerald-200'
                : activeSectionStep === 3
                  ? 'border-emerald-500 bg-white text-emerald-950 ring-2 ring-emerald-500/20 dark:border-emerald-600 dark:bg-slate-900 dark:text-emerald-100'
                  : 'border-slate-200 bg-white text-slate-600 dark:border-slate-800 dark:bg-slate-900 dark:text-slate-300'"
            >
              <span
                class="flex h-5 w-5 shrink-0 items-center justify-center rounded-full text-[10px] font-bold"
                :class="isOptionsStepComplete
                  ? 'bg-emerald-600 text-white dark:bg-emerald-500 dark:text-emerald-950'
                  : activeSectionStep === 3
                    ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300'
                    : 'bg-slate-100 text-slate-500 dark:bg-slate-800 dark:text-slate-400'"
              >
                <svg v-if="isOptionsStepComplete" class="h-3 w-3" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                  <path fill-rule="evenodd" d="M16.704 4.153a.75.75 0 0 1 .143 1.052l-8 10.5a.75.75 0 0 1-1.127.075l-4.5-4.5a.75.75 0 0 1 1.06-1.06l3.894 3.893 7.48-9.817a.75.75 0 0 1 1.05-.143Z" clip-rule="evenodd" />
                </svg>
                <span v-else>3</span>
              </span>
              <span class="truncate">Options</span>
            </a>
          </li>
        </ol>
      </nav>

      <div class="grid min-w-0 items-start gap-4 lg:grid-cols-[minmax(0,1.55fr)_minmax(18rem,0.8fr)]">
        <div class="min-w-0 space-y-4">
      <!-- Section 1: Pickup Location & Package Info -->
      <section
        id="pickup-details"
        @focusin="activeSectionStep = 1"
        class="scroll-mt-24 min-w-0 space-y-4 rounded-3xl border border-slate-200/90 bg-white p-4 shadow-sm dark:border-slate-800 dark:bg-slate-900 sm:p-5"
      >
        <div class="flex items-center justify-between gap-2 border-b border-slate-100 pb-3 dark:border-slate-800">
          <div class="flex items-center gap-2.5">
            <span
              class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full text-xs font-bold"
              :class="isPickupStepComplete
                ? 'bg-emerald-600 text-white dark:bg-emerald-500 dark:text-emerald-950'
                : 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300'"
            >
              <svg v-if="isPickupStepComplete" class="h-3.5 w-3.5" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                <path fill-rule="evenodd" d="M16.704 4.153a.75.75 0 0 1 .143 1.052l-8 10.5a.75.75 0 0 1-1.127.075l-4.5-4.5a.75.75 0 0 1 1.06-1.06l3.894 3.893 7.48-9.817a.75.75 0 0 1 1.05-.143Z" clip-rule="evenodd" />
              </svg>
              <span v-else>1</span>
            </span>
            <h2 class="text-sm font-bold text-slate-950 dark:text-white">Pickup &amp; package</h2>
          </div>
          <span class="text-[11px] font-semibold uppercase tracking-wider text-slate-400 dark:text-slate-500">Step 1</span>
        </div>

        <div class="grid min-w-0 gap-3 sm:grid-cols-[minmax(0,1.15fr)_minmax(14rem,0.85fr)]">
        <!-- Registered Pickup Location Selector -->
        <div class="min-w-0">
          <label class="mb-1.5 block text-xs font-semibold text-slate-700 dark:text-slate-300">Pickup shop or depot *</label>
          <select
            v-model="form.depot_id"
            class="block min-h-[48px] w-full min-w-0 max-w-full truncate rounded-xl border border-slate-200 bg-slate-50/70 px-3.5 py-3 text-sm font-medium text-slate-900 transition focus:border-emerald-600 focus:bg-white focus:outline-none focus:ring-2 focus:ring-emerald-600/20 dark:border-slate-700 dark:bg-slate-800/80 dark:text-slate-100 dark:focus:bg-slate-800"
          >
            <option v-for="location in pickupLocations" :key="location.id" :value="location.id">
              {{ location.name }} — {{ location.address_text || 'Address not provided' }}
            </option>
          </select>
          <div v-if="fieldErrors.depot_id" class="mt-1 text-xs text-rose-600 dark:text-rose-400">{{ fieldErrors.depot_id[0] }}</div>
          <div v-if="!pickupLocations.length" class="mt-2 text-xs font-medium text-rose-700 dark:text-rose-300" role="alert">
            No registered pickup location has verified coordinates yet. Please contact support.
          </div>
        </div>

        <div v-if="pickupLocationCoordinates" class="min-w-0 rounded-2xl border border-slate-200/80 bg-slate-50/80 p-2.5 dark:border-slate-700/80 dark:bg-slate-800/60">
          <div class="mb-2 flex items-center justify-between gap-2">
            <div class="min-w-0">
              <div class="text-xs font-semibold text-slate-800 dark:text-slate-100">Pickup point map</div>
              <div class="truncate text-[11px] text-slate-500 dark:text-slate-400">{{ selectedPickupLocation?.name }}</div>
            </div>
            <span class="shrink-0 rounded-full bg-emerald-100 px-2 py-0.5 text-[10px] font-semibold text-emerald-800 dark:bg-emerald-950/70 dark:text-emerald-300">
              Verified pin
            </span>
          </div>
          <LocationPicker
            :model-value="pickupLocationCoordinates"
            :center="pickupLocationCoordinates"
            readonly
            compact
          />
        </div>
        </div>

        <div class="grid gap-3 sm:grid-cols-2">
        <!-- Waybill Number -->
        <div>
          <label class="mb-1.5 block text-xs font-semibold text-slate-700 dark:text-slate-300">Tracking / Waybill Number *</label>
          <input
            v-model="form.waybill_number"
            type="text"
            placeholder="Enter number from your shopping app"
            maxlength="50"
            required
            :aria-invalid="Boolean(fieldErrors.waybill_number)"
            :aria-describedby="fieldErrors.waybill_number ? 'waybill-number-error' : 'waybill-number-help'"
            class="min-h-[48px] w-full rounded-xl border border-slate-200 bg-slate-50/70 px-3.5 py-3 text-sm text-slate-900 transition focus:border-emerald-600 focus:bg-white focus:outline-none focus:ring-2 focus:ring-emerald-600/20 dark:border-slate-700 dark:bg-slate-800/80 dark:text-slate-100 dark:focus:bg-slate-800"
          />
          <div v-if="fieldErrors.waybill_number" id="waybill-number-error" class="mt-1 text-xs text-rose-600 dark:text-rose-400" role="alert">
            {{ fieldErrors.waybill_number[0] }}
          </div>
          <div v-else id="waybill-number-help" class="mt-1 text-[11px] text-slate-500 dark:text-slate-400">
            Find it in your order or tracking details.
          </div>
        </div>

        <!-- Goods Description -->
        <div>
          <label class="mb-1.5 block text-xs font-semibold text-slate-700 dark:text-slate-300">Package Description *</label>
          <input
            v-model="form.goods_description"
            type="text"
            placeholder="e.g. 2 bags of clothing, shoe carton"
            class="min-h-[48px] w-full rounded-xl border border-slate-200 bg-slate-50/70 px-3.5 py-3 text-sm text-slate-900 transition focus:border-emerald-600 focus:bg-white focus:outline-none focus:ring-2 focus:ring-emerald-600/20 dark:border-slate-700 dark:bg-slate-800/80 dark:text-slate-100 dark:focus:bg-slate-800"
          />
          <div v-if="fieldErrors.goods_description" class="mt-1 text-xs text-rose-600 dark:text-rose-400">{{ fieldErrors.goods_description[0] }}</div>
        </div>
        </div>

        <!-- Special Collector Note -->
        <div>
          <label class="mb-1.5 block text-xs font-semibold text-slate-700 dark:text-slate-300">Note for Depot Clerk / Rider <span class="font-normal text-slate-400">(optional)</span></label>
          <input
            v-model="form.collector_note"
            type="text"
            placeholder="e.g. Ask for Mallam Shehu at the loading bay"
            class="min-h-[48px] w-full rounded-xl border border-slate-200 bg-slate-50/70 px-3.5 py-3 text-sm text-slate-900 transition focus:border-emerald-600 focus:bg-white focus:outline-none focus:ring-2 focus:ring-emerald-600/20 dark:border-slate-700 dark:bg-slate-800/80 dark:text-slate-100 dark:focus:bg-slate-800"
          />
        </div>

        <label
          class="flex min-h-12 cursor-pointer items-start gap-2.5 rounded-2xl border p-3 transition-colors"
          :class="isPickupReady
            ? 'border-emerald-300 bg-emerald-50/75 dark:border-emerald-800 dark:bg-emerald-950/35'
            : 'border-slate-200 bg-slate-50/80 dark:border-slate-700 dark:bg-slate-800/80'"
        >
          <input
            v-model="isPickupReady"
            type="checkbox"
            class="mt-0.5 h-4 w-4 shrink-0 rounded border-slate-300 text-emerald-700 focus:ring-emerald-600 dark:border-slate-600 dark:bg-slate-900"
          />
          <span class="min-w-0">
            <span class="block text-xs font-semibold leading-4 text-slate-900 dark:text-slate-100">I confirm the order is at this pickup point and ready.</span>
            <span class="mt-0.5 block text-[11px] leading-4 text-slate-500 dark:text-slate-400">The rider will verify it before collection.</span>
          </span>
        </label>
        <div v-if="fieldErrors.pickup_ready" class="text-xs text-rose-600 dark:text-rose-400" role="alert">
          {{ fieldErrors.pickup_ready[0] }}
        </div>
      </section>

      <!-- Section 2: Drop-Off Destination -->
      <section
        id="destination-details"
        @focusin="activeSectionStep = 2"
        class="scroll-mt-24 space-y-4 rounded-3xl border border-slate-200/90 bg-white p-4 shadow-sm dark:border-slate-800 dark:bg-slate-900 sm:p-5"
      >
        <div class="flex items-center justify-between gap-2 border-b border-slate-100 pb-3 dark:border-slate-800">
          <div class="flex items-center gap-2.5">
            <span
              class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full text-xs font-bold"
              :class="isDropoffStepComplete
                ? 'bg-emerald-600 text-white dark:bg-emerald-500 dark:text-emerald-950'
                : 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300'"
            >
              <svg v-if="isDropoffStepComplete" class="h-3.5 w-3.5" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                <path fill-rule="evenodd" d="M16.704 4.153a.75.75 0 0 1 .143 1.052l-8 10.5a.75.75 0 0 1-1.127.075l-4.5-4.5a.75.75 0 0 1 1.06-1.06l3.894 3.893 7.48-9.817a.75.75 0 0 1 1.05-.143Z" clip-rule="evenodd" />
              </svg>
              <span v-else>2</span>
            </span>
            <h2 class="text-sm font-bold text-slate-950 dark:text-white">Drop-off destination</h2>
          </div>
          <span class="text-[11px] font-semibold uppercase tracking-wider text-slate-400 dark:text-slate-500">Step 2</span>
        </div>

        <div>
          <label class="mb-1.5 block text-xs font-semibold text-slate-700 dark:text-slate-300">Nearby Landmark *</label>
          <input
            v-model="form.dropoff_landmark"
            type="text"
            placeholder="e.g. Opposite Central Mosque, Near Total Station"
            class="min-h-[48px] w-full rounded-xl border border-slate-200 bg-slate-50/70 px-3.5 py-3 text-sm text-slate-900 transition focus:border-emerald-600 focus:bg-white focus:outline-none focus:ring-2 focus:ring-emerald-600/20 dark:border-slate-700 dark:bg-slate-800/80 dark:text-slate-100 dark:focus:bg-slate-800"
          />
          <div v-if="fieldErrors.dropoff_landmark" class="mt-1 text-xs text-rose-600 dark:text-rose-400">{{ fieldErrors.dropoff_landmark[0] }}</div>
        </div>

        <div>
          <label class="mb-2 block text-xs font-semibold text-slate-700 dark:text-slate-300">Delivery location pin *</label>
          <LocationPicker
            v-model="dropoffLocation"
            v-model:confirmed="isDropoffConfirmed"
            v-model:address="form.dropoff_address"
            :center="pickupLocationCoordinates"
            address-search
            compact-actions
          />
          <div class="mt-2 text-[11px] leading-relaxed text-slate-500 dark:text-slate-400">
            A confirmed map pin is enough for delivery; the street address is optional.
          </div>
          <div v-if="fieldErrors.dropoff_address" class="mt-1 text-xs text-rose-600 dark:text-rose-400">{{ fieldErrors.dropoff_address[0] }}</div>
          <div v-if="fieldErrors.dropoff_location" class="mt-1 text-xs text-rose-600 dark:text-rose-400" role="alert">
            {{ fieldErrors.dropoff_location[0] }}
          </div>
        </div>

        <!-- Receiver Name & Phone -->
        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
          <div>
            <label class="mb-1.5 block text-xs font-semibold text-slate-700 dark:text-slate-300">Receiver Name *</label>
            <input
              v-model="form.receiver_name"
              type="text"
              class="min-h-[48px] w-full rounded-xl border border-slate-200 bg-slate-50/70 px-3.5 py-3 text-sm text-slate-900 transition focus:border-emerald-600 focus:bg-white focus:outline-none focus:ring-2 focus:ring-emerald-600/20 dark:border-slate-700 dark:bg-slate-800/80 dark:text-slate-100 dark:focus:bg-slate-800"
            />
            <div v-if="fieldErrors.receiver_name" class="mt-1 text-xs text-rose-600 dark:text-rose-400">{{ fieldErrors.receiver_name[0] }}</div>
          </div>
          <div>
            <label class="mb-1.5 block text-xs font-semibold text-slate-700 dark:text-slate-300">Receiver Phone *</label>
            <input
              v-model="form.receiver_phone"
              type="tel"
              placeholder="+23480..."
              class="min-h-[48px] w-full rounded-xl border border-slate-200 bg-slate-50/70 px-3.5 py-3 text-sm text-slate-900 transition focus:border-emerald-600 focus:bg-white focus:outline-none focus:ring-2 focus:ring-emerald-600/20 dark:border-slate-700 dark:bg-slate-800/80 dark:text-slate-100 dark:focus:bg-slate-800"
            />
            <div v-if="fieldErrors.receiver_phone" class="mt-1 text-xs text-rose-600 dark:text-rose-400">{{ fieldErrors.receiver_phone[0] }}</div>
          </div>
        </div>
      </section>

        </div>
        <aside class="space-y-4 lg:sticky lg:top-24">
      <!-- Section 3: Speed & Size Options -->
      <section
        id="delivery-options"
        @focusin="activeSectionStep = 3"
        class="scroll-mt-24 space-y-4 rounded-3xl border border-slate-200/90 bg-white p-4 shadow-sm dark:border-slate-800 dark:bg-slate-900 sm:p-5"
      >
        <div class="flex items-center justify-between gap-2 border-b border-slate-100 pb-3 dark:border-slate-800">
          <div class="flex items-center gap-2.5">
            <span
              class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full text-xs font-bold"
              :class="isOptionsStepComplete
                ? 'bg-emerald-600 text-white dark:bg-emerald-500 dark:text-emerald-950'
                : 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300'"
            >
              <svg v-if="isOptionsStepComplete" class="h-3.5 w-3.5" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                <path fill-rule="evenodd" d="M16.704 4.153a.75.75 0 0 1 .143 1.052l-8 10.5a.75.75 0 0 1-1.127.075l-4.5-4.5a.75.75 0 0 1 1.06-1.06l3.894 3.893 7.48-9.817a.75.75 0 0 1 1.05-.143Z" clip-rule="evenodd" />
              </svg>
              <span v-else>3</span>
            </span>
            <h2 class="text-sm font-bold text-slate-950 dark:text-white">Delivery options</h2>
          </div>
          <span class="text-[11px] font-semibold uppercase tracking-wider text-slate-400 dark:text-slate-500">Step 3</span>
        </div>

        <div>
          <h3 class="mb-2 text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">Delivery speed</h3>
          <div class="grid grid-cols-2 gap-2.5">
            <button
              v-for="tier in jobsStore.speedTiers"
              :key="tier.id"
              type="button"
              :aria-pressed="form.speed_tier_id === tier.id"
              @click="form.speed_tier_id = tier.id; activeSectionStep = 3"
              :class="[
                'relative flex min-h-14 w-full flex-col justify-center rounded-2xl border px-3 py-2.5 pr-9 text-left text-sm transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-600 focus-visible:ring-offset-2 dark:focus-visible:ring-offset-slate-900',
                form.speed_tier_id === tier.id
                  ? 'border-emerald-600 bg-emerald-50 text-emerald-950 font-semibold ring-2 ring-emerald-600/80 dark:bg-emerald-950/50 dark:text-emerald-100'
                  : 'border-slate-200 bg-slate-50/50 text-slate-700 hover:border-slate-300 dark:border-slate-700 dark:bg-slate-800/80 dark:text-slate-200 dark:hover:border-slate-600'
              ]"
            >
              <span class="font-semibold capitalize">{{ tier.name }}</span>
              <span class="mt-0.5 text-[11px] text-slate-500 dark:text-slate-400">{{ speedTierSummary(tier) }}</span>
              <span
                v-if="form.speed_tier_id === tier.id"
                class="absolute right-2.5 top-2.5 flex h-5 w-5 items-center justify-center rounded-full bg-emerald-600 text-white"
                aria-hidden="true"
              >
                <svg viewBox="0 0 20 20" fill="none" class="h-3.5 w-3.5">
                  <path d="m5 10 3.2 3.2L15 6.5" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
                </svg>
              </span>
            </button>
          </div>
        </div>

        <div>
          <h3 class="mb-2 text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">Package size</h3>
          <div class="grid grid-cols-2 gap-2.5">
            <button
              v-for="tier in jobsStore.sizeTiers"
              :key="tier.id"
              type="button"
              :aria-pressed="form.size_tier_id === tier.id"
              @click="form.size_tier_id = tier.id; activeSectionStep = 3"
              :class="[
                'relative flex min-h-24 w-full flex-col justify-center rounded-2xl border px-3 py-2.5 pr-9 text-left transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-600 focus-visible:ring-offset-2 dark:focus-visible:ring-offset-slate-900',
                form.size_tier_id === tier.id
                  ? 'border-emerald-600 bg-emerald-50 text-emerald-950 font-semibold ring-2 ring-emerald-600/80 dark:bg-emerald-950/50 dark:text-emerald-100'
                  : 'border-slate-200 bg-slate-50/50 text-slate-700 hover:border-slate-300 dark:border-slate-700 dark:bg-slate-800/80 dark:text-slate-200 dark:hover:border-slate-600'
              ]"
            >
              <span class="text-sm font-semibold capitalize">{{ tier.name }}</span>
              <span class="mt-0.5 line-clamp-2 text-[11px] leading-4 text-slate-500 dark:text-slate-400">{{ tier.description || 'Package option' }}</span>
              <span class="mt-1.5 text-[11px] font-semibold text-slate-700 dark:text-slate-300">
                {{ tier.max_weight_kg != null ? `Up to ${tier.max_weight_kg} kg` : 'Weight limit not set' }}
              </span>
              <span
                v-if="form.size_tier_id === tier.id"
                class="absolute right-2.5 top-2.5 flex h-5 w-5 items-center justify-center rounded-full bg-emerald-600 text-white"
                aria-hidden="true"
              >
                <svg viewBox="0 0 20 20" fill="none" class="h-3.5 w-3.5">
                  <path d="m5 10 3.2 3.2L15 6.5" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
                </svg>
              </span>
            </button>
          </div>
        </div>

      </section>

      <section class="overflow-hidden rounded-3xl border border-slate-200/90 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900" aria-labelledby="quote-heading">
        <div class="space-y-4 p-4 sm:p-5">
          <div class="flex items-start justify-between gap-3">
            <div>
              <h2 id="quote-heading" class="text-sm font-bold text-slate-950 dark:text-white">Delivery estimate</h2>
              <div class="mt-0.5 text-xs text-slate-500 dark:text-slate-400">Calculated from your route &amp; package tier</div>
            </div>
            <span
              class="shrink-0 rounded-full px-2.5 py-1 text-[10px] font-bold"
              :class="currentQuote ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-300' : 'bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-300'"
            >{{ currentQuote ? 'Quote ready' : 'Live quote' }}</span>
          </div>

          <div v-if="isQuoteLoading" class="flex items-center gap-3 rounded-2xl border border-emerald-100 bg-emerald-50/70 p-3 dark:border-emerald-900/60 dark:bg-emerald-950/30" role="status" aria-live="polite">
            <span class="h-2.5 w-2.5 shrink-0 animate-pulse rounded-full bg-emerald-600 dark:bg-emerald-400"></span>
            <div class="text-xs font-medium text-emerald-900 dark:text-emerald-200">Updating your quote…</div>
          </div>
          <div v-else-if="quoteError" class="flex items-start gap-2.5 rounded-2xl border border-rose-200 bg-rose-50 p-3 text-xs text-rose-800 dark:border-rose-900 dark:bg-rose-950/40 dark:text-rose-200" role="alert">
            <svg class="mt-0.5 h-4 w-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v4m0 4h.01M10.3 3.9 1.8 18.6A1.6 1.6 0 0 0 3.2 21h17.6a1.6 1.6 0 0 0 1.4-2.4L13.7 3.9a2 2 0 0 0-3.4 0Z" />
            </svg>
            <div class="min-w-0 break-words leading-5">{{ quoteError }}</div>
          </div>
          <div v-else-if="!currentQuote" class="flex items-start gap-3 rounded-2xl border border-slate-200/80 bg-slate-50/80 p-3.5 dark:border-slate-700/80 dark:bg-slate-800/70" role="status">
            <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-xl bg-white text-emerald-700 ring-1 ring-slate-200 dark:bg-slate-900 dark:text-emerald-300 dark:ring-slate-700" aria-hidden="true">
              <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M12 21s7-5.2 7-11a7 7 0 1 0-14 0c0 5.8 7 11 7 11Z" />
                <circle cx="12" cy="10" r="2.2" stroke-width="1.8" />
              </svg>
            </span>
            <div>
              <div class="text-xs font-semibold text-slate-800 dark:text-slate-100">Your price will appear here</div>
              <div class="mt-0.5 text-[11px] leading-5 text-slate-600 dark:text-slate-300">Confirm your delivery pin above to calculate the live fee.</div>
            </div>
          </div>

          <template v-if="currentQuote">
            <div class="flex items-center justify-between gap-3 rounded-2xl bg-slate-50 px-3.5 py-2.5 dark:bg-slate-800/70">
              <div>
                <div class="text-[10px] font-bold uppercase tracking-wider text-slate-400 dark:text-slate-500">Estimated distance</div>
                <div class="mt-0.5 text-xs text-slate-600 dark:text-slate-300">Pickup to drop-off</div>
              </div>
              <span class="shrink-0 text-base font-bold tabular-nums text-slate-900 dark:text-slate-100">{{ currentQuote.distance_km }} km</span>
            </div>

            <div class="space-y-2">
              <div class="text-[10px] font-bold uppercase tracking-[0.12em] text-slate-400 dark:text-slate-500">Price breakdown</div>
              <div class="space-y-2">
                <div v-for="line in currentQuote.lines" :key="line.type" class="flex gap-2 text-xs">
                  <span class="min-w-0 text-slate-600 dark:text-slate-300">{{ line.label }}</span>
                  <span aria-hidden="true" class="min-w-4 flex-1 self-center border-b border-dotted border-slate-300 dark:border-slate-600"></span>
                  <span class="shrink-0 self-center font-semibold tabular-nums text-slate-900 dark:text-slate-100">{{ jobsStore.formatKoboToNaira(line.amount_kobo) }}</span>
                </div>
              </div>
            </div>

            <div class="flex items-center justify-between gap-3 rounded-2xl bg-gradient-to-r from-[#064E3B] to-[#04382B] px-4 py-3 text-white shadow-sm">
              <span class="text-xs font-semibold text-emerald-100">Total delivery fee</span>
              <span class="shrink-0 font-mono text-xl font-black tabular-nums tracking-tight">{{ formattedTotal }}</span>
            </div>
          </template>
        </div>
      </section>

      <div class="flex justify-end">
        <button
          type="submit"
          :disabled="isSubmitting || !hasApprovedKyc || !activeDraftId"
          class="hidden min-h-12 items-center justify-center gap-2 rounded-2xl bg-emerald-700 px-6 py-3 text-sm font-bold text-white shadow-sm transition hover:bg-emerald-800 active:bg-emerald-900 disabled:cursor-not-allowed disabled:opacity-60 lg:inline-flex"
        >
          <span>{{ isSubmitting ? 'Submitting…' : 'Request pickup' }}</span>
          <svg v-if="!isSubmitting" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 12h14m-7-7l7 7-7 7" />
          </svg>
        </button>
      </div>
        </aside>
      </div>

      <!-- Sticky Bottom Action Bar -->
      <div class="fixed bottom-0 left-0 right-0 z-30 border-t border-slate-200/90 bg-white/95 px-4 pt-2.5 pb-[calc(.75rem+var(--sab))] shadow-lg backdrop-blur-md dark:border-slate-800 dark:bg-slate-900/95 lg:hidden" data-hide-when-keyboard>
        <div class="mx-auto flex max-w-6xl items-center justify-between gap-3">
          <div class="min-w-0">
            <div class="text-[10px] font-bold uppercase tracking-wider text-slate-400 dark:text-slate-500">Total to pay</div>
            <div class="font-mono text-lg font-black leading-tight text-slate-950 dark:text-white">{{ formattedTotal }}</div>
            <div class="truncate text-[10px] text-slate-500 dark:text-slate-400">
              {{ currentQuote ? `${currentQuote.distance_km} km route` : 'Pin drop-off for live quote' }}
            </div>
          </div>

          <button
            type="submit"
            :disabled="isSubmitting || !hasApprovedKyc || !activeDraftId"
            class="inline-flex min-h-12 shrink-0 items-center justify-center gap-2 rounded-2xl bg-emerald-700 px-5 py-2.5 text-sm font-bold text-white shadow-sm transition hover:bg-emerald-800 active:scale-[0.98] disabled:cursor-not-allowed disabled:opacity-60"
          >
            <template v-if="!isSubmitting">
              <span>Request pickup</span>
              <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 12h14m-7-7l7 7-7 7" />
              </svg>
            </template>
            <span v-else class="flex items-center space-x-2">
              <svg class="h-5 w-5 animate-spin text-white" fill="none" viewBox="0 0 24 24">
                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
              </svg>
              <span>Submitting...</span>
            </span>
          </button>
        </div>
      </div>
    </form>
  </div>
</template>
