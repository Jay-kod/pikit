<script setup>
import { computed, reactive, ref, watch } from 'vue';

const props = defineProps({
    data: { type: Object, required: true },
    savedCredentials: { type: Object, default: () => ({}) },
    saving: { type: Boolean, default: false },
    savedAt: { type: Number, default: 0 },
    testing: { type: Boolean, default: false },
    testResult: { type: Object, default: null },
    sendingTestEmail: { type: Boolean, default: false },
    testEmailResult: { type: Object, default: null },
    defaultTestEmail: { type: String, default: '' },
});

const emit = defineEmits(['save', 'test', 'send-test-email', 'refresh']);

const showApiKey = ref(false);
const recipientEmail = ref('');
const recipientEdited = ref(false);
const helpOpen = ref(false);

const credentials = reactive({
    api_key: '',
    sender_email: '',
    sender_name: '',
});

const brevoCredentials = computed(() => props.savedCredentials['brevo-email'] || {});
const apiKeyConfigured = computed(() => Boolean(brevoCredentials.value.api_key_configured));
const configured = computed(() => props.data.status === 'configured');

const trimmedApiKey = computed(() => credentials.api_key.trim());
const trimmedSenderEmail = computed(() => credentials.sender_email.trim());
const trimmedSenderName = computed(() => credentials.sender_name.trim());
const trimmedRecipient = computed(() => recipientEmail.value.trim());

const apiKeyValidation = computed(() => {
    const key = trimmedApiKey.value;
    if (key === '') return null;

    if (/\s/.test(key)) {
        return {
            level: 'error',
            message: 'Brevo API key cannot contain spaces or line breaks.',
        };
    }

    if (key.startsWith('xsmtpsib-')) {
        return {
            level: 'error',
            message: 'That is a Brevo SMTP key (xsmtpsib-...). Create a Brevo v3 API key (xkeysib-...) under SMTP & API → API Keys.',
        };
    }

    if (key.length >= 8 && !key.startsWith('xkeysib-')) {
        return {
            level: 'warning',
            message: 'Brevo v3 API keys normally start with xkeysib-. Double-check you copied an API key, not an SMTP key or secret.',
        };
    }

    return null;
});

const hasBlockingKeyError = computed(() => apiKeyValidation.value?.level === 'error');

const hasUnsavedChanges = computed(() => {
    const savedEmail = (brevoCredentials.value.sender_email || '').trim();
    const savedName = (brevoCredentials.value.sender_name || '').trim();

    return trimmedApiKey.value !== ''
        || trimmedSenderEmail.value !== savedEmail
        || trimmedSenderName.value !== savedName;
});

const canSave = computed(() => trimmedSenderEmail.value !== ''
    && trimmedSenderName.value !== ''
    && (trimmedApiKey.value !== '' || apiKeyConfigured.value)
    && !hasBlockingKeyError.value);

const canRunDiagnostics = computed(() => configured.value && !hasUnsavedChanges.value && !props.saving);

const canSendTestEmail = computed(() => canRunDiagnostics.value
    && !props.sendingTestEmail
    && trimmedRecipient.value !== '');

watch(brevoCredentials, saved => {
    credentials.api_key = '';
    credentials.sender_email = saved.sender_email || '';
    credentials.sender_name = saved.sender_name || '';
    showApiKey.value = false;
}, { immediate: true, deep: true });

watch(() => props.savedAt, () => {
    credentials.api_key = '';
    showApiKey.value = false;
});

watch(() => props.defaultTestEmail, email => {
    if (!recipientEdited.value && !recipientEmail.value && email) {
        recipientEmail.value = email;
    }
}, { immediate: true });

watch([() => props.testResult, () => props.testEmailResult], ([connection, delivery]) => {
    if ((connection && !connection.success) || (delivery && !delivery.success)) {
        helpOpen.value = true;
    }
});

function saveSettings() {
    if (!canSave.value) return;

    const payload = {
        sender_email: trimmedSenderEmail.value,
        sender_name: trimmedSenderName.value,
    };
    if (trimmedApiKey.value) payload.api_key = trimmedApiKey.value;
    emit('save', payload);
}

function discardChanges() {
    credentials.api_key = '';
    credentials.sender_email = brevoCredentials.value.sender_email || '';
    credentials.sender_name = brevoCredentials.value.sender_name || '';
    showApiKey.value = false;
}

function submitTestEmail() {
    if (!canSendTestEmail.value) return;
    emit('send-test-email', trimmedRecipient.value);
}

