<script setup>
import { computed, reactive, watch } from 'vue';
import { requestAdminConfirm } from './useAdminConfirm.js';

const props = defineProps({
    data: { type: Object, required: true },
    submitting: { type: Boolean, default: false },
    deactivatingId: { type: [Number, String], default: '' },
});

const emit = defineEmits(['refresh', 'submit', 'deactivate']);

const counts = computed(() => props.data.audience_counts || {
    all: 0,
    customers: 0,
    riders: 0,
});

const defaults = computed(() => props.data.defaults || {
    app_version: '1.0.9',
    download_url: '',
});

const history = computed(() => Array.isArray(props.data.rows) ? props.data.rows : []);

const activeBannerCount = computed(() => (
    history.value.filter(item => item.is_active && item.show_banner).length
));

const form = reactive({
    type: 'app_update',
    audience: 'all',
    title: 'New Pikit app update available',
    app_version: defaults.value.app_version || '1.0.9',
    download_url: defaults.value.download_url || '',
    body: 'A new Pikit Android release is ready to install with the latest fixes and improvements.',
    highlights: [
        'Improved rider duty status (On duty / Off duty) with instant banner toggle',
        'Fixed identity verification submission & role clearance separation',
        'Faster app startup and security hardening updates',
    ],
    show_banner: true,
    send_email: false,
});

watch(
    defaults,
    next => {
        if (!form.app_version && next?.app_version) {
            form.app_version = next.app_version;
        }
        if (!form.download_url && next?.download_url) {
            form.download_url = next.download_url;
        }
    },
    { immediate: true },
);

const audienceOptions = computed(() => [
    {
        id: 'all',
        label: 'All users & riders',
        note: 'Every active customer and rider account',
        count: counts.value.all ?? 0,
    },
    {
        id: 'customers',
        label: 'Customers only',
        note: 'Active customer accounts only',
        count: counts.value.customers ?? 0,
    },
    {
        id: 'riders',
        label: 'Riders only',
        note: 'Active and pending rider accounts',
        count: counts.value.riders ?? 0,
    },
]);

const selectedRecipientCount = computed(() => counts.value[form.audience] ?? 0);

const cleanHighlights = computed(() => (
    form.highlights.map(item => String(item || '').trim()).filter(Boolean)
));

const canSubmit = computed(() => (
    !props.submitting
    && form.title.trim() !== ''
    && form.body.trim() !== ''
    && (form.type !== 'app_update' || form.app_version.trim() !== '')
));

function setType(nextType) {
    form.type = nextType;
    if (nextType === 'app_update' && !form.app_version.trim()) {
        form.app_version = defaults.value.app_version || '1.0.9';
    }
    if (nextType === 'app_update' && !form.download_url.trim()) {
        form.download_url = defaults.value.download_url || '';
    }
}

function addHighlight() {
    if (form.highlights.length >= 8) return;
    form.highlights.push('');
}

function removeHighlight(index) {
    if (form.highlights.length <= 1) {
        form.highlights[0] = '';
        return;
    }
    form.highlights.splice(index, 1);
}

async function submitBroadcast() {
    if (!canSubmit.value) return;

    const details = [
        { label: 'Alert type', value: form.type === 'app_update' ? 'App update alert' : 'General announcement' },
        { label: 'Audience', value: `${audienceLabel(form.audience)} (${selectedRecipientCount.value})` },
        { label: 'In-app banner', value: form.show_banner ? 'Shown on Home / Rider screen' : 'Alerts inbox only' },
        { label: 'Email copy', value: form.send_email ? 'Queued for registered emails' : 'Off' },
    ];
    if (form.type === 'app_update') {
        details.splice(2, 0, { label: 'Target version', value: `v${form.app_version.trim()}` });
    }

    const confirmed = await requestAdminConfirm({
        tone: 'warning',
        badge: 'Broadcast Dispatch',
        title: 'Send this alert to users now?',
        description: `This will immediately notify ${selectedRecipientCount.value} account(s) inside Pikit${form.send_email ? ' and queue emails to their addresses' : ''}.`,
        details,
        confirmLabel: 'Send broadcast',
        cancelLabel: 'Review draft',
    });
    if (!confirmed) return;

    emit('submit', {
        type: form.type,
        audience: form.audience,
        title: form.title.trim(),
        body: form.body.trim(),
        highlights: cleanHighlights.value,
        app_version: form.type === 'app_update' ? form.app_version.trim() : null,
        download_url: form.download_url.trim() || null,
        show_banner: form.show_banner,
        send_email: form.send_email,
    });
}

