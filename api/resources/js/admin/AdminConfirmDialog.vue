<script setup>
import { computed, nextTick, onUnmounted, ref, watch } from 'vue';
import { adminConfirmState, resolveAdminConfirm } from './useAdminConfirm.js';

const cancelBtn = ref(null);
const confirmBtn = ref(null);

const canProceed = computed(() => (
    !adminConfirmState.requireAcknowledge || adminConfirmState.acknowledged
));

function handleKeydown(event) {
    if (!adminConfirmState.open) return;
    if (event.key === 'Escape') {
        event.preventDefault();
        resolveAdminConfirm(false);
    }
}

watch(
    () => adminConfirmState.open,
    async (isOpen) => {
        if (isOpen) {
            document.addEventListener('keydown', handleKeydown);
            await nextTick();
            if (adminConfirmState.tone === 'danger' && cancelBtn.value) {
                cancelBtn.value.focus();
            } else if (confirmBtn.value && canProceed.value) {
                confirmBtn.value.focus();
            } else if (cancelBtn.value) {
                cancelBtn.value.focus();
            }
        } else {
            document.removeEventListener('keydown', handleKeydown);
        }
    },
);

onUnmounted(() => {
    document.removeEventListener('keydown', handleKeydown);
});
</script>

<template>
    <Transition name="acd-fade">
        <div
            v-if="adminConfirmState.open"
            class="acd-scrim"
            @click.self="resolveAdminConfirm(false)"
        >
            <section
                class="acd-card"
                :class="`acd-card--${adminConfirmState.tone}`"
                role="dialog"
                aria-modal="true"
                aria-labelledby="acd-title"
                aria-describedby="acd-desc"
            >
                <div class="acd-glow" aria-hidden="true"></div>

                <header class="acd-head">
                    <span class="acd-icon-tile" :class="`acd-icon-tile--${adminConfirmState.tone}`" aria-hidden="true">
                        <!-- Primary: Check shield -->
                        <svg v-if="adminConfirmState.tone === 'primary'" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M12 3l8 3v5c0 5-3.4 8.5-8 10-4.6-1.5-8-5-8-10V6l8-3Z" />
                            <path d="m9 12 2 2 4-4" />
                        </svg>
                        <!-- Warning: Alert triangle -->
                        <svg v-else-if="adminConfirmState.tone === 'warning'" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M10.3 3.9 2.3 18a1.8 1.8 0 0 0 1.6 2.7h16.2a1.8 1.8 0 0 0 1.6-2.7L13.7 3.9a1.9 1.9 0 0 0-3.4 0Z" />
                            <path d="M12 9.5v4.5" />
                            <circle cx="12" cy="17" r=".7" fill="currentColor" />
                        </svg>
                        <!-- Danger: Shield alert / delete -->
                        <svg v-else viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <circle cx="12" cy="12" r="9" />
                            <path d="M12 8v5" />
                            <circle cx="12" cy="16.5" r=".7" fill="currentColor" />
                        </svg>
                    </span>

                    <div class="acd-head-copy">
                        <span class="acd-badge" :class="`acd-badge--${adminConfirmState.tone}`">
                            {{ adminConfirmState.badge }}
                        </span>
                        <h2 id="acd-title" class="acd-title">{{ adminConfirmState.title }}</h2>
                    </div>

                    <button
                        type="button"
                        class="acd-close"
                        aria-label="Close confirmation card"
                        @click="resolveAdminConfirm(false)"
                    >
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M18 6 6 18M6 6l12 12" />
                        </svg>
                    </button>
                </header>

                <p v-if="adminConfirmState.description" id="acd-desc" class="acd-description">
                    {{ adminConfirmState.description }}
                </p>

                <dl v-if="adminConfirmState.details.length" class="acd-details">
                    <div
                        v-for="(item, idx) in adminConfirmState.details"
                        :key="idx"
                        class="acd-detail-row"
                    >
                        <dt>{{ item.label }}</dt>
                        <dd>{{ item.value }}</dd>
                    </div>
                </dl>

                <label v-if="adminConfirmState.requireAcknowledge" class="acd-ack">
                    <input
                        v-model="adminConfirmState.acknowledged"
                        type="checkbox"
                        class="acd-ack-input"
                    >
                    <span>{{ adminConfirmState.requireAcknowledge }}</span>
                </label>

                <footer class="acd-actions">
                    <button
                        ref="cancelBtn"
                        type="button"
                        class="acd-btn acd-btn--cancel"
                        @click="resolveAdminConfirm(false)"
                    >
                        {{ adminConfirmState.cancelLabel }}
                    </button>
                    <button
                        ref="confirmBtn"
                        type="button"
                        class="acd-btn acd-btn--confirm"
                        :class="`acd-btn--${adminConfirmState.tone}`"
                        :disabled="!canProceed"
                        @click="resolveAdminConfirm(true)"
                    >
                        {{ adminConfirmState.confirmLabel }}
                    </button>
                </footer>
            </section>
        </div>
    </Transition>
