<template>
  <div
    class="screen-safe mx-auto flex max-w-md select-none flex-col justify-between bg-gradient-to-b from-emerald-50/70 via-white to-slate-50 px-5 py-5 text-slate-900 dark:from-emerald-950/30 dark:via-slate-950 dark:to-slate-950 dark:text-slate-100"
    @touchstart.passive="onTouchStart"
    @touchend.passive="onTouchEnd"
  >
    <!-- Header -->
    <header class="flex items-center justify-between gap-3 pt-1">
      <div class="flex items-center gap-2">
        <img src="/pikit-mark.svg" alt="Pikit" class="h-8 w-8 shrink-0 rounded-xl shadow-sm">
        <div>
          <span class="block text-sm font-extrabold tracking-tight text-slate-900 dark:text-white">Pikit</span>
          <span class="block text-[10px] font-semibold text-emerald-700 dark:text-emerald-300">v{{ appVersion }}</span>
        </div>
      </div>

      <div class="flex items-center gap-2">
        <span class="rounded-full border border-emerald-200 bg-white px-2.5 py-1 text-[11px] font-bold text-emerald-800 shadow-xs dark:border-emerald-900/70 dark:bg-slate-900 dark:text-emerald-300">
          {{ showPermissionsStep ? 'Setup' : `${currentSlide + 1} of ${slides.length}` }}
        </span>
        <button
          v-if="!showPermissionsStep"
          type="button"
          class="rounded-xl px-2.5 py-1.5 text-xs font-semibold text-slate-500 transition hover:bg-slate-100 hover:text-slate-800 dark:text-slate-400 dark:hover:bg-slate-800 dark:hover:text-slate-200"
          @click="skipOnboarding"
        >
          Skip
        </button>
      </div>
    </header>

    <!-- 3 Onboarding Slides -->
    <template v-if="!showPermissionsStep">
      <main class="my-auto flex flex-col items-center py-5 text-center">
        <div class="relative mb-6 w-full overflow-hidden rounded-[2rem] border border-emerald-100 bg-gradient-to-br from-emerald-900 via-emerald-800 to-teal-950 p-6 text-white shadow-xl shadow-emerald-950/15 dark:border-emerald-900/60">
          <div class="pointer-events-none absolute -right-10 -top-10 h-36 w-36 rounded-full bg-emerald-400/20 blur-2xl" aria-hidden="true"></div>
          <div class="pointer-events-none absolute -bottom-10 -left-10 h-32 w-32 rounded-full bg-teal-300/15 blur-2xl" aria-hidden="true"></div>

          <div class="relative flex flex-col items-center">
            <span class="inline-flex items-center gap-1.5 rounded-full border border-white/15 bg-white/10 px-3 py-1 text-[10px] font-bold uppercase tracking-wider text-emerald-200 backdrop-blur-sm">
              <span class="h-1.5 w-1.5 rounded-full bg-emerald-300" aria-hidden="true"></span>
              {{ slideMeta.eyebrow }}
            </span>

            <div class="mt-4 flex h-44 w-full items-center justify-center">
              <img
                v-if="currentSlideData?.image_url && !failedImageSlides[currentSlideData.id]"
                :src="appContentImageUrl(currentSlideData.image_url)"
                :alt="currentSlideData.image_alt || ''"
                class="h-40 w-40 rounded-3xl border border-white/20 object-cover shadow-lg"
                @error="markImageFailed(currentSlideData.id)"
              >

              <!-- Slide 1: Depot Pickup Illustration -->
              <svg v-else-if="currentSlideData?.icon === 'depot'" viewBox="0 0 260 176" class="h-44 w-full max-w-[260px]" aria-hidden="true">
                <rect x="20" y="138" width="220" height="8" rx="4" fill="#065f46" opacity="0.6" />
                <rect x="26" y="42" width="112" height="96" rx="14" fill="#ecfdf5" fill-opacity="0.14" stroke="#a7f3d0" stroke-width="2" />
                <path d="M20 48 82 18l62 30" fill="#047857" stroke="#a7f3d0" stroke-width="2" stroke-linejoin="round" />
                <rect x="44" y="84" width="38" height="54" rx="6" fill="#022c22" stroke="#6ee7b7" stroke-width="2" />
                <rect x="92" y="64" width="32" height="24" rx="5" fill="#6ee7b7" fill-opacity="0.25" stroke="#a7f3d0" stroke-width="1.5" />
                <path d="M136 118c26 0 36-26 66-26" fill="none" stroke="#6ee7b7" stroke-width="3" stroke-dasharray="5 6" stroke-linecap="round" />
                <g transform="translate(154 60)">
                  <rect x="0" y="0" width="84" height="56" rx="14" fill="#ffffff" fill-opacity="0.14" stroke="#ecfdf5" stroke-opacity="0.35" />
                  <path d="m22 25 20-11 20 11-20 11-20-11Z" fill="#6ee7b7" />
                  <path d="M22 25v18l20 11 20-11V25" fill="none" stroke="#ecfdf5" stroke-width="2.5" stroke-linejoin="round" />
                  <path d="M42 36v18" stroke="#ecfdf5" stroke-width="2.5" />
                </g>
                <g transform="translate(184 18)">
                  <path d="M24 0C12 0 2 9.5 2 21.5 2 37 24 56 24 56s22-19 22-34.5C46 9.5 36 0 24 0Z" fill="#ecfdf5" />
                  <circle cx="24" cy="21" r="7" fill="#047857" />
                </g>
              </svg>

              <!-- Slide 2: Upfront Pricing Illustration -->
              <svg v-else-if="currentSlideData?.icon === 'price'" viewBox="0 0 260 176" class="h-44 w-full max-w-[260px]" aria-hidden="true">
                <rect x="28" y="22" width="204" height="130" rx="22" fill="#ffffff" fill-opacity="0.12" stroke="#a7f3d0" stroke-opacity="0.4" stroke-width="2" />
                <rect x="46" y="40" width="92" height="12" rx="6" fill="#a7f3d0" fill-opacity="0.45" />
                <rect x="46" y="60" width="60" height="8" rx="4" fill="#ecfdf5" fill-opacity="0.25" />
                <rect x="46" y="88" width="168" height="44" rx="14" fill="#022c22" fill-opacity="0.6" stroke="#6ee7b7" stroke-opacity="0.55" />
                <text x="64" y="116" fill="#ecfdf5" font-size="22" font-weight="800" font-family="system-ui, sans-serif">₦2,400</text>
                <rect x="148" y="99" width="54" height="22" rx="11" fill="#10b981" />
                <text x="175" y="114" text-anchor="middle" fill="#022c22" font-size="10" font-weight="800" font-family="system-ui, sans-serif">FIXED</text>
                <circle cx="204" cy="52" r="18" fill="#6ee7b7" />
                <path d="m196 52 5.5 5.5 10.5-11" fill="none" stroke="#022c22" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" />
              </svg>

              <!-- Slide 3: Proof & PIN Security Illustration -->
              <svg v-else viewBox="0 0 260 176" class="h-44 w-full max-w-[260px]" aria-hidden="true">
                <path d="M130 16 196 42v42c0 38-27 68-66 80-39-12-66-42-66-80V42l66-26Z" fill="#ffffff" fill-opacity="0.14" stroke="#a7f3d0" stroke-width="2.5" stroke-linejoin="round" />
                <path d="m107 76 15 15 31-32" fill="none" stroke="#6ee7b7" stroke-width="6" stroke-linecap="round" stroke-linejoin="round" />
                <rect x="64" y="106" width="132" height="38" rx="12" fill="#022c22" fill-opacity="0.88" stroke="#6ee7b7" stroke-width="1.8" />
                <circle cx="90" cy="125" r="5" fill="#ecfdf5" />
                <circle cx="116" cy="125" r="5" fill="#ecfdf5" />
                <circle cx="142" cy="125" r="5" fill="#ecfdf5" />
                <circle cx="168" cy="125" r="5" fill="#6ee7b7" />
                <g transform="translate(182 20)">
                  <rect x="0" y="0" width="46" height="36" rx="10" fill="#6ee7b7" />
                  <circle cx="23" cy="18" r="7" fill="#022c22" />
                  <circle cx="23" cy="18" r="3" fill="#6ee7b7" />
                </g>
              </svg>
            </div>
          </div>
        </div>

        <h1 class="text-2xl font-extrabold tracking-tight text-slate-900 dark:text-white">
          {{ currentSlideData?.title }}
        </h1>
        <p class="mt-2.5 max-w-sm text-xs leading-relaxed text-slate-600 dark:text-slate-300">
          {{ currentSlideData?.description }}
        </p>

        <div class="mt-5 grid w-full grid-cols-2 gap-2 text-left">
          <div
            v-for="point in slideMeta.highlights"
            :key="point"
            class="flex items-center gap-2 rounded-2xl border border-slate-200/80 bg-white px-3 py-2.5 text-[11px] font-semibold text-slate-700 shadow-xs dark:border-slate-800 dark:bg-slate-900 dark:text-slate-200"
          >
            <span class="flex h-5 w-5 shrink-0 items-center justify-center rounded-full bg-emerald-100 text-emerald-700 dark:bg-emerald-950 dark:text-emerald-300" aria-hidden="true">
              <svg class="h-3 w-3" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="m5 13 4 4L19 7" />
              </svg>
            </span>
            <span class="leading-tight">{{ point }}</span>
          </div>
        </div>
      </main>

      <!-- Slide Footer -->
      <footer class="space-y-4 pb-2">
        <div class="flex items-center justify-center gap-2" role="tablist" aria-label="Onboarding steps">
          <button
            v-for="(slide, idx) in slides"
            :key="slide.id || idx"
            type="button"
            class="h-2 rounded-full transition-all duration-300"
            :class="currentSlide === idx ? 'w-8 bg-emerald-700 dark:bg-emerald-400' : 'w-2 bg-slate-300 dark:bg-slate-700'"
            :aria-label="`Go to slide ${idx + 1}`"
            :aria-selected="currentSlide === idx"
            @click="currentSlide = idx"
          />
        </div>

        <div class="flex items-center gap-2.5">
          <button
            v-if="currentSlide > 0"
            type="button"
            class="min-h-12 rounded-2xl border border-slate-200 bg-white px-4 py-3 text-sm font-bold text-slate-700 transition hover:bg-slate-50 dark:border-slate-800 dark:bg-slate-900 dark:text-slate-200"
            @click="prevSlide"
          >
            Back
          </button>
          <button
            type="button"
            class="flex min-h-12 flex-1 items-center justify-center gap-2 rounded-2xl bg-emerald-700 px-4 py-3 text-sm font-bold text-white shadow-lg shadow-emerald-700/20 transition hover:bg-emerald-800 active:scale-[0.99]"
            @click="nextSlide"
          >
            <span>{{ currentSlide === slides.length - 1 ? 'Continue to setup' : 'Next' }}</span>
            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M9 5l7 7-7 7" />
            </svg>
          </button>
        </div>
      </footer>
    </template>

    <!-- Step 4: First-install permissions request -->
    <template v-else>
      <main class="my-auto py-5">
        <div class="rounded-3xl border border-emerald-100 bg-white p-5 shadow-md dark:border-emerald-900/50 dark:bg-slate-900">
          <span class="inline-flex items-center gap-1.5 rounded-full bg-emerald-50 px-2.5 py-1 text-[10px] font-bold uppercase tracking-wider text-emerald-800 dark:bg-emerald-950/70 dark:text-emerald-300">
            Before you sign in
          </span>
          <h1 class="mt-2 text-2xl font-extrabold tracking-tight text-slate-900 dark:text-white">
            Allow app permissions
          </h1>
          <p class="mt-1.5 text-xs leading-relaxed text-slate-600 dark:text-slate-300">
            Grant access so Pikit can send delivery bar notifications, capture ID and parcel photos, and detect your exact pickup location.
          </p>

          <ul class="mt-4 space-y-2.5">
            <li
              v-for="item in permissionItems"
              :key="item.key"
              class="flex items-start gap-3 rounded-2xl border border-slate-100 bg-slate-50/80 p-3 dark:border-slate-800 dark:bg-slate-800/50"
            >
              <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-emerald-50 text-emerald-700 dark:bg-emerald-950/70 dark:text-emerald-300" aria-hidden="true">
                <svg v-if="item.key === 'notifications'" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 17h5l-1.4-1.4A2 2 0 0118 14.2V11a6 6 0 00-4.5-5.8V4a1.5 1.5 0 00-3 0v1.2A6 6 0 006 11v3.2a2 2 0 01-.6 1.4L4 17h5m6 0a3 3 0 01-6 0" /></svg>
                <svg v-else-if="item.key === 'camera'" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 8a2 2 0 012-2h2l1.5-2h7L17 6h2a2 2 0 012 2v10a2 2 0 01-2 2H5a2 2 0 01-2-2V8z" /><circle cx="12" cy="13" r="3.5" stroke-width="2" /></svg>
                <svg v-else-if="item.key === 'location'" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 10c0 5-7 11-7 11S5 15 5 10a7 7 0 1114 0z" /><circle cx="12" cy="10" r="2.2" stroke-width="2" /></svg>
                <svg v-else class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><rect x="3" y="5" width="18" height="14" rx="2" stroke-width="2" /><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="m3 16 5-5 4 4 3-3 6 6" /></svg>
              </span>
              <div class="min-w-0 flex-1">
                <div class="flex items-center justify-between gap-2">
                  <p class="text-xs font-bold text-slate-900 dark:text-slate-100">{{ item.title }}</p>
                  <span
                    v-if="item.status === 'granted'"
                    class="rounded-full bg-emerald-100 px-2 py-0.5 text-[10px] font-bold text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300"
                  >
                    Allowed
                  </span>
                </div>
                <p class="mt-0.5 text-[11px] leading-snug text-slate-500 dark:text-slate-400">{{ item.description }}</p>
              </div>
            </li>
          </ul>
        </div>
      </main>

      <footer class="space-y-2.5 pb-2">
        <button
          type="button"
          class="flex min-h-12 w-full items-center justify-center gap-2 rounded-2xl bg-emerald-700 px-4 py-3 text-sm font-bold text-white shadow-lg shadow-emerald-700/20 transition hover:bg-emerald-800 disabled:opacity-60"
          :disabled="permissionsStore.isRequesting"
          @click="allowPermissionsAndContinue"
        >
          {{ permissionsStore.isRequesting ? 'Requesting permissions...' : 'Allow & continue to sign in' }}
        </button>
        <div class="flex items-center justify-between gap-2">
          <button
            type="button"
            class="min-h-10 rounded-xl px-3 py-2 text-xs font-semibold text-slate-500 hover:bg-slate-100 dark:text-slate-400 dark:hover:bg-slate-800"
            :disabled="permissionsStore.isRequesting"
            @click="showPermissionsStep = false"
          >
            Back
          </button>
          <button
            type="button"
            class="min-h-10 rounded-xl px-3 py-2 text-xs font-semibold text-slate-500 hover:bg-slate-100 dark:text-slate-400 dark:hover:bg-slate-800"
            :disabled="permissionsStore.isRequesting"
            @click="skipOnboarding"
          >
            Skip for now
          </button>
        </div>
      </footer>
    </template>
  </div>