async function confirmDeactivate(item) {
    const confirmed = await requestAdminConfirm({
        tone: 'warning',
        badge: 'Banner Control',
        title: 'Hide this live app banner?',
        description: 'Users will no longer see the update banner on their home screen, though past notifications stay in their inbox.',
        details: [
            { label: 'Alert', value: item.title },
            { label: 'Audience', value: audienceLabel(item.audience) },
        ],
        confirmLabel: 'Hide banner',
        cancelLabel: 'Keep active',
    });
    if (!confirmed) return;
    emit('deactivate', item.id);
}

function formatDateTime(value) {
    if (!value) return 'Just now';
    const parsed = new Date(value);
    if (Number.isNaN(parsed.getTime())) return String(value);
    return parsed.toLocaleString();
}

function audienceLabel(audience) {
    return ({
        all: 'All users & riders',
        customers: 'Customers only',
        riders: 'Riders only',
    })[audience] || audience;
}
</script>

<template>
    <section class="page-stack broadcast-page" aria-labelledby="broadcast-title">
        <div class="page-heading-row">
            <div>
                <p class="admin-kicker">App updates &amp; alerts</p>
                <h1 id="broadcast-title">Broadcasts &amp; App Updates</h1>
                <p class="admin-muted">
                    Send app release alerts with key changes or general announcements directly to users and riders.
                </p>
            </div>
            <button class="admin-button" type="button" @click="$emit('refresh')">↻ Refresh</button>
        </div>

        <div class="broadcast-metrics-grid">
            <article class="admin-card broadcast-metric-card">
                <span>All recipients</span>
                <strong>{{ counts.all ?? 0 }}</strong>
                <small class="admin-muted">Active customers &amp; riders</small>
            </article>
            <article class="admin-card broadcast-metric-card">
                <span>Customers</span>
                <strong>{{ counts.customers ?? 0 }}</strong>
                <small class="admin-muted">Standard customer accounts</small>
            </article>
            <article class="admin-card broadcast-metric-card">
                <span>Riders</span>
                <strong>{{ counts.riders ?? 0 }}</strong>
                <small class="admin-muted">Approved &amp; onboarding riders</small>
            </article>
            <article class="admin-card broadcast-metric-card">
                <span>Live app banners</span>
                <strong>{{ activeBannerCount }}</strong>
                <small class="admin-muted">{{ history.length }} total sent</small>
            </article>
        </div>

        <div class="broadcast-layout">
            <form class="admin-card broadcast-composer" @submit.prevent="submitBroadcast">
                <div class="broadcast-section-head">
                    <h2>Compose new alert</h2>
                    <span class="admin-badge admin-badge-success">
                        Reaches {{ selectedRecipientCount }} account(s)
                    </span>
                </div>

                <div class="broadcast-toggle-row" role="group" aria-label="Alert type">
                    <button
                        type="button"
                        class="broadcast-type-btn"
                        :class="{ 'is-active': form.type === 'app_update' }"
                        @click="setType('app_update')"
                    >
                        App update alert
                    </button>
                    <button
                        type="button"
                        class="broadcast-type-btn"
                        :class="{ 'is-active': form.type === 'announcement' }"
                        @click="setType('announcement')"
                    >
                        General announcement
                    </button>
                </div>

                <div class="broadcast-field">
                    <span class="broadcast-label">Target audience</span>
                    <div class="broadcast-audience-grid" role="radiogroup" aria-label="Target audience">
                        <button
                            v-for="option in audienceOptions"
                            :key="option.id"
                            type="button"
                            class="broadcast-audience-card"
                            :class="{ 'is-selected': form.audience === option.id }"
                            :aria-pressed="form.audience === option.id"
                            @click="form.audience = option.id"
                        >
                            <div class="broadcast-audience-top">
                                <strong>{{ option.label }}</strong>
                                <span class="broadcast-count-pill">{{ option.count }}</span>
                            </div>
                            <small>{{ option.note }}</small>
                        </button>
                    </div>
                </div>

                <div class="broadcast-two-col">
                    <label class="broadcast-field">
                        <span class="broadcast-label">Alert title</span>
                        <input
                            v-model="form.title"
                            type="text"
                            maxlength="160"
                            required
                            class="admin-input"
                            placeholder="e.g. Pikit v1.0.8 update is ready"
                        >
                    </label>

                    <label v-if="form.type === 'app_update'" class="broadcast-field">
                        <span class="broadcast-label">New app version</span>
                        <input
                            v-model="form.app_version"
                            type="text"
                            maxlength="32"
                            required
                            class="admin-input"
                            placeholder="1.0.9"
                        >
                    </label>
                </div>

                <label class="broadcast-field">
                    <span class="broadcast-label">Download page or APK link</span>
                    <input
                        v-model="form.download_url"
                        type="url"
                        maxlength="500"
                        class="admin-input"
                        placeholder="https://pikit-api-production.up.railway.app/downloads/pikit-v1.0.17.apk"
                    >
                </label>

                <label class="broadcast-field">
                    <span class="broadcast-label">Summary message</span>
                    <textarea
                        v-model="form.body"
                        rows="3"
                        maxlength="1200"
                        required
                        class="admin-input"
                        placeholder="Short overview telling customers and riders why they should update."
                    ></textarea>
                </label>

                <div class="broadcast-field">
                    <div class="broadcast-highlights-head">
                        <span class="broadcast-label">Major changes (What's new)</span>
                        <button
                            v-if="form.highlights.length < 8"
                            type="button"
                            class="admin-button broadcast-small-btn"
                            @click="addHighlight"
                        >＋ Add bullet</button>
                    </div>
                    <div class="broadcast-highlights-list">
                        <div
                            v-for="(item, index) in form.highlights"
                            :key="index"
                            class="broadcast-highlight-row"
                        >
                            <input
                                v-model="form.highlights[index]"
                                type="text"
                                maxlength="180"
                                class="admin-input"
                                :placeholder="`Major change #${index + 1}`"
                            >
                            <button
                                type="button"
                                class="admin-button broadcast-small-btn"
                                aria-label="Remove change"
                                @click="removeHighlight(index)"
                            >✕</button>
                        </div>
                    </div>
                    <small class="admin-muted">List only key highlights so users quickly understand what changed.</small>
                </div>

                <div class="broadcast-checks">
                    <label class="broadcast-check-row">
                        <input v-model="form.show_banner" type="checkbox">
                        <span>
                            <strong>Show live alert banner on Home &amp; Rider dashboards</strong>
                            <small class="admin-muted">Automatically hides once the user updates to {{ form.app_version || 'the target version' }} or dismisses it.</small>
                        </span>
                    </label>
                    <label class="broadcast-check-row">
                        <input v-model="form.send_email" type="checkbox">
                        <span>
                            <strong>Also queue announcement email via Brevo</strong>
                            <small class="admin-muted">Dispatches queued emails to matching active accounts when Brevo is configured.</small>
                        </span>
                    </label>
                </div>

                <div class="broadcast-submit-row">
                    <span class="admin-muted">Drops immediately into Alerts inbox &amp; pushes to registered devices.</span>
                    <button
                        type="submit"
                        class="admin-button admin-button-primary"
                        :disabled="!canSubmit"
                    >
                        {{ submitting ? 'Sending alert…' : `Send alert to ${selectedRecipientCount} user(s)` }}
                    </button>
                </div>
            </form>

            <aside class="admin-card broadcast-preview-card" aria-label="App alert preview">
                <p class="admin-kicker">Mobile &amp; web preview</p>
                <h2>How users &amp; riders see it</h2>
                <p class="admin-muted">Preview of the home banner and notification card.</p>

                <div class="broadcast-preview-box">
                    <div class="broadcast-preview-top">
                        <span v-if="form.type === 'app_update' && form.app_version.trim()" class="broadcast-preview-pill">
                            Update v{{ form.app_version.trim() }}
                        </span>
                        <span v-else class="broadcast-preview-pill">Announcement</span>
                        <span class="broadcast-preview-audience">{{ audienceLabel(form.audience) }}</span>
                    </div>
                    <h3>{{ form.title.trim() || 'Alert title' }}</h3>
                    <p>{{ form.body.trim() || 'Alert summary text will appear here.' }}</p>

                    <ul v-if="cleanHighlights.length" class="broadcast-preview-list">
                        <li v-for="(item, idx) in cleanHighlights" :key="idx">{{ item }}</li>
                    </ul>

                    <span v-if="form.download_url.trim()" class="broadcast-preview-cta">
                        Download update
                    </span>
                </div>
            </aside>
        </div>

        <section class="admin-card broadcast-history-card" aria-labelledby="broadcast-history-title">
            <div class="broadcast-section-head">
                <div>
                    <h2 id="broadcast-history-title">Sent alerts &amp; update history</h2>
                    <p class="admin-muted">Recent alerts pushed to customers and riders.</p>
                </div>
            </div>

            <div v-if="history.length" class="broadcast-history-list">
                <article v-for="item in history" :key="item.id" class="broadcast-history-item">
                    <div class="broadcast-history-head">
                        <div class="broadcast-history-badges">
                            <span v-if="item.app_version" class="admin-badge admin-badge-success">v{{ item.app_version }}</span>
                            <span class="admin-badge">{{ audienceLabel(item.audience) }}</span>
                            <span
                                v-if="item.is_active && item.show_banner"
                                class="admin-badge admin-badge-warning"
                            >Live banner</span>
                        </div>
                        <span class="admin-muted broadcast-history-time">{{ formatDateTime(item.sent_at) }}</span>
                    </div>

                    <h3>{{ item.title }}</h3>
                    <p>{{ item.body }}</p>

                    <ul v-if="item.highlights?.length" class="broadcast-history-bullets">
                        <li v-for="(bullet, idx) in item.highlights" :key="idx">{{ bullet }}</li>
                    </ul>

                    <div class="broadcast-history-footer">
                        <span class="admin-muted">
                            Sent by {{ item.creator_name }} · {{ item.recipients_count }} alert(s) · {{ item.push_dispatched_count }} push job(s)
                            <template v-if="item.send_email">· Email queued</template>
                        </span>
                        <button
                            v-if="item.is_active && item.show_banner"
                            type="button"
                            class="admin-button broadcast-small-btn"
                            :disabled="String(deactivatingId) === String(item.id)"
                            @click="confirmDeactivate(item)"
                        >
                            {{ String(deactivatingId) === String(item.id) ? 'Hiding…' : 'Hide live banner' }}
                        </button>
                    </div>
                </article>
            </div>
            <p v-else class="admin-muted broadcast-empty">No broadcast alerts have been sent yet.</p>
        </section>
    </section>
</template>

<style scoped>
.broadcast-metrics-grid {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: .8rem;
}

.broadcast-metric-card {
    display: grid;
    gap: .3rem;
    padding: 1rem;
}

.broadcast-metric-card span {
    color: var(--admin-muted);
    font-size: .74rem;
    font-weight: 600;
}

.broadcast-metric-card strong {
    font-size: 1.5rem;
    font-weight: 800;
    line-height: 1.1;
}

.broadcast-metric-card small {
    font-size: .7rem;
}

.broadcast-layout {
    display: grid;
    grid-template-columns: minmax(0, 1.45fr) minmax(18rem, .85fr);
    gap: 1rem;
    align-items: start;
}

.broadcast-composer,
.broadcast-preview-card,
.broadcast-history-card {
    padding: 1.2rem;
}

.broadcast-composer {
    display: grid;
    gap: 1rem;
}

.broadcast-section-head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: .75rem;
}