function formatTimestamp(value) {
    if (!value) return '';
    const date = new Date(value);
    return Number.isNaN(date.getTime()) ? '' : date.toLocaleString();
}
</script>

<template>
    <section class="page-stack email-api-page">
        <div class="page-heading-row">
            <div>
                <p class="admin-kicker">Configuration</p>
                <h1>{{ data.title }}</h1>
                <p class="admin-muted">{{ data.description }}</p>
            </div>
            <button type="button" class="admin-button" @click="emit('refresh')">
                Refresh
            </button>
        </div>

        <section class="email-overview" :class="{ 'email-overview-ready': configured }" aria-live="polite">
            <div class="email-overview-copy">
                <span class="email-overview-mark" aria-hidden="true">✉</span>
                <div>
                    <div class="email-overview-title-row">
                        <strong>{{ configured ? 'Brevo delivery is configured' : 'Brevo delivery needs setup' }}</strong>
                        <span class="email-status-pill" :class="configured ? 'email-status-pill-ready' : 'email-status-pill-pending'">
                            <span class="email-status-dot" aria-hidden="true"></span>
                            {{ configured ? 'Connected' : 'Needs setup' }}
                        </span>
                    </div>
                    <p class="admin-muted">
                        {{ configured
                            ? 'Verification emails route through Brevo v3 transactional API. Run a connection check or send a live test email below.'
                            : 'Save a Brevo v3 API key (xkeysib-...) and a verified sender address to enable transactional verification emails.' }}
                    </p>
                </div>
            </div>

            <div class="email-overview-stats">
                <div class="email-stat">
                    <strong>{{ apiKeyConfigured ? brevoCredentials.api_key_masked : 'Missing' }}</strong>
                    <span>Brevo API key</span>
                </div>
                <div class="email-stat">
                    <strong class="email-stat-truncate" :title="brevoCredentials.sender_email || 'Not set'">
                        {{ brevoCredentials.sender_email || 'Not set' }}
                    </strong>
                    <span>Verified sender</span>
                </div>
                <div class="email-stat">
                    <strong>Verify emails</strong>
                    <span>Active scope</span>
                </div>
            </div>
        </section>

        <div class="email-workbench">
            <section class="admin-card email-card">
                <header class="email-card-header">
                    <div>
                        <h2>Brevo sender &amp; API credentials</h2>
                        <p class="admin-muted">Used exclusively for customer and rider account verification emails.</p>
                    </div>
                    <span class="email-security-badge">Encrypted · TOTP</span>
                </header>

                <form class="email-form" @submit.prevent="saveSettings">
                    <div class="email-field">
                        <div class="email-label-row">
                            <label for="email-api-key">Brevo v3 API key</label>
                            <span class="email-field-hint">Starts with <code>xkeysib-</code></span>
                        </div>
                        <div class="email-key-wrap">
                            <input
                                id="email-api-key"
                                v-model="credentials.api_key"
                                class="admin-input"
                                :type="showApiKey ? 'text' : 'password'"
                                autocomplete="new-password"
                                spellcheck="false"
                                minlength="20"
                                maxlength="255"
                                :required="!apiKeyConfigured"
                                :placeholder="apiKeyConfigured ? `Saved (${brevoCredentials.api_key_masked}) — leave blank to keep` : 'xkeysib-...'"
                            >
                            <button
                                type="button"
                                class="email-visibility-toggle"
                                :aria-label="`${showApiKey ? 'Hide' : 'Show'} Brevo API key`"
                                :aria-pressed="showApiKey"
                                @click="showApiKey = !showApiKey"
                            >
                                <svg v-if="showApiKey" viewBox="0 0 24 24" aria-hidden="true">
                                    <path d="M3 3l18 18" />
                                    <path d="M10.6 10.7a2 2 0 0 0 2.7 2.7" />
                                    <path d="M9.9 5.1A10.9 10.9 0 0 1 12 5c6.5 0 10 7 10 7a16.7 16.7 0 0 1-3.4 4.4" />
                                    <path d="M6.6 6.6C4 8.3 2 12 2 12s3.5 7 10 7a10.4 10.4 0 0 0 5.4-1.5" />
                                </svg>
                                <svg v-else viewBox="0 0 24 24" aria-hidden="true">
                                    <path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7-10-7-10-7Z" />
                                    <circle cx="12" cy="12" r="3" />
                                </svg>
                            </button>
                        </div>

                        <p
                            v-if="apiKeyValidation"
                            class="email-inline-alert"
                            :class="apiKeyValidation.level === 'error' ? 'email-inline-alert-danger' : 'email-inline-alert-warning'"
                            role="alert"
                        >
                            {{ apiKeyValidation.message }}
                        </p>
                    </div>

                    <div class="email-field-grid">
                        <div class="email-field">
                            <label for="email-api-sender-email">Verified sender email</label>
                            <input
                                id="email-api-sender-email"
                                v-model="credentials.sender_email"
                                class="admin-input"
                                type="email"
                                autocomplete="email"
                                maxlength="254"
                                required
                                placeholder="verified-sender@example.com"
                            >
                        </div>

                        <div class="email-field">
                            <label for="email-api-sender-name">Sender name</label>
                            <input
                                id="email-api-sender-name"
                                v-model="credentials.sender_name"
                                class="admin-input"
                                type="text"
                                autocomplete="organization"
                                maxlength="100"
                                required
                                placeholder="Pikit"
                            >
                        </div>
                    </div>

                    <p v-if="hasUnsavedChanges" class="email-inline-alert email-inline-alert-warning">
                        You have unsaved changes. Save email settings before running diagnostics or sending a test email.
                    </p>

                    <div class="email-actions">
                        <button
                            type="submit"
                            class="admin-button admin-button-primary"
                            :disabled="saving || !canSave"
                        >
                            {{ saving ? 'Saving…' : 'Save email settings' }}
                        </button>
                        <button
                            v-if="hasUnsavedChanges"
                            type="button"
                            class="admin-button"
                            :disabled="saving"
                            @click="discardChanges"
                        >
                            Discard changes
                        </button>
                    </div>

                    <p class="email-footnote">
                        The API key is encrypted at rest and write-only. Saving requires administrator Google Authenticator verification.
                        Password-reset emails continue to use the existing mail channel.
                    </p>
                </form>
            </section>

            <div class="email-diagnostics-stack">
                <section class="admin-card email-card">
                    <header class="email-card-header">
                        <div>
                            <h2>Connection check</h2>
                            <p class="admin-muted">Verifies API key authentication and server IP authorization without sending mail.</p>
                        </div>
                        <code class="email-endpoint-pill">GET /v3/account</code>
                    </header>

                    <div class="email-actions">
                        <button
                            type="button"
                            class="admin-button"
                            :disabled="!canRunDiagnostics || testing"
                            @click="emit('test')"
                        >
                            {{ testing ? 'Testing connection…' : 'Test connection' }}
                        </button>
                    </div>

                    <div
                        v-if="testResult"
                        class="email-result"
                        :class="testResult.success ? 'email-result-success' : 'email-result-error'"
                        role="status"
                        aria-live="polite"
                    >
                        <div class="email-result-header">
                            <strong>{{ testResult.success ? 'Connection verified' : 'Connection failed' }}</strong>
                            <span v-if="testResult.http_status" class="email-http-pill">HTTP {{ testResult.http_status }}</span>
                        </div>
                        <p class="email-result-message">{{ testResult.message }}</p>
                        <p v-if="testResult.account_email" class="email-result-meta">
                            Brevo account: <code>{{ testResult.account_email }}</code>
                        </p>
                        <div v-if="testResult.hint" class="email-hint-box">
                            <strong>How to fix</strong>
                            <p>{{ testResult.hint }}</p>
                        </div>
                        <small v-if="testResult.tested_at" class="email-result-time">
                            Checked {{ formatTimestamp(testResult.tested_at) }}
                        </small>
                    </div>
                </section>

                <section class="admin-card email-card">
                    <header class="email-card-header">
                        <div>
                            <h2>Send test email</h2>
                            <p class="admin-muted">Dispatches a live transactional test message via Brevo to confirm end-to-end delivery.</p>
                        </div>
                        <code class="email-endpoint-pill">POST /v3/smtp/email</code>
                    </header>

                    <form class="email-test-form" @submit.prevent="submitTestEmail">
                        <div class="email-field">
                            <label for="email-api-test-recipient">Recipient email address</label>
                            <div class="email-test-row">
                                <input
                                    id="email-api-test-recipient"
                                    v-model="recipientEmail"
                                    class="admin-input"
                                    type="email"
                                    autocomplete="email"
                                    maxlength="254"
                                    required
                                    placeholder="you@example.com"
                                    @input="recipientEdited = true"
                                >
                                <button
                                    type="submit"
                                    class="admin-button admin-button-primary"
                                    :disabled="!canSendTestEmail"
                                >
                                    {{ sendingTestEmail ? 'Sending…' : 'Send test email' }}
                                </button>
                            </div>
                        </div>
                    </form>

                    <div
                        v-if="testEmailResult"
                        class="email-result"
                        :class="testEmailResult.success ? 'email-result-success' : 'email-result-error'"
                        role="status"
                        aria-live="polite"
                    >
                        <div class="email-result-header">
                            <strong>{{ testEmailResult.success ? 'Test email sent' : 'Delivery failed' }}</strong>
                            <span v-if="testEmailResult.http_status" class="email-http-pill">HTTP {{ testEmailResult.http_status }}</span>
                            <span v-else-if="testEmailResult.message_id" class="email-message-id-pill" :title="testEmailResult.message_id">
                                ID: {{ testEmailResult.message_id }}
                            </span>
                        </div>
                        <p class="email-result-message">{{ testEmailResult.message }}</p>
                        <p v-if="testEmailResult.success && testEmailResult.recipient_email" class="email-result-meta">
                            Sent to <code>{{ testEmailResult.recipient_email }}</code>. Check your inbox or spam folder.
                        </p>
                        <div v-if="testEmailResult.hint" class="email-hint-box">
                            <strong>How to fix</strong>
                            <p>{{ testEmailResult.hint }}</p>
                        </div>
                        <small v-if="testEmailResult.tested_at" class="email-result-time">
                            Sent {{ formatTimestamp(testEmailResult.tested_at) }}
                        </small>
                    </div>
                </section>

                <details class="admin-card email-help-card" :open="helpOpen" @toggle="helpOpen = $event.target.open">
                    <summary>Brevo setup &amp; HTTP 401 troubleshooting</summary>
                    <ol class="email-help-steps">
                        <li>
                            <strong>Use an API key, not an SMTP key:</strong>
                            In Brevo, open <strong>SMTP &amp; API → API Keys</strong> and generate a v3 key starting with <code>xkeysib-</code>. Keys starting with <code>xsmtpsib-</code> only work for SMTP relay and return HTTP 401 here.
                        </li>
                        <li>
                            <strong>Allow your server IP (common HTTP 401 cause):</strong>
                            In Brevo, open <strong>Security → Authorized IPs</strong>. Add this server's outbound IP address shown in the error message, or disable unknown-IP blocking if your hosting platform uses dynamic outbound IPs.
                        </li>
                        <li>
                            <strong>Verify your sender address:</strong>
                            Confirm that <code>{{ credentials.sender_email || 'your sender email' }}</code> is verified under <strong>Senders, Domains &amp; Dedicated IPs</strong> in Brevo before sending a test email.
                        </li>
                    </ol>
                </details>
            </div>
        </div>
    </section>