</template>

<script setup>
import { computed, onMounted, ref } from 'vue';
import { useRouter } from 'vue-router';
import { useAuthStore } from '../stores/auth';
import { usePermissionsStore } from '../stores/permissions';
import { appContentImageUrl, BUNDLED_APP_CONTENT, loadAppContent } from '../services/appContent';
import appPackage from '../../package.json';

const router = useRouter();
const authStore = useAuthStore();
const permissionsStore = usePermissionsStore();
const appVersion = appPackage.version;
const currentSlide = ref(0);
const showPermissionsStep = ref(false);
const failedImageSlides = ref({});
const slides = ref(BUNDLED_APP_CONTENT.onboarding.slides);
let touchStartX = null;

const slideMetadata = {
  depot: {
    eyebrow: 'Depot collection',
    highlights: ['Vetted riders at depots', 'Direct doorstep drop-off'],
  },
  price: {
    eyebrow: 'Upfront pricing',
    highlights: ['Instant fare before booking', 'Zero hidden haggling'],
  },
  proof: {
    eyebrow: 'Verified handoff',
    highlights: ['Pickup & drop-off photos', 'Unique 4-digit release PIN'],
  },
};

const currentSlideData = computed(() => slides.value[currentSlide.value] || slides.value[0]);
const slideMeta = computed(() => slideMetadata[currentSlideData.value?.icon] || slideMetadata.proof);
const permissionItems = computed(() => permissionsStore.items);