.broadcast-section-head h2,
.broadcast-preview-card h2 {
    margin: 0;
    font-size: 1rem;
}

.broadcast-preview-card > p {
    margin: .3rem 0 1rem;
    font-size: .76rem;
}

.broadcast-toggle-row {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: .5rem;
    padding: .3rem;
    border: 1px solid var(--admin-border);
    border-radius: .75rem;
    background: var(--admin-surface-raised);
}

.broadcast-type-btn {
    min-height: 2.35rem;
    border: 0;
    border-radius: .55rem;
    background: transparent;
    color: var(--admin-muted);
    font-size: .8rem;
    font-weight: 700;
    transition: background-color 140ms ease, color 140ms ease;
}

.broadcast-type-btn.is-active {
    background: var(--admin-primary);
    color: #062116;
}

:root[data-theme='light'] .broadcast-type-btn.is-active {
    color: #ffffff;
}

.broadcast-field {
    display: grid;
    gap: .4rem;
}

.broadcast-label {
    font-size: .78rem;
    font-weight: 700;
}

.broadcast-audience-grid {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: .6rem;
}

.broadcast-audience-card {
    display: grid;
    gap: .25rem;
    padding: .75rem .8rem;
    border: 1px solid var(--admin-border);
    border-radius: .75rem;
    background: var(--admin-surface-raised);
    color: var(--admin-text);
    text-align: left;
    transition: border-color 140ms ease, background-color 140ms ease;
}