</template>

<style scoped>
.email-api-page {
    gap: 1rem;
}

.email-overview {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 1.25rem;
    border: 1px solid var(--admin-border);
    border-radius: 1rem;
    background: linear-gradient(112deg, color-mix(in srgb, var(--admin-warning) 9%, var(--admin-surface)), var(--admin-surface) 70%);
    padding: 1.05rem 1.25rem;
}

.email-overview-ready {
    background: linear-gradient(112deg, color-mix(in srgb, var(--admin-primary) 10%, var(--admin-surface)), var(--admin-surface) 70%);
}

.email-overview-copy {
    display: flex;
    min-width: 0;
    align-items: flex-start;
    gap: .85rem;
}

.email-overview-mark {
    display: grid;
    width: 2.75rem;
    height: 2.75rem;
    flex: 0 0 auto;
    place-items: center;
    border: 1px solid color-mix(in srgb, var(--admin-primary) 35%, var(--admin-border));
    border-radius: .85rem;
    background: color-mix(in srgb, var(--admin-primary) 9%, var(--admin-surface-raised));
    color: var(--admin-primary);
    font-size: 1.2rem;
}

.email-overview-title-row {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: .55rem;
}

.email-overview-title-row strong {
    font-size: .95rem;
}

.email-overview-copy p {
    margin: .3rem 0 0;
    font-size: .78rem;
    line-height: 1.45;
}