</template>

<style scoped>
.acd-scrim {
    position: fixed;
    inset: 0;
    z-index: 140;
    display: grid;
    place-items: center;
    padding: 1rem;
    background: rgb(5 12 9 / 72%);
    backdrop-filter: blur(8px);
}

.acd-card {
    position: relative;
    width: min(29rem, 100%);
    overflow: hidden;
    border: 1px solid var(--admin-border);
    border-radius: 1.15rem;
    background: var(--admin-surface);
    color: var(--admin-text);
    padding: 1.35rem;
    box-shadow: 0 28px 80px rgb(0 0 0 / 48%);
}

.acd-card--primary {
    border-color: color-mix(in srgb, var(--admin-primary) 34%, var(--admin-border));
}

.acd-card--warning {
    border-color: color-mix(in srgb, var(--admin-warning) 36%, var(--admin-border));
}

.acd-card--danger {
    border-color: color-mix(in srgb, var(--admin-danger) 38%, var(--admin-border));
}

.acd-glow {
    position: absolute;
    top: -4.5rem;
    right: -3.5rem;
    width: 12rem;
    height: 10rem;
    border-radius: 999px;
    filter: blur(46px);
    opacity: 0.22;
    pointer-events: none;
}

.acd-card--primary .acd-glow {
    background: var(--admin-primary);
}

.acd-card--warning .acd-glow {
    background: var(--admin-warning);
}

.acd-card--danger .acd-glow {
    background: var(--admin-danger);
}

.acd-head {
    position: relative;
    display: flex;
    align-items: flex-start;
    gap: 0.85rem;
}

.acd-icon-tile {
    display: grid;
    width: 2.7rem;
    height: 2.7rem;
    flex: 0 0 auto;
    place-items: center;
    border: 1px solid var(--admin-border);
    border-radius: 0.85rem;
    background: var(--admin-surface-raised);
}

.acd-icon-tile svg {
    width: 1.28rem;
    height: 1.28rem;
}

.acd-icon-tile--primary {
    border-color: color-mix(in srgb, var(--admin-primary) 38%, var(--admin-border));
    background: color-mix(in srgb, var(--admin-primary) 14%, var(--admin-surface));
    color: var(--admin-primary);
}

.acd-icon-tile--warning {
    border-color: color-mix(in srgb, var(--admin-warning) 40%, var(--admin-border));
    background: color-mix(in srgb, var(--admin-warning) 14%, var(--admin-surface));
    color: var(--admin-warning);
}

.acd-icon-tile--danger {
    border-color: color-mix(in srgb, var(--admin-danger) 42%, var(--admin-border));
    background: color-mix(in srgb, var(--admin-danger) 14%, var(--admin-surface));
    color: var(--admin-danger);
}

.acd-head-copy {
    min-width: 0;
    flex: 1;
}

.acd-badge {
    display: inline-flex;
    align-items: center;
    border-radius: 999px;
    padding: 0.14rem 0.55rem;
    font-size: 0.64rem;
    font-weight: 800;
    letter-spacing: 0.08em;
    text-transform: uppercase;
}

.acd-badge--primary {
    background: color-mix(in srgb, var(--admin-primary) 15%, transparent);
    color: var(--admin-primary);
}

.acd-badge--warning {
    background: color-mix(in srgb, var(--admin-warning) 16%, transparent);
    color: var(--admin-warning);
}

.acd-badge--danger {
    background: color-mix(in srgb, var(--admin-danger) 16%, transparent);
    color: var(--admin-danger);
}

.acd-title {
    margin: 0.42rem 0 0;
    font-size: 1.12rem;
    font-weight: 760;
    letter-spacing: -0.025em;
    line-height: 1.25;
}

.acd-close {
    display: grid;
    width: 2rem;
    height: 2rem;
    flex: 0 0 auto;
    place-items: center;
    border: 1px solid var(--admin-border);
    border-radius: 0.6rem;
    background: var(--admin-surface-raised);
    color: var(--admin-muted);
    transition: border-color 140ms ease, color 140ms ease;
}