.broadcast-audience-card.is-selected {
    border-color: var(--admin-primary);
    background: color-mix(in srgb, var(--admin-primary) 12%, var(--admin-surface));
}

.broadcast-audience-top {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: .4rem;
}

.broadcast-audience-top strong {
    font-size: .78rem;
}

.broadcast-audience-card small {
    color: var(--admin-muted);
    font-size: .68rem;
    line-height: 1.35;
}

.broadcast-count-pill {
    border-radius: 999px;
    border: 1px solid var(--admin-border);
    background: var(--admin-surface);
    padding: .1rem .45rem;
    font-size: .68rem;
    font-weight: 700;
}

.broadcast-two-col {
    display: grid;
    grid-template-columns: minmax(0, 1.5fr) minmax(0, .75fr);
    gap: .75rem;
}

.broadcast-highlights-head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: .5rem;
}

.broadcast-highlights-list {
    display: grid;
    gap: .5rem;
}

.broadcast-highlight-row {
    display: grid;
    grid-template-columns: minmax(0, 1fr) auto;
    gap: .5rem;
}

.broadcast-small-btn {
    min-height: 2.15rem;
    padding: .35rem .65rem;
    font-size: .74rem;
}

.broadcast-checks {
    display: grid;
    gap: .6rem;
    padding: .8rem;
    border: 1px solid var(--admin-border);
    border-radius: .75rem;
    background: var(--admin-surface-raised);
}