.email-status-pill {
    display: inline-flex;
    align-items: center;
    gap: .35rem;
    border: 1px solid var(--admin-border);
    border-radius: 999px;
    padding: .18rem .55rem;
    font-size: .68rem;
    font-weight: 700;
}

.email-status-pill-ready {
    border-color: color-mix(in srgb, var(--admin-primary) 38%, var(--admin-border));
    background: color-mix(in srgb, var(--admin-primary) 12%, transparent);
    color: var(--admin-primary);
}

.email-status-pill-pending {
    border-color: color-mix(in srgb, var(--admin-warning) 36%, var(--admin-border));
    background: color-mix(in srgb, var(--admin-warning) 10%, transparent);
    color: var(--admin-warning);
}

.email-status-dot {
    width: .42rem;
    height: .42rem;
    border-radius: 50%;
    background: currentColor;
}

.email-overview-stats {
    display: flex;
    align-items: stretch;
    flex: 0 0 auto;
    gap: .5rem;
}

.email-stat {
    display: grid;
    min-width: 6.75rem;
    max-width: 11.5rem;
    gap: .15rem;
    align-content: center;
    border-left: 1px solid var(--admin-border);
    padding: .15rem .75rem;
}

.email-stat strong {
    font-size: .88rem;
    line-height: 1.25;
}

