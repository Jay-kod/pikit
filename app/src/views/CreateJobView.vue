<script setup>
import { ref, reactive, computed, onMounted, watch } from 'vue';
import { useRouter } from 'vue-router';
import { useJobsStore } from '../stores/jobs';
import { useAuthStore } from '../stores/auth';
import LoadingState from '../components/common/LoadingState.vue';
import ErrorState from '../components/common/ErrorState.vue';

const router = useRouter();
const jobsStore = useJobsStore();
const authStore = useAuthStore();

const isSubmitting = ref(false);
const formError = ref(null);
const fieldErrors = ref({});

const form = reactive({
  depot_id: null,
  waybill_number: '',
  goods_description: '',
  collector_name: authStore.user?.name || '',
  collector_phone: authStore.user?.phone || '',
  collector_note: '',
  dropoff_address: '',
  dropoff_landmark: '',
  dropoff_lat: 8.8471, // Keffi central latitude default
  dropoff_lng: 7.8731, // Keffi central longitude default
  receiver_name: authStore.user?.name || '',
  receiver_phone: authStore.user?.phone || '',
  speed_tier_id: null,
  size_tier_id: null,
});

onMounted(async () => {
  try {
    await jobsStore.loadReferenceData();
    if (jobsStore.depots.length > 0) {
      form.depot_id = jobsStore.depots[0].id;
    }
    if (jobsStore.speedTiers.length > 0) {
      form.speed_tier_id = jobsStore.speedTiers[0].id;
    }
    if (jobsStore.sizeTiers.length > 0) {
      form.size_tier_id = jobsStore.sizeTiers[0].id;
    }
    updateQuote();
  } catch (err) {
    formError.value = err.message || 'Could not load delivery options.';
  }
});

// Watch inputs to auto-refresh quote
watch(
  () => [form.depot_id, form.speed_tier_id, form.size_tier_id, form.dropoff_lat, form.dropoff_lng],
  () => {
    updateQuote();
  }
);

let quoteTimeout = null;
function updateQuote() {
  if (!form.depot_id || !form.speed_tier_id || !form.size_tier_id) return;

  clearTimeout(quoteTimeout);
  quoteTimeout = setTimeout(async () => {
    try {
      await jobsStore.calculateQuote({
        depot_id: form.depot_id,
        dropoff_lat: form.dropoff_lat,
        dropoff_lng: form.dropoff_lng,
        speed_tier_id: form.speed_tier_id,
        size_tier_id: form.size_tier_id,
      });
    } catch {
      // Ignored for live preview
    }
  }, 300);
}

const currentQuote = computed(() => jobsStore.currentQuote);

const formattedTotal = computed(() => {
  if (currentQuote.value?.total_kobo) {
    return jobsStore.formatKoboToNaira(currentQuote.value.total_kobo);
  }
  return 'Calculating...';
});

async function handleSubmit() {
  formError.value = null;
  fieldErrors.value = {};

  if (!form.depot_id) {
    fieldErrors.value.depot_id = ['Please select a pickup depot.'];
    return;
  }
  if (!form.goods_description) {
    fieldErrors.value.goods_description = ['Please describe the items to collect.'];
    return;
  }
  if (!form.dropoff_address) {
    fieldErrors.value.dropoff_address = ['Please enter a drop-off address in Keffi.'];
    return;
  }
  if (!form.receiver_phone) {
    fieldErrors.value.receiver_phone = ['Receiver phone number is required.'];
    return;
  }

  isSubmitting.value = true;

  try {
    const res = await jobsStore.createJob(form);
    const createdJob = res.job;
    // Navigate directly to job details / payment screen
    router.push({ name: 'job-detail', params: { id: createdJob.id } });
  } catch (err) {
    formError.value = err.message || 'Failed to submit delivery request.';
    if (err.errors) {
      fieldErrors.value = err.errors;
    }
  } finally {
    isSubmitting.value = false;
  }
}
</script>