onMounted(async () => {
  permissionsStore.refresh().catch(() => {});
  const { content } = await loadAppContent();
  slides.value = content.onboarding.slides;
  failedImageSlides.value = {};
  currentSlide.value = Math.min(currentSlide.value, slides.value.length - 1);
});

function markImageFailed(slideId) {
  failedImageSlides.value = { ...failedImageSlides.value, [slideId]: true };
}

function onTouchStart(event) {
  touchStartX = event.changedTouches?.[0]?.clientX ?? null;
}

function onTouchEnd(event) {
  if (touchStartX === null || showPermissionsStep.value) return;
  const deltaX = (event.changedTouches?.[0]?.clientX ?? touchStartX) - touchStartX;
  touchStartX = null;

  if (deltaX <= -48 && currentSlide.value < slides.value.length - 1) {
    currentSlide.value += 1;
  } else if (deltaX >= 48 && currentSlide.value > 0) {
    currentSlide.value -= 1;
  }
}

function prevSlide() {
  if (currentSlide.value > 0) {
    currentSlide.value -= 1;
  }
}

async function nextSlide() {
  if (currentSlide.value < slides.value.length - 1) {
    currentSlide.value += 1;
    return;
  }

  await permissionsStore.refresh();
  if (permissionsStore.isNative && permissionsStore.needsAction) {
    showPermissionsStep.value = true;
    return;
  }

  finishOnboarding();
}

async function allowPermissionsAndContinue() {
  try {
    await permissionsStore.requestAll();
  } finally {
    permissionsStore.markInitialPromptHandled();
    finishOnboarding();
  }
}

function skipOnboarding() {
  if (permissionsStore.isNative) {
    permissionsStore.markInitialPromptHandled();
  }
  finishOnboarding();
}

function finishOnboarding() {
  authStore.setOnboardingSeen();
  router.replace({ name: 'login' });
}
</script>