.email-stat span {
    color: var(--admin-muted);
    font-size: .67rem;
}

.email-stat-truncate {
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.email-workbench {
    display: grid;
    grid-template-columns: minmax(0, 1.2fr) minmax(0, 1fr);
    align-items: start;
    gap: 1rem;
}

.email-diagnostics-stack {
    display: grid;
    gap: 1rem;
}

.email-card {
    display: grid;
    gap: .95rem;
    padding: 1.2rem;
}

.email-card-header {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: .75rem;
}

.email-card-header h2 {
    margin: 0;
    font-size: .96rem;
    font-weight: 700;
}

.email-card-header p {
    margin: .25rem 0 0;
    font-size: .76rem;
    line-height: 1.45;
}

.email-security-badge,
.email-endpoint-pill {
    flex: 0 0 auto;
    border: 1px solid var(--admin-border);
    border-radius: 999px;
    background: var(--admin-surface-raised);
    padding: .22rem .6rem;
    color: var(--admin-muted);
    font-size: .66rem;
    font-weight: 700;
    white-space: nowrap;
}

.email-endpoint-pill {
    font-family: ui-monospace, SFMono-Regular, Consolas, monospace;
}

.email-form,
.email-test-form {
    display: grid;
    gap: .85rem;
}

.email-field {
    display: grid;
    gap: .4rem;
    min-width: 0;
}

.email-label-row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: .5rem;
}

.email-field label {
    color: var(--admin-text);
    font-size: .78rem;
    font-weight: 650;
}

.email-field-hint {
    color: var(--admin-muted);
    font-size: .7rem;
}

.email-field-hint code,
.email-result-meta code,
.email-help-steps code {
    border-radius: .35rem;
    background: color-mix(in srgb, var(--admin-muted) 14%, transparent);
    padding: .08rem .35rem;
    color: var(--admin-text);
    font-family: ui-monospace, SFMono-Regular, Consolas, monospace;
    font-size: .72em;
}

.email-field-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: .75rem;
}

.email-key-wrap {
    position: relative;
}

.email-key-wrap .admin-input {
    padding-right: 2.75rem;
}

.email-visibility-toggle {
    position: absolute;
    top: 50%;
    right: .4rem;
    display: grid;
    width: 2rem;
    height: 2rem;
    place-items: center;
    border: 0;
    border-radius: .45rem;
    background: transparent;
    color: var(--admin-muted);
    padding: 0;
    transform: translateY(-50%);
}

.email-visibility-toggle:hover {
    background: color-mix(in srgb, var(--admin-muted) 12%, transparent);
    color: var(--admin-text);
}

.email-visibility-toggle:focus-visible {
    outline: 2px solid var(--admin-primary);
    outline-offset: 1px;
}

.email-visibility-toggle svg {
    width: 1.05rem;
    height: 1.05rem;
    fill: none;
    stroke: currentColor;
    stroke-linecap: round;
    stroke-linejoin: round;
    stroke-width: 1.75;
}

.email-inline-alert {
    margin: 0;
    border: 1px solid var(--admin-border);
    border-radius: .65rem;
    padding: .55rem .75rem;
    font-size: .74rem;
    line-height: 1.45;
}

.email-inline-alert-danger {
    border-color: color-mix(in srgb, var(--admin-danger) 40%, var(--admin-border));
    background: color-mix(in srgb, var(--admin-danger) 10%, var(--admin-surface-raised));
    color: var(--admin-danger);
}

