<script setup>
import appPackage from '../../../package.json';

const appVersion = appPackage.version;
</script>

<template>
  <main class="pikit-splash" role="status" aria-live="polite" aria-label="Starting Pikit">
    <div class="pikit-splash__brand">
      <div class="pikit-splash__badge">
        <svg class="pikit-splash__logo" viewBox="0 0 196 196" role="presentation" aria-hidden="true">
          <rect width="196" height="196" rx="46" fill="#047857" />
          <g fill="none" stroke="#ecfdf5" stroke-linecap="round" stroke-linejoin="round" stroke-width="7">
            <path d="m42 84 54-29 54 29-54 30-54-30Z" />
            <path d="M42 84v53l54 30 54-30V84" />
            <path d="M96 114v53" />
          </g>
          <path
            d="M76 137c20 4 35-2 48-20"
            fill="none"
            stroke="#6ee7b7"
            stroke-dasharray="1 9"
            stroke-linecap="round"
            stroke-width="6"
          />
          <g>
            <path d="M145 23c-18 0-32 14-32 32 0 24 32 54 32 54s32-30 32-54c0-18-14-32-32-32Z" fill="#ecfdf5" />
            <circle cx="145" cy="55" r="9" fill="#047857" />
          </g>
        </svg>
      </div>

      <h1 class="pikit-splash__wordmark">Pikit</h1>
      <div class="pikit-splash__tagline">Depot pickup to doorstep delivery</div>
    </div>

    <div class="pikit-splash__footer" aria-hidden="true">
      <span class="pikit-splash__version">v{{ appVersion }}</span>
    </div>
    <span class="sr-only">Starting Pikit</span>
  </main>
</template>

<style scoped>
.pikit-splash {
  position: fixed;
  inset: 0;
  z-index: 1000;
  display: grid;
  place-items: center;
  overflow: hidden;
  background: radial-gradient(circle at 50% 35%, #065f46 0%, #04382b 52%, #022c22 100%);
  color: #ecfdf5;
}

.pikit-splash__brand {
  display: flex;
  flex-direction: column;
  align-items: center;
  text-align: center;
  transform: translateY(-2vh);
  animation: pikit-splash-enter 280ms cubic-bezier(0.22, 1, 0.36, 1) both;
}

.pikit-splash__badge {
  display: grid;
  place-items: center;
  padding: 10px;
  border-radius: 32px;
  border: 1px solid rgb(236 253 245 / 0.18);
  background: rgb(255 255 255 / 0.08);
  box-shadow: 0 20px 40px rgb(2 20 14 / 0.38);
}

.pikit-splash__logo {
  width: 96px;
  height: 96px;
  border-radius: 24px;
}

.pikit-splash__wordmark {
  margin: 18px 0 0;
  font-size: clamp(36px, 10vw, 44px);
  font-weight: 800;
  letter-spacing: -0.045em;
  line-height: 1;
  color: #ffffff;
}

.pikit-splash__tagline {
  margin-top: 8px;
  font-size: 13px;
  font-weight: 500;
  letter-spacing: 0.01em;
  color: rgb(209 250 229 / 0.86);
}

.pikit-splash__footer {
  position: absolute;
  bottom: max(28px, env(safe-area-inset-bottom));
  display: flex;
  align-items: center;
  justify-content: center;
}

.pikit-splash__version {
  border: 1px solid rgb(167 243 208 / 0.22);
  border-radius: 9999px;
  background: rgb(2 44 34 / 0.5);
  padding: 4px 12px;
  font-size: 11px;
  font-weight: 700;
  letter-spacing: 0.04em;
  color: #a7f3d0;
}

@keyframes pikit-splash-enter {
  from {
    opacity: 0;
    transform: translateY(calc(-2vh + 10px)) scale(0.96);
  }
  to {
    opacity: 1;
    transform: translateY(-2vh) scale(1);
  }
}

@media (prefers-reduced-motion: reduce) {
  .pikit-splash__brand {
    animation: none;
  }
}
</style>
