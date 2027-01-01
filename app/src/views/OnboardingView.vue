<template>
  <div
    class="fixed inset-0 z-[110] select-none overflow-hidden bg-[#02120d] text-white min-[520px]:flex min-[520px]:items-center min-[520px]:justify-center min-[520px]:p-4"
  >
    <!-- Desktop ambient backdrop -->
    <div class="pointer-events-none absolute inset-0 hidden overflow-hidden min-[520px]:block" aria-hidden="true">
      <img
        v-if="activeBackdropUrl"
        :src="activeBackdropUrl"
        alt=""
        class="h-full w-full scale-110 object-cover opacity-35 blur-2xl"
      >
      <div class="absolute inset-0 bg-slate-950/60"></div>
    </div>

    <!-- Phone / Showcase Stage -->
    <div
      class="relative flex h-full w-full flex-col justify-between overflow-hidden bg-[#02120d] min-[520px]:h-[min(860px,calc(100dvh-2rem))] min-[520px]:max-w-[430px] min-[520px]:rounded-[2.25rem] min-[520px]:shadow-2xl min-[520px]:ring-1 min-[520px]:ring-white/15"
      @touchstart.passive="onTouchStart"
      @touchend.passive="onTouchEnd"
    >
      <!-- Full-bleed upper-to-lower background photo stage -->
      <div class="pointer-events-none absolute inset-0 z-0 overflow-hidden bg-[#02120d]">
        <div
          v-for="(slide, idx) in slides"
          :key="slide.id || idx"
          class="absolute inset-x-0 top-0 overflow-hidden transition-opacity duration-700 ease-out motion-reduce:transition-none"
          :class="[stageHeightClassFor(slide, idx), currentSlide === idx ? 'z-[2] opacity-100' : 'z-[1] opacity-0']"
        >
          <!-- Vector illustration fallback when both remote and bundled photos are unavailable -->
          <div
            v-if="shouldShowSvgFallback(slide, idx)"
            class="flex h-full w-full items-center justify-center bg-gradient-to-br from-emerald-800 via-emerald-950 to-[#02120d] pb-24"
            aria-hidden="true"
          >
            <svg v-if="slideKeyFor(slide, idx) === 'depot'" viewBox="0 0 260 176" class="h-48 w-full max-w-[260px]">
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

            <svg v-else-if="slideKeyFor(slide, idx) === 'price'" viewBox="0 0 260 176" class="h-48 w-full max-w-[260px]">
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

            <svg v-else viewBox="0 0 260 176" class="h-48 w-full max-w-[260px]">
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

          <!-- Instant bundled photo background -->
          <img
            v-if="bundledImageFor(slide, idx) && !failedBundledSlides[slideKeyFor(slide, idx)]"
            :src="bundledImageFor(slide, idx)"
            alt=""
            aria-hidden="true"
            class="h-full w-full object-cover"
            :class="focalClassFor(slide, idx)"
            @error="markBundledFailed(slideKeyFor(slide, idx))"
          >

          <!-- Published CMS photo layer (crossfades in once loaded) -->
          <img
            v-if="slide.image_url && !failedImageSlides[slide.image_url]"
            :src="appContentImageUrl(slide.image_url)"
            :alt="currentSlide === idx ? (slide.image_alt || slide.title || '') : ''"
            class="absolute inset-0 h-full w-full object-cover transition-opacity duration-500 motion-reduce:transition-none"
            :class="[focalClassFor(slide, idx), loadedRemoteSlides[slide.image_url] ? 'opacity-100' : 'opacity-0']"
            @load="markRemoteLoaded(slide.image_url)"
            @error="markImageFailed(slide.image_url)"
          >

          <div class="welcome-photo-scrim pointer-events-none absolute inset-0"></div>
        </div>
      </div>

      <!-- Photographic contrast scrims -->
      <div class="pointer-events-none absolute inset-0 z-10" aria-hidden="true">
        <div class="absolute inset-x-0 top-0 h-24 bg-gradient-to-b from-emerald-950/45 via-emerald-950/15 to-transparent"></div>
        <div
          class="absolute inset-0 bg-slate-950/65 backdrop-blur-md transition-opacity duration-300 motion-reduce:transition-none"
          :class="showPermissionsStep ? 'opacity-100' : 'opacity-0'"
        ></div>
      </div>

      <!-- Safe-area foreground overlay -->
      <div class="welcome-stage-overlay relative z-20 flex h-full w-full min-w-0 flex-col justify-between px-5">
        <!-- Minimal Top Bar -->
        <header class="flex w-full min-w-0 items-center justify-between gap-3">
          <div class="flex items-center gap-2">
            <img src="/pikit-mark.svg" alt="Pikit" class="h-7 w-7 shrink-0 rounded-xl shadow-sm">
            <span class="text-base font-extrabold tracking-tight text-white drop-shadow-sm">Pikit</span>
          </div>

          <div class="flex items-center gap-2">
            <span
              v-if="showPermissionsStep"
              class="rounded-full border border-white/15 bg-slate-950/40 px-3 py-1.5 text-[11px] font-bold text-emerald-200 backdrop-blur-md"
            >
              Setup
            </span>
            <button
              v-if="!showPermissionsStep"
              type="button"
              class="min-h-10 rounded-full border border-emerald-200/25 bg-emerald-950/40 px-4 py-1.5 text-xs font-semibold text-white/95 backdrop-blur-md transition hover:bg-emerald-950/60 active:scale-[0.98]"
              @click="skipOnboarding"
            >
              Skip
            </button>
          </div>
        </header>

        <!-- Slides 1-3: Minimal editorial copy & controls overlaid on background -->
        <template v-if="!showPermissionsStep">
          <div class="min-h-[140px] flex-1" aria-hidden="true"></div>

          <main class="mt-auto w-full min-w-0 pt-4">
            <Transition name="welcome-copy" mode="out-in">
              <div :key="currentSlideData?.id || currentSlide" class="w-full min-w-0">
                <h1 class="truncate whitespace-nowrap text-[clamp(1.35rem,6vw,1.6rem)] font-extrabold leading-tight tracking-tight text-white drop-shadow-[0_2px_12px_rgba(0,0,0,0.35)]">
                  {{ currentSlideData?.title }}
                </h1>

                <div class="mt-1.5 w-full truncate whitespace-nowrap text-[13.5px] font-normal leading-snug text-emerald-50/85 drop-shadow-[0_1px_6px_rgba(0,0,0,0.3)]">
                  {{ currentSlideData?.description }}
                </div>
              </div>
            </Transition>
          </main>

          <footer class="mt-4">
            <div class="flex items-center" role="tablist" aria-label="Onboarding steps">
              <button
                v-for="(slide, idx) in slides"
                :key="slide.id || idx"
                type="button"
                role="tab"
                class="py-2 pr-1.5"
                :aria-label="`Go to slide ${idx + 1}`"
                :aria-selected="currentSlide === idx"
                @click="currentSlide = idx"
              >
                <span
                  class="block h-1.5 rounded-full transition-all duration-300"
                  :class="currentSlide === idx ? 'w-7 bg-emerald-400 shadow-[0_0_12px_rgba(52,211,153,0.65)]' : 'w-2 bg-white/30 hover:bg-white/50'"
                ></span>
              </button>
            </div>

            <div class="mt-3 flex items-center gap-2.5">
              <button
                v-if="currentSlide > 0"
                type="button"
                aria-label="Previous slide"
                class="flex h-12 w-12 shrink-0 items-center justify-center rounded-2xl border border-white/20 bg-white/10 text-white backdrop-blur-md transition hover:bg-white/20 active:scale-[0.99]"
                @click="prevSlide"
              >
                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M15 19l-7-7 7-7" />
                </svg>
              </button>
              <button
                type="button"
                class="flex min-h-12 flex-1 items-center justify-center gap-2 rounded-2xl bg-emerald-600 px-5 py-3.5 text-sm font-bold text-white shadow-lg shadow-emerald-950/50 ring-1 ring-emerald-400/30 transition hover:bg-emerald-500 active:scale-[0.99]"
                @click="nextSlide"
              >
                <span>{{ primaryCtaLabel }}</span>
                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M9 5l7 7-7 7" />
                </svg>
              </button>
            </div>
          </footer>
        </template>

        <!-- Step 4: First-install permissions request -->
        <template v-else>
          <main class="my-auto overflow-y-auto py-3">
            <div class="rounded-3xl border border-white/15 bg-slate-900/80 p-5 shadow-2xl backdrop-blur-xl">
              <span class="inline-flex items-center gap-1.5 rounded-full border border-emerald-400/30 bg-emerald-400/15 px-2.5 py-1 text-[10px] font-bold uppercase tracking-wider text-emerald-200">
                Before you sign in
              </span>
              <h1 class="mt-2 text-2xl font-extrabold tracking-tight text-white">
                Allow app permissions
              </h1>
              <p class="mt-1.5 text-xs leading-relaxed text-slate-300">
                Grant access so Pikit can send delivery bar notifications, capture ID and parcel photos, and detect your exact pickup location.
              </p>

              <ul class="mt-4 space-y-2.5">
                <li
                  v-for="item in permissionItems"
                  :key="item.key"
                  class="flex items-start gap-3 rounded-2xl border border-white/10 bg-white/5 p-3"
                >
                  <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-emerald-400/15 text-emerald-300" aria-hidden="true">
                    <svg v-if="item.key === 'notifications'" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 17h5l-1.4-1.4A2 2 0 0118 14.2V11a6 6 0 00-4.5-5.8V4a1.5 1.5 0 00-3 0v1.2A6 6 0 006 11v3.2a2 2 0 01-.6 1.4L4 17h5m6 0a3 3 0 01-6 0" /></svg>
                    <svg v-else-if="item.key === 'camera'" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 8a2 2 0 012-2h2l1.5-2h7L17 6h2a2 2 0 012 2v10a2 2 0 01-2 2H5a2 2 0 01-2-2V8z" /><circle cx="12" cy="13" r="3.5" stroke-width="2" /></svg>
                    <svg v-else-if="item.key === 'location'" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 10c0 5-7 11-7 11S5 15 5 10a7 7 0 1114 0z" /><circle cx="12" cy="10" r="2.2" stroke-width="2" /></svg>
                    <svg v-else class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><rect x="3" y="5" width="18" height="14" rx="2" stroke-width="2" /><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="m3 16 5-5 4 4 3-3 6 6" /></svg>
                  </span>
                  <div class="min-w-0 flex-1">
                    <div class="flex items-center justify-between gap-2">
                      <p class="text-xs font-bold text-white">{{ item.title }}</p>
                      <span
                        v-if="item.status === 'granted'"
                        class="rounded-full bg-emerald-400/20 px-2 py-0.5 text-[10px] font-bold text-emerald-200"
                      >
                        Allowed
                      </span>
                    </div>
                    <p class="mt-0.5 text-[11px] leading-snug text-slate-300">{{ item.description }}</p>
                  </div>
                </li>
              </ul>
            </div>
          </main>

          <footer class="space-y-2.5 pt-2">
            <button
              type="button"
              class="flex min-h-12 w-full items-center justify-center gap-2 rounded-2xl bg-emerald-600 px-4 py-3.5 text-sm font-bold text-white shadow-lg shadow-emerald-950/50 ring-1 ring-emerald-400/35 transition hover:bg-emerald-500 disabled:opacity-60"
              :disabled="permissionsStore.isRequesting"
              @click="allowPermissionsAndContinue"
            >
              {{ permissionsStore.isRequesting ? 'Requesting permissions...' : 'Allow & continue to sign in' }}
            </button>
            <div class="flex items-center justify-between gap-2">
              <button
                type="button"
                class="min-h-12 rounded-xl px-4 py-2 text-xs font-semibold text-slate-200 transition hover:bg-white/10"
                :disabled="permissionsStore.isRequesting"
                @click="showPermissionsStep = false"
              >
                Back
              </button>
              <button
                type="button"
                class="min-h-12 rounded-xl px-4 py-2 text-xs font-semibold text-slate-200 transition hover:bg-white/10"
                :disabled="permissionsStore.isRequesting"
                @click="skipOnboarding"
              >
                Skip for now
              </button>
            </div>
          </footer>
        </template>
      </div>
    </div>
  </div>