.email-inline-alert-warning {
    border-color: color-mix(in srgb, var(--admin-warning) 40%, var(--admin-border));
    background: color-mix(in srgb, var(--admin-warning) 10%, var(--admin-surface-raised));
    color: var(--admin-warning);
}

.email-actions {
    display: flex;
    flex-wrap: wrap;
    gap: .55rem;
}

.email-test-row {
    display: flex;
    align-items: stretch;
    gap: .55rem;
}

.email-test-row .admin-input {
    flex: 1 1 auto;
    min-width: 0;
}

.email-test-row .admin-button {
    flex: 0 0 auto;
    white-space: nowrap;
}

.email-footnote {
    margin: 0;
    border-top: 1px solid var(--admin-border);
    padding-top: .75rem;
    color: var(--admin-muted);
    font-size: .73rem;
    line-height: 1.5;
}

.email-result {
    display: grid;
    gap: .45rem;
    border: 1px solid var(--admin-border);
    border-radius: .75rem;
    padding: .85rem .9rem;
}

.email-result-success {
    border-color: color-mix(in srgb, var(--admin-primary) 38%, var(--admin-border));
    background: color-mix(in srgb, var(--admin-primary) 8%, var(--admin-surface-raised));
}

.email-result-error {
    border-color: color-mix(in srgb, var(--admin-danger) 38%, var(--admin-border));
    background: color-mix(in srgb, var(--admin-danger) 8%, var(--admin-surface-raised));
}

.email-result-header {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: .45rem;
}

.email-result-success .email-result-header strong {
    color: var(--admin-primary);
    font-size: .8rem;
}

.email-result-error .email-result-header strong {
    color: var(--admin-danger);
    font-size: .8rem;
}

.email-http-pill,
.email-message-id-pill {
    max-width: 14rem;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
    border-radius: 999px;
    padding: .15rem .5rem;
    font-family: ui-monospace, SFMono-Regular, Consolas, monospace;
    font-size: .66rem;
    font-weight: 700;
}

.email-http-pill {
    background: color-mix(in srgb, var(--admin-danger) 16%, transparent);
    color: var(--admin-danger);
}

.email-message-id-pill {
    background: color-mix(in srgb, var(--admin-primary) 16%, transparent);
    color: var(--admin-primary);
}

.email-result-message {
    margin: 0;
    color: var(--admin-text);
    font-size: .78rem;
    line-height: 1.45;
}

.email-result-meta {
    margin: 0;
    color: var(--admin-muted);
    font-size: .73rem;
    line-height: 1.45;
}

.email-hint-box {
    display: grid;
    gap: .2rem;
    margin-top: .15rem;
    border: 1px solid color-mix(in srgb, var(--admin-warning) 35%, var(--admin-border));
    border-radius: .6rem;
    background: color-mix(in srgb, var(--admin-warning) 9%, var(--admin-surface));
    padding: .6rem .75rem;
}

.email-hint-box strong {
    color: var(--admin-warning);
    font-size: .7rem;
    text-transform: uppercase;
    letter-spacing: .04em;
}

.email-hint-box p {
    margin: 0;
    color: var(--admin-text);
    font-size: .74rem;
    line-height: 1.45;
}

.email-result-time {
    color: var(--admin-muted);
    font-size: .68rem;
}

.email-help-card {
    overflow: hidden;
}

.email-help-card > summary {
    cursor: pointer;
    color: var(--admin-text);
    font-size: .8rem;
    font-weight: 650;
    list-style-position: inside;
    padding: .9rem 1.05rem;
}

.email-help-card[open] > summary {
    border-bottom: 1px solid var(--admin-border);
}

.email-help-steps {
    display: grid;
    gap: .6rem;
    margin: 0;
    padding: .9rem 1.1rem 1rem 2rem;
    color: var(--admin-muted);
    font-size: .74rem;
    line-height: 1.5;
}

.email-help-steps strong {
    color: var(--admin-text);
}

@media (max-width: 980px) {
    .email-overview {
        flex-direction: column;
        align-items: flex-start;
    }

    .email-overview-stats {
        width: 100%;
        flex-wrap: wrap;
    }

    .email-stat:first-child {
        border-left: 0;
        padding-left: 0;
    }

    .email-workbench {
        grid-template-columns: 1fr;
    }
}

@media (max-width: 600px) {
    .email-field-grid {
        grid-template-columns: 1fr;
    }

    .email-test-row {
        flex-direction: column;
    }
}
</style>
