<script setup>
import appPackage from '../../../package.json';

const letters = 'Pikit'.split('');
const appVersion = appPackage.version;
</script>

<template>
  <main class="pikit-splash" role="status" aria-live="polite" aria-label="Starting Pikit">
    <div class="pikit-splash__glow pikit-splash__glow--top" aria-hidden="true"></div>
    <div class="pikit-splash__glow pikit-splash__glow--bottom" aria-hidden="true"></div>

    <div class="pikit-splash__brand">
      <div class="pikit-splash__halo" aria-hidden="true">
        <div class="pikit-splash__card">
          <svg class="pikit-splash__logo" viewBox="0 0 196 196" role="presentation">
            <rect width="196" height="196" rx="46" fill="#047857" />
            <g fill="none" stroke="#ecfdf5" stroke-linecap="round" stroke-linejoin="round" stroke-width="7">
              <path d="m42 84 54-29 54 29-54 30-54-30Z" />
              <path d="M42 84v53l54 30 54-30V84" />
              <path d="M96 114v53" />
            </g>
            <path
              class="pikit-splash__route"
              d="M76 137c20 4 35-2 48-20"
              fill="none"
              stroke="#6ee7b7"
              stroke-dasharray="1 9"
              stroke-linecap="round"
              stroke-width="6"
            />
            <g class="pikit-splash__pin">
              <path d="M145 23c-18 0-32 14-32 32 0 24 32 54 32 54s32-30 32-54c0-18-14-32-32-32Z" fill="#ecfdf5" />
              <circle cx="145" cy="55" r="9" fill="#047857" />
            </g>
          </svg>
        </div>
      </div>

      <h1 class="pikit-splash__wordmark" aria-label="Pikit">
        <span
          v-for="(letter, index) in letters"
          :key="index"
          class="pikit-splash__letter"
          aria-hidden="true"
          :style="{ animationDelay: `${360 + index * 70}ms` }"
        >{{ letter }}</span>
      </h1>
      <p class="pikit-splash__tagline">Depot pickup to doorstep delivery</p>
    </div>

    <div class="pikit-splash__footer" aria-hidden="true">
      <div class="pikit-splash__progress">
        <span class="pikit-splash__progress-bar"></span>
      </div>
      <span class="pikit-splash__version">v{{ appVersion }} · Secure logistics</span>
    </div>
    <span class="sr-only">Starting Pikit</span>
  </main>
</template>