.broadcast-check-row {
    display: flex;
    align-items: flex-start;
    gap: .6rem;
    cursor: pointer;
}

.broadcast-check-row input {
    margin-top: .2rem;
    accent-color: var(--admin-primary);
}

.broadcast-check-row span {
    display: grid;
    gap: .15rem;
}

.broadcast-check-row strong {
    font-size: .8rem;
}

.broadcast-check-row small {
    font-size: .7rem;
}

.broadcast-submit-row {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: .75rem;
}

.broadcast-submit-row > span {
    font-size: .74rem;
}

.broadcast-preview-box {
    border: 1px solid color-mix(in srgb, var(--admin-primary) 38%, var(--admin-border));
    border-radius: .95rem;
    background: color-mix(in srgb, var(--admin-primary) 8%, var(--admin-surface-raised));
    padding: 1rem;
    display: grid;
    gap: .65rem;
}

.broadcast-preview-top {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: .5rem;
}

.broadcast-preview-pill {
    display: inline-flex;
    align-items: center;
    border-radius: 999px;
    background: color-mix(in srgb, var(--admin-primary) 18%, transparent);
    color: var(--admin-primary);
    padding: .18rem .55rem;
    font-size: .68rem;
    font-weight: 800;
}

.broadcast-preview-audience {
    color: var(--admin-muted);
    font-size: .68rem;
    font-weight: 600;
}

.broadcast-preview-box h3 {
    margin: 0;
    font-size: .95rem;
}

.broadcast-preview-box p {
    margin: 0;
    font-size: .78rem;
    line-height: 1.5;
    color: var(--admin-muted);
}

.broadcast-preview-list {
    margin: 0;
    padding-left: 1.1rem;
    display: grid;
    gap: .3rem;
    font-size: .75rem;
}

.broadcast-preview-cta {
    display: inline-flex;
    justify-self: start;
    align-items: center;
    border-radius: .65rem;
    background: var(--admin-primary);
    color: #062116;
    padding: .45rem .85rem;
    font-size: .76rem;
    font-weight: 800;
}

:root[data-theme='light'] .broadcast-preview-cta {
    color: #ffffff;
}

.broadcast-history-list {
    display: grid;
    gap: .8rem;
    margin-top: 1rem;
}

.broadcast-history-item {
    border: 1px solid var(--admin-border);
    border-radius: .85rem;
    background: var(--admin-surface-raised);
    padding: .95rem 1rem;
    display: grid;
    gap: .55rem;
}

.broadcast-history-head {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: .5rem;
}

.broadcast-history-badges {
    display: flex;
    flex-wrap: wrap;
    gap: .4rem;
}

.broadcast-history-time {
    font-size: .7rem;
}

.broadcast-history-item h3 {
    margin: 0;
    font-size: .92rem;
}

.broadcast-history-item > p {
    margin: 0;
    font-size: .78rem;
    color: var(--admin-muted);
    line-height: 1.5;
}

.broadcast-history-bullets {
    margin: 0;
    padding-left: 1.15rem;
    display: grid;
    gap: .25rem;
    font-size: .75rem;
}

.broadcast-history-footer {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: .6rem;
    padding-top: .5rem;
    border-top: 1px solid var(--admin-border);
    font-size: .71rem;
}

.broadcast-empty {
    margin: 1rem 0 0;
    font-size: .8rem;
}

@media (max-width: 1100px) {
    .broadcast-metrics-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    .broadcast-layout {
        grid-template-columns: 1fr;
    }
}

@media (max-width: 767px) {
    .broadcast-audience-grid,
    .broadcast-two-col {
        grid-template-columns: 1fr;
    }
}
</style>