.acd-close:hover {
    color: var(--admin-text);
    border-color: color-mix(in srgb, var(--admin-text) 25%, var(--admin-border));
}

.acd-close svg {
    width: 0.95rem;
    height: 0.95rem;
}

.acd-description {
    margin: 0.95rem 0 0;
    color: var(--admin-muted);
    font-size: 0.86rem;
    line-height: 1.6;
}

.acd-details {
    display: grid;
    gap: 0.5rem;
    margin: 1rem 0 0;
    border: 1px solid var(--admin-border);
    border-radius: 0.85rem;
    background: var(--admin-surface-raised);
    padding: 0.85rem 0.95rem;
}

.acd-detail-row {
    display: flex;
    align-items: baseline;
    justify-content: space-between;
    gap: 1rem;
    font-size: 0.79rem;
}

.acd-detail-row + .acd-detail-row {
    border-top: 1px solid color-mix(in srgb, var(--admin-border) 60%, transparent);
    padding-top: 0.5rem;
}

.acd-detail-row dt {
    color: var(--admin-muted);
    font-weight: 550;
}

.acd-detail-row dd {
    margin: 0;
    color: var(--admin-text);
    font-weight: 700;
    text-align: right;
    overflow-wrap: anywhere;
}

.acd-ack {
    display: flex;
    align-items: flex-start;
    gap: 0.65rem;
    margin-top: 1rem;
    border: 1px solid var(--admin-border);
    border-radius: 0.85rem;
    background: var(--admin-surface-raised);
    padding: 0.75rem 0.85rem;
    color: var(--admin-text);
    font-size: 0.8rem;
    line-height: 1.45;
    cursor: pointer;
}

.acd-ack-input {
    margin-top: 0.15rem;
    width: 1rem;
    height: 1rem;
    flex: 0 0 auto;
    accent-color: var(--admin-primary);
}

.acd-actions {
    display: flex;
    justify-content: flex-end;
    gap: 0.65rem;
    margin-top: 1.25rem;
    border-top: 1px solid var(--admin-border);
    padding-top: 1rem;
}

.acd-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-height: 2.6rem;
    border: 1px solid var(--admin-border);
    border-radius: 0.72rem;
    padding: 0.55rem 1.05rem;
    font-size: 0.84rem;
    font-weight: 700;
    transition: transform 140ms ease, opacity 140ms ease, border-color 140ms ease, filter 140ms ease;
}

.acd-btn:focus-visible {
    outline: 2px solid var(--admin-primary);
    outline-offset: 2px;
}

.acd-btn--cancel {
    background: var(--admin-surface-raised);
    color: var(--admin-muted);
}

.acd-btn--cancel:hover {
    color: var(--admin-text);
    border-color: color-mix(in srgb, var(--admin-text) 25%, var(--admin-border));
}

.acd-btn--primary {
    border-color: transparent;
    background: var(--admin-primary);
    color: #062116;
}

:root[data-theme='light'] .acd-btn--primary {
    color: #ffffff;
}

.acd-btn--warning {
    border-color: transparent;
    background: var(--admin-warning);
    color: #1f1400;
}

.acd-btn--danger {
    border-color: transparent;
    background: var(--admin-danger);
    color: #2b060a;
}

:root[data-theme='light'] .acd-btn--danger {
    color: #ffffff;
}

.acd-btn--confirm:hover:not(:disabled) {
    filter: brightness(1.06);
    transform: translateY(-1px);
}

.acd-btn:disabled {
    cursor: not-allowed;
    opacity: 0.45;
    transform: none;
}

.acd-fade-enter-active,
.acd-fade-leave-active {
    transition: opacity 160ms ease;
}

.acd-fade-enter-active .acd-card,
.acd-fade-leave-active .acd-card {
    transition: transform 180ms cubic-bezier(0.2, 0.8, 0.2, 1), opacity 160ms ease;
}

.acd-fade-enter-from,
.acd-fade-leave-to {
    opacity: 0;
}

.acd-fade-enter-from .acd-card,
.acd-fade-leave-to .acd-card {
    transform: scale(0.96) translateY(6px);
    opacity: 0;
}

@media (max-width: 520px) {
    .acd-actions {
        flex-direction: column-reverse;
    }

    .acd-btn {
        width: 100%;
    }
}
</style>