<style scoped>
.pikit-splash {
  position: fixed;
  inset: 0;
  z-index: 1000;
  isolation: isolate;
  display: grid;
  overflow: hidden;
  place-items: center;
  background: linear-gradient(155deg, #022c22 0%, #064e3b 48%, #065f46 100%);
  color: #ecfdf5;
}

.pikit-splash__glow {
  position: absolute;
  z-index: -1;
  border-radius: 9999px;
  pointer-events: none;
  filter: blur(48px);
}

.pikit-splash__glow--top {
  top: -12%;
  right: -14%;
  width: min(72vw, 340px);
  height: min(72vw, 340px);
  background: rgb(52 211 153 / 0.22);
  animation: pikit-splash-ambient 4s ease-in-out infinite;
}

.pikit-splash__glow--bottom {
  bottom: -14%;
  left: -18%;
  width: min(68vw, 320px);
  height: min(68vw, 320px);
  background: rgb(16 185 129 / 0.18);
  animation: pikit-splash-ambient 4.6s ease-in-out 600ms infinite;
}

.pikit-splash__brand {
  display: flex;
  flex-direction: column;
  align-items: center;
  text-align: center;
  transform: translateY(-2.5vh);
}

.pikit-splash__halo {
  position: relative;
  display: grid;
  width: 176px;
  height: 176px;
  place-items: center;
}

.pikit-splash__halo::before,
.pikit-splash__halo::after {
  position: absolute;
  inset: 12px;
  border: 1px solid rgb(167 243 208 / 0.24);
  border-radius: 42px;
  content: "";
  transform: scale(0.84);
  opacity: 0;
  animation: pikit-splash-halo 2.6s ease-out infinite;
}

.pikit-splash__halo::after {
  animation-delay: 1.3s;
}

.pikit-splash__card {
  z-index: 1;
  display: grid;
  place-items: center;
  padding: 12px;
  border-radius: 36px;
  border: 1px solid rgb(236 253 245 / 0.22);
  background: rgb(255 255 255 / 0.1);
  box-shadow: 0 24px 48px rgb(2 20 14 / 0.42);
  backdrop-filter: blur(10px);
  animation:
    pikit-splash-logo-arrive 640ms cubic-bezier(0.2, 0.8, 0.2, 1) 80ms both,
    pikit-splash-logo-breathe 3.6s ease-in-out 800ms infinite;
}

.pikit-splash__logo {
  width: 108px;
  height: 108px;
  border-radius: 28px;
}

.pikit-splash__route {
  stroke-dashoffset: 22;
  animation: pikit-splash-route 800ms ease-out 420ms forwards;
}

.pikit-splash__pin {
  transform-box: fill-box;
  transform-origin: center;
  animation: pikit-splash-pin 620ms cubic-bezier(0.2, 0.9, 0.3, 1.2) 320ms both;
}

.pikit-splash__wordmark {
  display: flex;
  margin: 18px 0 0;
  font-size: clamp(40px, 11vw, 48px);
  font-weight: 800;
  letter-spacing: -0.055em;
  line-height: 1;
  opacity: 0;
  transform: translateY(8px);
  animation: pikit-splash-wordmark 480ms ease-out 260ms forwards;
}

.pikit-splash__letter {
  display: inline-block;
  color: #ffffff;
  animation: pikit-splash-letter-glow 600ms ease-out both;
}

.pikit-splash__tagline {
  margin: 10px 0 0;
  font-size: 13px;
  font-weight: 500;
  letter-spacing: 0.01em;
  color: rgb(209 250 229 / 0.86);
  opacity: 0;
  animation: pikit-splash-wordmark 520ms ease-out 460ms forwards;
}

.pikit-splash__footer {
  position: absolute;
  bottom: max(32px, env(safe-area-inset-bottom));
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 12px;
}

.pikit-splash__progress {
  width: 120px;
  height: 4px;
  overflow: hidden;
  border-radius: 9999px;
  background: rgb(255 255 255 / 0.16);
}

.pikit-splash__progress-bar {
  display: block;
  width: 48%;
  height: 100%;
  border-radius: 9999px;
  background: linear-gradient(90deg, #6ee7b7 0%, #ecfdf5 100%);
  animation: pikit-splash-progress 1.15s ease-in-out infinite;
}

.pikit-splash__version {
  border: 1px solid rgb(167 243 208 / 0.24);
  border-radius: 9999px;
  background: rgb(2 44 34 / 0.45);
  padding: 4px 12px;
  font-size: 11px;
  font-weight: 700;
  letter-spacing: 0.04em;
  color: #a7f3d0;
}

@keyframes pikit-splash-ambient {
  0%, 100% { transform: scale(0.92); opacity: 0.65; }
  50% { transform: scale(1.08); opacity: 0.95; }
}

@keyframes pikit-splash-halo {
  0% { transform: scale(0.84); opacity: 0.55; }
  100% { transform: scale(1.16); opacity: 0; }
}

@keyframes pikit-splash-logo-arrive {
  from { opacity: 0; transform: translateY(18px) scale(0.86); }
  to { opacity: 1; transform: translateY(0) scale(1); }
}

@keyframes pikit-splash-logo-breathe {
  0%, 100% { transform: translateY(0); }
  50% { transform: translateY(-4px); }
}

@keyframes pikit-splash-route {
  to { stroke-dashoffset: 0; }
}

@keyframes pikit-splash-pin {
  from { opacity: 0; transform: translateY(-9px) scale(0.74); }
  to { opacity: 1; transform: translateY(0) scale(1); }
}

@keyframes pikit-splash-wordmark {
  to { opacity: 1; transform: translateY(0); }
}

@keyframes pikit-splash-letter-glow {
  from { color: #a7f3d0; }
  to { color: #ffffff; }
}

@keyframes pikit-splash-progress {
  0% { transform: translateX(-110%); }
  100% { transform: translateX(230%); }
}

@media (prefers-reduced-motion: reduce) {
  .pikit-splash__glow,
  .pikit-splash__halo::before,
  .pikit-splash__halo::after,
  .pikit-splash__card,
  .pikit-splash__route,
  .pikit-splash__pin,
  .pikit-splash__wordmark,
  .pikit-splash__letter,
  .pikit-splash__tagline,
  .pikit-splash__progress-bar {
    animation: none;
  }

  .pikit-splash__card,
  .pikit-splash__wordmark,
  .pikit-splash__tagline {
    opacity: 1;
    transform: none;
  }

  .pikit-splash__route {
    stroke-dashoffset: 0;
  }
}
</style>