<template>
  <div class="min-h-screen bg-slate-50 pb-28">
    <!-- Header -->
    <header class="sticky top-0 z-20 bg-white border-b border-slate-200 px-4 py-3.5 flex items-center justify-between">
      <div class="flex items-center space-x-3">
        <button
          @click="router.back()"
          class="p-2 -ml-2 text-slate-600 hover:text-slate-900 rounded-lg active:bg-slate-100 min-h-[48px] min-w-[48px] flex items-center justify-center"
          aria-label="Back"
        >
          <svg class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7" />
          </svg>
        </button>
        <h1 class="text-lg font-bold text-slate-900">Request Waybill Pickup</h1>
      </div>
    </header>

    <!-- Loading Reference Data -->
    <div v-if="jobsStore.isLoading && !jobsStore.hasReferenceData" class="p-6">
      <LoadingState message="Loading Keffi depots and delivery options..." />
    </div>

    <!-- Main Form -->
    <form v-else @submit.prevent="handleSubmit" class="p-4 space-y-6 max-w-lg mx-auto">
      <!-- Error Alert -->
      <div v-if="formError" class="p-4 bg-rose-50 border border-rose-200 rounded-xl flex items-start space-x-3 text-rose-800">
        <svg class="w-5 h-5 text-rose-600 mt-0.5 flex-shrink-0" fill="currentColor" viewBox="0 0 20 20">
          <path fill-rule="evenodd" d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zm-7 4a1 1 0 11-2 0 1 1 0 012 0zm-1-9a1 1 0 00-1 1v4a1 1 0 102 0V6a1 1 0 00-1-1z" clip-rule="evenodd" />
        </svg>
        <div class="text-sm font-medium">{{ formError }}</div>
      </div>

      <!-- Section 1: Depot & Waybill -->
      <section class="bg-white p-4 rounded-2xl border border-slate-200 space-y-4 shadow-sm">
        <div class="flex items-center space-x-2 text-emerald-800 font-semibold border-b border-slate-100 pb-2">
          <span class="w-6 h-6 rounded-full bg-emerald-100 text-emerald-800 flex items-center justify-center text-xs font-bold">1</span>
          <h2>Depot & Package Info</h2>
        </div>

        <!-- Depot Selector -->
        <div>
          <label class="block text-sm font-medium text-slate-700 mb-1">Pickup Depot / Motor Park *</label>
          <select
            v-model="form.depot_id"
            class="w-full px-3.5 py-3 rounded-xl border border-slate-300 bg-white text-slate-900 focus:outline-none focus:ring-2 focus:ring-emerald-600 focus:border-transparent min-h-[48px]"
          >
            <option v-for="depot in jobsStore.depots" :key="depot.id" :value="depot.id">
              {{ depot.name }} ({{ depot.address }})
            </option>
          </select>
          <p v-if="fieldErrors.depot_id" class="text-xs text-rose-600 mt-1">{{ fieldErrors.depot_id[0] }}</p>
        </div>

        <!-- Waybill Number -->
        <div>
          <label class="block text-sm font-medium text-slate-700 mb-1">Waybill Number (Optional)</label>
          <input
            v-model="form.waybill_number"
            type="text"
            placeholder="e.g. WB-54019"
            class="w-full px-3.5 py-3 rounded-xl border border-slate-300 bg-white text-slate-900 focus:outline-none focus:ring-2 focus:ring-emerald-600 focus:border-transparent min-h-[48px]"
          />
        </div>

        <!-- Goods Description -->
        <div>
          <label class="block text-sm font-medium text-slate-700 mb-1">Package Description *</label>
          <input
            v-model="form.goods_description"
            type="text"
            placeholder="e.g. 2 bags of clothing, shoe carton"
            class="w-full px-3.5 py-3 rounded-xl border border-slate-300 bg-white text-slate-900 focus:outline-none focus:ring-2 focus:ring-emerald-600 focus:border-transparent min-h-[48px]"
          />
          <p v-if="fieldErrors.goods_description" class="text-xs text-rose-600 mt-1">{{ fieldErrors.goods_description[0] }}</p>
        </div>

        <!-- Special Collector Note -->
        <div>
          <label class="block text-sm font-medium text-slate-700 mb-1">Note for Depot Clerk / Rider</label>
          <input
            v-model="form.collector_note"
            type="text"
            placeholder="e.g. Ask for Mallam Shehu at the Lagos loading bay"
            class="w-full px-3.5 py-3 rounded-xl border border-slate-300 bg-white text-slate-900 focus:outline-none focus:ring-2 focus:ring-emerald-600 focus:border-transparent min-h-[48px]"
          />
        </div>
      </section>

      <!-- Section 2: Drop-Off Destination -->
      <section class="bg-white p-4 rounded-2xl border border-slate-200 space-y-4 shadow-sm">
        <div class="flex items-center space-x-2 text-emerald-800 font-semibold border-b border-slate-100 pb-2">
          <span class="w-6 h-6 rounded-full bg-emerald-100 text-emerald-800 flex items-center justify-center text-xs font-bold">2</span>
          <h2>Drop-Off Destination (Keffi)</h2>
        </div>

        <!-- Address -->
        <div>
          <label class="block text-sm font-medium text-slate-700 mb-1">Delivery Address *</label>
          <input
            v-model="form.dropoff_address"
            type="text"
            placeholder="e.g. House 14, GRA High Court Road"
            class="w-full px-3.5 py-3 rounded-xl border border-slate-300 bg-white text-slate-900 focus:outline-none focus:ring-2 focus:ring-emerald-600 focus:border-transparent min-h-[48px]"
          />
          <p v-if="fieldErrors.dropoff_address" class="text-xs text-rose-600 mt-1">{{ fieldErrors.dropoff_address[0] }}</p>
        </div>

        <!-- Landmark -->
        <div>
          <label class="block text-sm font-medium text-slate-700 mb-1">Nearby Landmark (Recommended)</label>
          <input
            v-model="form.dropoff_landmark"
            type="text"
            placeholder="e.g. Opposite Central Mosque, Near Total Station"
            class="w-full px-3.5 py-3 rounded-xl border border-slate-300 bg-white text-slate-900 focus:outline-none focus:ring-2 focus:ring-emerald-600 focus:border-transparent min-h-[48px]"
          />
        </div>

        <!-- Receiver Name & Phone -->
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
          <div>
            <label class="block text-sm font-medium text-slate-700 mb-1">Receiver Name *</label>
            <input
              v-model="form.receiver_name"
              type="text"
              class="w-full px-3.5 py-3 rounded-xl border border-slate-300 bg-white text-slate-900 focus:outline-none focus:ring-2 focus:ring-emerald-600 focus:border-transparent min-h-[48px]"
            />
          </div>
          <div>
            <label class="block text-sm font-medium text-slate-700 mb-1">Receiver Phone *</label>
            <input
              v-model="form.receiver_phone"
              type="tel"
              placeholder="+23480..."
              class="w-full px-3.5 py-3 rounded-xl border border-slate-300 bg-white text-slate-900 focus:outline-none focus:ring-2 focus:ring-emerald-600 focus:border-transparent min-h-[48px]"
            />
            <p v-if="fieldErrors.receiver_phone" class="text-xs text-rose-600 mt-1">{{ fieldErrors.receiver_phone[0] }}</p>
          </div>
        </div>
      </section>

      <!-- Section 3: Speed & Size Options -->
      <section class="bg-white p-4 rounded-2xl border border-slate-200 space-y-4 shadow-sm">
        <div class="flex items-center space-x-2 text-emerald-800 font-semibold border-b border-slate-100 pb-2">
          <span class="w-6 h-6 rounded-full bg-emerald-100 text-emerald-800 flex items-center justify-center text-xs font-bold">3</span>
          <h2>Speed & Package Size</h2>
        </div>

        <!-- Speed Tier Selector -->
        <div>
          <label class="block text-sm font-medium text-slate-700 mb-2">Delivery Speed</label>
          <div class="grid grid-cols-2 gap-3">
            <button
              v-for="tier in jobsStore.speedTiers"
              :key="tier.id"
              type="button"
              @click="form.speed_tier_id = tier.id"
              :class="[
                'p-3.5 rounded-xl border text-left transition-all min-h-[48px]',
                form.speed_tier_id === tier.id
                  ? 'border-emerald-600 bg-emerald-50 text-emerald-950 font-semibold ring-2 ring-emerald-600'
                  : 'border-slate-200 bg-white text-slate-700 hover:border-slate-300'
              ]"
            >
              <div class="font-bold capitalize">{{ tier.name }}</div>
              <div class="text-xs text-slate-500 mt-0.5">{{ tier.description || 'Standard speed' }}</div>
            </button>
          </div>
        </div>

        <!-- Size Tier Selector -->
        <div>
          <label class="block text-sm font-medium text-slate-700 mb-2">Package Size</label>
          <div class="grid grid-cols-3 gap-2">
            <button
              v-for="tier in jobsStore.sizeTiers"
              :key="tier.id"
              type="button"
              @click="form.size_tier_id = tier.id"
              :class="[
                'p-3 rounded-xl border text-center transition-all min-h-[48px]',
                form.size_tier_id === tier.id
                  ? 'border-emerald-600 bg-emerald-50 text-emerald-950 font-semibold ring-2 ring-emerald-600'
                  : 'border-slate-200 bg-white text-slate-700 hover:border-slate-300'
              ]"
            >
              <div class="font-bold text-sm capitalize">{{ tier.name }}</div>
              <div class="text-xs text-slate-500 mt-0.5">Up to {{ tier.max_weight_kg || '10' }}kg</div>
            </button>
          </div>
        </div>
      </section>

      <!-- Section 4: Live Price Summary -->
      <section v-if="currentQuote" class="bg-emerald-900 text-white p-5 rounded-2xl shadow-md space-y-3">
        <div class="flex items-center justify-between border-b border-emerald-800 pb-2">
          <span class="text-emerald-200 text-sm font-medium">Estimated Distance</span>
          <span class="font-semibold">{{ currentQuote.distance_km }} km</span>
        </div>

        <!-- Price Lines -->
        <div class="space-y-1.5 text-xs text-emerald-200">
          <div v-for="line in currentQuote.lines" :key="line.type" class="flex justify-between">
            <span>{{ line.label }}</span>
            <span class="font-mono text-white">{{ jobsStore.formatKoboToNaira(line.amount_kobo) }}</span>
          </div>
        </div>

        <!-- Total Price -->
        <div class="pt-2 border-t border-emerald-800 flex items-center justify-between">
          <span class="text-sm font-medium text-emerald-100">Total Delivery Fee</span>
          <span class="text-2xl font-black text-white">{{ formattedTotal }}</span>
        </div>
      </section>

      <!-- Sticky Bottom Action Bar -->
      <div class="fixed bottom-0 left-0 right-0 p-4 bg-white border-t border-slate-200 shadow-lg z-30">
        <div class="max-w-lg mx-auto flex items-center justify-between space-x-4">
          <div class="flex flex-col">
            <span class="text-xs text-slate-500 font-medium">Total to Pay</span>
            <span class="text-xl font-black text-slate-900">{{ formattedTotal }}</span>
          </div>

          <button
            type="submit"
            :disabled="isSubmitting"
            class="flex-1 bg-emerald-700 hover:bg-emerald-800 active:bg-emerald-900 text-white font-bold py-3.5 px-6 rounded-xl shadow-md flex items-center justify-center space-x-2 transition-all min-h-[48px] disabled:opacity-60"
          >
            <span v-if="!isSubmitting">Request Pickup</span>
            <span v-else class="flex items-center space-x-2">
              <svg class="animate-spin w-5 h-5 text-white" fill="none" viewBox="0 0 24 24">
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
