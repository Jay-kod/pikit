import { reactive } from 'vue';

const defaultState = () => ({
    open: false,
    tone: 'primary',
    badge: 'Confirm Action',
    title: '',
    description: '',
    details: [],
    requireAcknowledge: '',
    acknowledged: false,
    confirmLabel: 'Confirm',
    cancelLabel: 'Cancel',
});

export const adminConfirmState = reactive(defaultState());

let pendingResolver = null;

export function requestAdminConfirm(options = {}) {
    if (pendingResolver) {
        const settlePrevious = pendingResolver;
        pendingResolver = null;
        settlePrevious(false);
    }

    adminConfirmState.tone = ['primary', 'warning', 'danger'].includes(options.tone) ? options.tone : 'primary';
    adminConfirmState.badge = options.badge || 'Confirm Action';
    adminConfirmState.title = options.title || 'Are you sure?';
    adminConfirmState.description = options.description || '';
    adminConfirmState.details = Array.isArray(options.details)
        ? options.details.filter(item => item && item.label && item.value !== undefined && item.value !== null && String(item.value) !== '')
        : [];
    adminConfirmState.requireAcknowledge = typeof options.requireAcknowledge === 'string'
        ? options.requireAcknowledge
        : '';
    adminConfirmState.acknowledged = false;
    adminConfirmState.confirmLabel = options.confirmLabel || 'Confirm';
    adminConfirmState.cancelLabel = options.cancelLabel || 'Cancel';
    adminConfirmState.open = true;

    return new Promise((resolve) => {
        pendingResolver = resolve;
    });
}

export function resolveAdminConfirm(accepted) {
    const canConfirm = !accepted || !adminConfirmState.requireAcknowledge || adminConfirmState.acknowledged;
    if (!canConfirm) return;

    const resolver = pendingResolver;
    pendingResolver = null;
    Object.assign(adminConfirmState, defaultState());

    if (resolver) {
        resolver(Boolean(accepted));
    }
}