</template>

<script setup>
import { computed, onMounted, onUnmounted, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { useAuthStore } from '../stores/auth';
import { usePermissionsStore } from '../stores/permissions';
import { appContentImageUrl, getInitialAppContent, loadAppContent } from '../services/appContent';

const route = useRoute();
const router = useRouter();
const authStore = useAuthStore();
const permissionsStore = usePermissionsStore();

const slides = ref(getInitialAppContent().onboarding.slides);
const requestedSlide = Number(route.query.slide);
const initialSlideIndex = Number.isInteger(requestedSlide) && requestedSlide >= 1 && requestedSlide <= slides.value.length
  ? requestedSlide - 1
  : 0;

const currentSlide = ref(initialSlideIndex);
const showPermissionsStep = ref(false);
const failedImageSlides = ref({});
const failedBundledSlides = ref({});
const loadedRemoteSlides = ref({});
let touchStartX = null;

const slideKeyById = {
  'depot-pickup': 'depot',
  'transparent-pricing': 'price',
  'proof-pin-handshake': 'proof',
};

const fallbackKeyOrder = ['depot', 'price', 'proof'];

const bundledImageByKey = {
  depot: '/onboarding/depot-pickup.jpg',
  price: '/onboarding/transparent-pricing.jpg',
  proof: '/onboarding/proof-pin-handshake.jpg',
};

const focalClassByKey = {
  depot: 'object-[52%_18%]',
  price: 'object-[50%_34%]',
  proof: 'object-[58%_18%]',
};

const stageHeightClassByKey = {
  depot: 'h-[86%]',
  price: 'h-[86%]',
  proof: 'h-[75%]',
};

const knownSlideKeys = new Set(['depot', 'price', 'proof']);

function slideKeyFor(slide, idx = currentSlide.value) {
  if (slide?.icon && knownSlideKeys.has(slide.icon)) return slide.icon;
  if (slide?.id && slideKeyById[slide.id]) return slideKeyById[slide.id];
  return fallbackKeyOrder[idx] || 'proof';
}

function bundledImageFor(slide, idx) {
  return bundledImageByKey[slideKeyFor(slide, idx)] || null;
}

function focalClassFor(slide, idx) {
  return focalClassByKey[slideKeyFor(slide, idx)] || 'object-center';
}

function stageHeightClassFor(slide, idx) {
  return stageHeightClassByKey[slideKeyFor(slide, idx)] || 'h-[84%]';
}

function shouldShowSvgFallback(slide, idx) {
  const key = slideKeyFor(slide, idx);
  const bundledMissing = !bundledImageFor(slide, idx) || Boolean(failedBundledSlides.value[key]);
  const remoteMissing = !slide?.image_url || Boolean(failedImageSlides.value[slide.image_url]);
  return bundledMissing && remoteMissing;
}

const currentSlideData = computed(() => slides.value[currentSlide.value] || slides.value[0]);
const permissionItems = computed(() => permissionsStore.items);
const primaryCtaLabel = computed(() => {
  if (currentSlide.value < slides.value.length - 1) return 'Next';
  return permissionsStore.isNative && permissionsStore.needsAction ? 'Continue to setup' : 'Get started';
});

const activeBackdropUrl = computed(() => {
  const slide = currentSlideData.value;
  if (slide?.image_url && !failedImageSlides.value[slide.image_url] && loadedRemoteSlides.value[slide.image_url]) {
    return appContentImageUrl(slide.image_url);
  }
  const key = slideKeyFor(slide, currentSlide.value);
  if (!failedBundledSlides.value[key]) {
    return bundledImageFor(slide, currentSlide.value);
  }
  return '';
});

function handleKeyDown(event) {
  if (showPermissionsStep.value) return;
  if (event.key === 'ArrowRight' && currentSlide.value < slides.value.length - 1) {
    currentSlide.value += 1;
  } else if (event.key === 'ArrowLeft' && currentSlide.value > 0) {
    currentSlide.value -= 1;
  }
}

onMounted(async () => {
  window.addEventListener('keydown', handleKeyDown);
  permissionsStore.refresh().catch(() => {});
  const { content } = await loadAppContent();
  slides.value = content.onboarding.slides;
  failedImageSlides.value = {};
  loadedRemoteSlides.value = {};
  currentSlide.value = Math.min(currentSlide.value, slides.value.length - 1);
});

onUnmounted(() => {
  window.removeEventListener('keydown', handleKeyDown);
});

function markImageFailed(imageUrl) {
  if (!imageUrl) return;
  failedImageSlides.value = { ...failedImageSlides.value, [imageUrl]: true };
}

function markBundledFailed(key) {
  failedBundledSlides.value = { ...failedBundledSlides.value, [key]: true };
}

function markRemoteLoaded(imageUrl) {
  if (!imageUrl) return;
  loadedRemoteSlides.value = { ...loadedRemoteSlides.value, [imageUrl]: true };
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

<style scoped>
.welcome-photo-scrim {
  background: linear-gradient(
    180deg,
    rgb(6 78 59 / 0.36) 0%,
    rgb(6 95 70 / 0.26) 40%,
    rgb(4 47 36 / 0.64) 68%,
    rgb(2 24 17 / 0.92) 86%,
    rgb(2 18 13 / 1) 100%
  );
}

.welcome-stage-overlay {
  padding-top: max(1rem, calc(var(--sat, 0px) + 0.65rem));
  padding-bottom: max(1.25rem, calc(var(--sab, 0px) + 0.85rem));
}

.welcome-copy-enter-active,
.welcome-copy-leave-active {
  transition: opacity 220ms ease, transform 220ms ease;
}

.welcome-copy-enter-from {
  opacity: 0;
  transform: translateY(8px);
}

.welcome-copy-leave-to {
  opacity: 0;
  transform: translateY(-6px);
}

@media (prefers-reduced-motion: reduce) {
  .welcome-copy-enter-active,
  .welcome-copy-leave-active {
    transition: none;
  }

  .welcome-copy-enter-from,
  .welcome-copy-leave-to {
    opacity: 1;
    transform: none;
  }
}
</style>
