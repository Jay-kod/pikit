<template>
    <section class="page-stack system-health-page">
        <article class="admin-card sh-hero-card">
            <div class="page-heading-row sh-hero-row">
                <div>
                    <p class="admin-kicker">Proactive reliability &amp; telemetry</p>
                    <div class="sh-title-row">
                        <h2>System health &amp; live incident center</h2>
                        <span :class="['admin-badge', overallBadgeClass]">
                            {{ overallLabel }}
                        </span>
                    </div>
                    <p class="admin-muted">
                        Checks infrastructure and third-party APIs automatically, and captures live user errors, failed requests, and reload-to-recover events across web and Android.
                    </p>
                </div>
                <div class="heading-buttons">
                    <button
                        type="button"
                        class="admin-button"
                        :disabled="refreshing || runningAll"
                        @click="refreshView()"
                    >
                        {{ refreshing ? 'Refreshing…' : 'Refresh view' }}
                    </button>
                    <button
                        type="button"
                        class="admin-button admin-button-primary"
                        :disabled="runningAll || refreshing"
                        @click="runAllChecks"
                    >
                        {{ runningAll ? 'Probing services…' : 'Run live checks now' }}
                    </button>
                </div>
            </div>

            <div class="sh-kpis">
                <div class="sh-kpi">
                    <span class="sh-kpi-label">Healthy components</span>
                    <strong class="sh-kpi-value">
                        {{ summary.healthy_count ?? 0 }} / {{ summary.total_components ?? components.length }}
                    </strong>
                    <span class="admin-muted sh-kpi-sub">
                        {{ summary.critical_count ?? 0 }} critical · {{ summary.warning_count ?? 0 }} warnings
                    </span>
                </div>
                <div :class="['sh-kpi', (summary.open_incidents_count ?? 0) > 0 ? 'sh-kpi-alert' : '']">
                    <span class="sh-kpi-label">Open incidents</span>
                    <strong class="sh-kpi-value">{{ summary.open_incidents_count ?? 0 }}</strong>
                    <span class="admin-muted sh-kpi-sub">
                        {{ summary.critical_incidents_count ?? 0 }} critical open · {{ summary.resolved_total ?? 0 }} resolved
                    </span>
                </div>
                <div class="sh-kpi">
                    <span class="sh-kpi-label">User failures (24h)</span>
                    <strong class="sh-kpi-value">{{ summary.user_failures_24h ?? 0 }}</strong>
                    <span class="admin-muted sh-kpi-sub">
                        5xx, timeouts, JS &amp; retry errors
                    </span>
                </div>
                <div :class="['sh-kpi', (summary.refresh_recoveries_24h ?? 0) > 0 ? 'sh-kpi-warn' : '']">
                    <span class="sh-kpi-label">Refresh recoveries (24h)</span>
                    <strong class="sh-kpi-value">{{ summary.refresh_recoveries_24h ?? 0 }}</strong>
                    <span class="admin-muted sh-kpi-sub">
                        Worked only after user refreshed
                    </span>
                </div>
            </div>

            <div class="sh-meta-strip admin-muted">
                <span>Snapshot: {{ formatDateTime(state.generated_at) }}</span>
                <span>Auto-probes run every 15 minutes</span>
                <span v-if="statusNotice" class="sh-status-notice">{{ statusNotice }}</span>
            </div>
        </article>

        <article class="admin-card">
            <div class="section-heading">
                <div>
                    <h3>External services &amp; integrations</h3>
                    <p class="admin-muted">Probes email delivery, payments, maps routing, OAuth, and Firebase push messaging.</p>
                </div>
            </div>

            <div class="sh-components-grid">
                <div
                    v-for="component in integrationComponents"
                    :key="component.id"
                    :class="['sh-component-card', `sh-component-${component.status}`]"
                >
                    <div class="sh-component-top">
                        <div>
                            <div class="sh-component-name-row">
                                <span :class="['sh-dot', `sh-dot-${component.status}`]" aria-hidden="true"></span>
                                <strong>{{ component.name }}</strong>
                            </div>
                            <span class="admin-muted sh-component-meta">
                                {{ component.configured ? 'Configured' : 'Not configured' }}
                                <template v-if="component.latency_ms !== null && component.latency_ms !== undefined">
                                    · {{ component.latency_ms }} ms
                                </template>
                                <template v-if="component.http_status">
                                    · HTTP {{ component.http_status }}
                                </template>
                            </span>
                        </div>
                        <span :class="['admin-badge', badgeClass(component.status)]">
                            {{ statusLabel(component.status) }}
                        </span>
                    </div>

                    <p class="sh-component-message">{{ component.message }}</p>

                    <div v-if="component.hint" class="sh-hint-box">
                        <strong>Suggested fix:</strong> {{ component.hint }}
                    </div>

                    <div class="sh-component-footer">
                        <span class="admin-muted sh-checked-at">
                            {{ component.checked_at ? `Checked ${formatDateTime(component.checked_at)}` : 'Awaiting live check' }}
                        </span>
                        <div class="sh-component-actions">
                            <button
                                v-if="component.manage_section"
                                type="button"
                                class="admin-button admin-button-xs"
                                @click="$emit('navigate', component.manage_section)"
                            >
                                Settings
                            </button>
                            <button
                                v-if="component.testable"
                                type="button"
                                class="admin-button admin-button-xs"
                                :disabled="testingId === component.id || runningAll"
                                @click="testSingleComponent(component.id)"
                            >
                                {{ testingId === component.id ? 'Testing…' : 'Test now' }}
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </article>

        <article class="admin-card">
            <div class="section-heading">
                <div>
                    <h3>Core backend &amp; runtime</h3>
                    <p class="admin-muted">Database connectivity, cache read/write, disk space headroom, queue failures, and API error rate.</p>
                </div>
            </div>

            <div class="sh-components-grid">
                <div
                    v-for="component in infrastructureComponents"
                    :key="component.id"
                    :class="['sh-component-card', `sh-component-${component.status}`]"
                >
                    <div class="sh-component-top">
                        <div>
                            <div class="sh-component-name-row">
                                <span :class="['sh-dot', `sh-dot-${component.status}`]" aria-hidden="true"></span>
                                <strong>{{ component.name }}</strong>
                            </div>
                            <span class="admin-muted sh-component-meta">
                                <template v-if="component.latency_ms !== null && component.latency_ms !== undefined">
                                    {{ component.latency_ms }} ms
                                </template>
                                <template v-if="component.open_fault_count > 0">
                                    · {{ component.open_fault_count }} open alerts
                                </template>
                            </span>
                        </div>
                        <span :class="['admin-badge', badgeClass(component.status)]">
                            {{ statusLabel(component.status) }}
                        </span>
                    </div>

                    <p class="sh-component-message">{{ component.message }}</p>

                    <div v-if="component.hint" class="sh-hint-box">
                        <strong>Suggested fix:</strong> {{ component.hint }}
                    </div>

                    <div class="sh-component-footer">
                        <span class="admin-muted sh-checked-at">
                            Checked {{ formatDateTime(component.checked_at) }}
                        </span>
                        <div class="sh-component-actions">
                            <button
                                v-if="component.manage_section"
                                type="button"
                                class="admin-button admin-button-xs"
                                @click="$emit('navigate', component.manage_section)"
                            >
                                System monitor
                            </button>
                            <button
                                type="button"
                                class="admin-button admin-button-xs"
                                :disabled="testingId === component.id || runningAll"
                                @click="testSingleComponent(component.id)"
                            >
                                {{ testingId === component.id ? 'Testing…' : 'Test now' }}
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </article>

        <article class="admin-card">
            <div class="page-heading-row sh-incidents-header">
                <div>
                    <h3>Live incidents &amp; user failure / refresh feed</h3>
                    <p class="admin-muted">
                        Tracks component outages, 5xx responses, failed client requests, app JS errors, and actions that only worked after refreshing.
                    </p>
                </div>
                <div class="heading-buttons">
                    <button
                        v-if="(summary.resolved_total ?? 0) > 0"
                        type="button"
                        class="admin-button"
                        :disabled="clearingResolved"
                        @click="clearResolvedIncidents"
                    >
                        {{ clearingResolved ? 'Clearing…' : `Clear resolved (${summary.resolved_total})` }}
                    </button>
                </div>
            </div>

            <div class="sh-filters">
                <select v-model="filters.status" class="admin-input sh-filter-select" @change="refreshView()">
                    <option value="open">Open incidents</option>
                    <option value="resolved">Resolved incidents</option>
                    <option value="all">All statuses</option>
                </select>
                <select v-model="filters.category" class="admin-input sh-filter-select" @change="refreshView()">
                    <option value="all">All categories</option>
                    <option value="component_fault">Component fault</option>
                    <option value="api_error">API / Request failure</option>
                    <option value="refresh_recovery">Refresh required to work</option>
                    <option value="retry_recovered">Retry recovered</option>
                    <option value="client_error">App JS crash</option>
                </select>
                <select v-model="filters.source" class="admin-input sh-filter-select" @change="refreshView()">
                    <option value="all">All platforms</option>
                    <option value="android">Android app</option>
                    <option value="web">Web app</option>
                    <option value="backend">Backend API</option>
                    <option value="health_check">Health probe</option>
                </select>
                <input
                    v-model="filters.search"
                    type="search"
                    class="admin-input sh-filter-search"
                    placeholder="Filter by component, route, or message…"
                    @keydown.enter.prevent="refreshView()"
                >
                <button type="button" class="admin-button" :disabled="refreshing" @click="refreshView()">
                    Filter
                </button>
            </div>

            <div v-if="incidentItems.length === 0" class="sh-empty-state">
                <strong>No matching incidents</strong>
                <p class="admin-muted">Everything in this view is clean right now.</p>
            </div>

            <div v-else class="table-wrap">
                <table class="admin-table">
                    <thead>
                        <tr>
                            <th>Severity / Type</th>
                            <th>Component &amp; Source</th>
                            <th>What happened &amp; suggested fix</th>
                            <th>User / Context</th>
                            <th>Count / Seen</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="item in incidentItems" :key="item.id">
                            <td>
                                <div class="sh-badges-stack">
                                    <span :class="['admin-badge', badgeClass(item.severity)]">
                                        {{ item.severity }}
                                    </span>
                                    <span class="admin-badge sh-cat-badge">
                                        {{ categoryLabel(item.category) }}
                                    </span>
                                </div>
                            </td>
                            <td>
                                <div class="sh-cell-stack">
                                    <strong>{{ item.component }}</strong>
                                    <span class="admin-muted">
                                        {{ item.source }}
                                        <template v-if="item.http_status !== null && item.http_status !== undefined">
                                            · HTTP {{ item.http_status }}
                                        </template>
                                    </span>
                                    <code v-if="item.endpoint" class="sh-code">{{ item.endpoint }}</code>
                                </div>
                            </td>
                            <td>
                                <div class="sh-cell-stack">
                                    <span>{{ item.summary }}</span>
                                    <span v-if="item.resolution_hint" class="sh-inline-hint">
                                        Fix: {{ item.resolution_hint }}
                                    </span>
                                    <span v-if="item.context?.app_version" class="admin-muted">
                                        App v{{ item.context.app_version }}
                                        <template v-if="item.context?.route"> · Route {{ item.context.route }}</template>
                                    </span>
                                </div>
                            </td>
                            <td>
                                <div v-if="item.user" class="sh-cell-stack">
                                    <strong>{{ item.user.name }}</strong>
                                    <span class="admin-muted">{{ item.user.role || item.user_role || 'user' }}</span>
                                    <span class="admin-muted">{{ item.user.email }}</span>
                                </div>
                                <span v-else class="admin-muted">
                                    {{ item.user_role || 'Guest / System' }}
                                </span>
                            </td>
                            <td>
                                <div class="sh-cell-stack">
                                    <strong>{{ item.occurrences }}x</strong>
                                    <span class="admin-muted">Last: {{ formatDateTime(item.last_seen_at) }}</span>
                                    <span class="admin-muted">First: {{ formatDateTime(item.first_seen_at) }}</span>
                                </div>
                            </td>
                            <td>
                                <button
                                    v-if="item.status === 'open'"
                                    type="button"
                                    class="admin-button admin-button-xs"
                                    :disabled="resolvingId === item.id"
                                    @click="resolveIncident(item)"
                                >
                                    {{ resolvingId === item.id ? 'Saving…' : 'Mark resolved' }}
                                </button>
                                <span v-else class="admin-badge admin-badge-success">
                                    Resolved
                                </span>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </article>
    </section>
</template>

<script setup>
import { computed, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue';

const props = defineProps({
    data: { type: Object, required: true },
    csrfToken: { type: String, required: true },
});

const emit = defineEmits(['updated', 'navigate', 'incidents-changed']);

const state = ref(props.data || {});
watch(() => props.data, (next) => {
    if (next) state.value = next;
});

const filters = reactive({
    status: 'open',
    category: 'all',
    source: 'all',
    search: '',
});

const refreshing = ref(false);
const runningAll = ref(false);
const testingId = ref('');
const resolvingId = ref(null);
const clearingResolved = ref(false);
const statusNotice = ref('');
let pollTimer = null;

const summary = computed(() => state.value?.summary || {});
const components = computed(() => state.value?.components || []);
const integrationComponents = computed(() => components.value.filter((item) => item.group === 'integrations'));
const infrastructureComponents = computed(() => components.value.filter((item) => item.group !== 'integrations'));
const incidentItems = computed(() => state.value?.incidents?.rows || []);

const overallBadgeClass = computed(() => {
    const s = summary.value.overall_status;
    if (s === 'critical') return 'admin-badge-danger';
    if (s === 'degraded') return 'admin-badge-warning';
    return 'admin-badge-success';
});

const overallLabel = computed(() => {
    const s = summary.value.overall_status;
    if (s === 'critical') return 'Attention needed';
    if (s === 'degraded') return 'Degraded';
    return 'All systems healthy';
});

function badgeClass(status) {
    if (status === 'critical') return 'admin-badge-danger';
    if (status === 'warning' || status === 'degraded') return 'admin-badge-warning';
    if (status === 'info') return '';
    return 'admin-badge-success';
}

function statusLabel(status) {
    if (status === 'critical') return 'Fault';
    if (status === 'warning') return 'Warning';
    return 'Healthy';
}

function categoryLabel(category) {
    return {
        component_fault: 'Component fault',
        api_error: 'API error',
        refresh_recovery: 'Refresh recovery',
        retry_recovered: 'Retry recovered',
        client_error: 'Client error',
    }[category] || category;
}

function formatDateTime(value) {
    if (!value) return 'N/A';
    const d = new Date(value);
    return Number.isNaN(d.getTime()) ? String(value) : d.toLocaleString();
}

function queryParams() {
    const params = new URLSearchParams();
    params.set('status', filters.status);
    params.set('category', filters.category);
    params.set('source', filters.source);
    if (filters.search.trim()) params.set('search', filters.search.trim());
    return params.toString();
}

function applyOverview(payload) {
    state.value = payload;
    emit('updated', payload);
    emit('incidents-changed', payload?.summary?.open_incidents_count ?? 0);
}

async function refreshView(silent = false) {
    if (!silent) refreshing.value = true;
    try {
        const res = await fetch(`/admin/api/system-health?${queryParams()}`, {
            headers: { Accept: 'application/json' },
            credentials: 'same-origin',
        });
        if (!res.ok) return;
        const json = await res.json();
        applyOverview(json);
    } finally {
        refreshing.value = false;
    }
}

async function runAllChecks() {
    runningAll.value = true;
    statusNotice.value = '';
    try {
        const res = await fetch(`/admin/api/system-health/check-all?${queryParams()}`, {
            method: 'POST',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': props.csrfToken,
            },
            credentials: 'same-origin',
        });
        const json = await res.json();
        if (res.ok) {
            applyOverview(json);
            statusNotice.value = 'Live probes completed across all components.';
        }
    } finally {
        runningAll.value = false;
    }
}

async function testSingleComponent(componentId) {
    testingId.value = componentId;
    statusNotice.value = '';
    try {
        const res = await fetch(`/admin/api/system-health/components/${encodeURIComponent(componentId)}/check?${queryParams()}`, {
            method: 'POST',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': props.csrfToken,
            },
            credentials: 'same-origin',
        });
        const json = await res.json();
        if (res.ok && json.overview) {
            applyOverview(json.overview);
            statusNotice.value = `${json.tested_component?.name || componentId}: ${json.tested_component?.status?.toUpperCase()}`;
        }
    } finally {
        testingId.value = '';
    }
}

async function resolveIncident(item) {
    resolvingId.value = item.id;
    try {
        const res = await fetch(`/admin/api/system-health/incidents/${item.id}/resolve?${queryParams()}`, {
            method: 'POST',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': props.csrfToken,
            },
            credentials: 'same-origin',
            body: JSON.stringify({ note: 'Marked resolved by administrator.' }),
        });
        const json = await res.json();
        if (res.ok && json.overview) {
            applyOverview(json.overview);
        }
    } finally {
        resolvingId.value = null;
    }
}

async function clearResolvedIncidents() {
    clearingResolved.value = true;
    try {
        const res = await fetch(`/admin/api/system-health/incidents/clear-resolved?${queryParams()}`, {
            method: 'POST',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': props.csrfToken,
            },
            credentials: 'same-origin',
        });
        const json = await res.json();
        if (res.ok && json.overview) {
            applyOverview(json.overview);
            statusNotice.value = `Cleared ${json.deleted_count ?? 0} resolved incident record(s).`;
        }
    } finally {
        clearingResolved.value = false;
    }
}

onMounted(() => {
    pollTimer = globalThis.setInterval(() => refreshView(true), 30_000);
});

onBeforeUnmount(() => {
    if (pollTimer) {
        globalThis.clearInterval(pollTimer);
        pollTimer = null;
    }
});
</script>

<style scoped>
.sh-title-row {
    display: flex;
    align-items: center;
    gap: 0.65rem;
    flex-wrap: wrap;
}

.sh-hero-card {
    display: flex;
    flex-direction: column;
    gap: 1rem;
}

.sh-kpis {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(190px, 1fr));
    gap: 0.85rem;
}

.sh-kpi {
    border: 1px solid var(--admin-border);
    border-radius: 14px;
    padding: 0.9rem 1rem;
    background: var(--admin-surface-raised);
    display: flex;
    flex-direction: column;
    gap: 0.2rem;
}

.sh-kpi-alert {
    border-color: rgba(239, 68, 68, 0.45);
    background: rgba(239, 68, 68, 0.08);
}

.sh-kpi-warn {
    border-color: rgba(245, 158, 11, 0.45);
    background: rgba(245, 158, 11, 0.08);
}

.sh-kpi-label {
    font-size: 0.78rem;
    font-weight: 600;
    color: var(--admin-muted);
}

.sh-kpi-value {
    font-size: 1.5rem;
    line-height: 1.2;
}

.sh-kpi-sub {
    font-size: 0.76rem;
}

.sh-meta-strip {
    display: flex;
    flex-wrap: wrap;
    gap: 1rem;
    font-size: 0.8rem;
}

.sh-status-notice {
    color: var(--admin-primary);
    font-weight: 600;
}

.sh-components-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(290px, 1fr));
    gap: 0.9rem;
    margin-top: 0.9rem;
}

.sh-component-card {
    border: 1px solid var(--admin-border);
    border-radius: 14px;
    padding: 0.95rem 1rem;
    display: flex;
    flex-direction: column;
    gap: 0.65rem;
    background: var(--admin-surface);
}

.sh-component-critical {
    border-color: rgba(239, 68, 68, 0.5);
    background: rgba(239, 68, 68, 0.05);
}

.sh-component-warning {
    border-color: rgba(245, 158, 11, 0.45);
}

.sh-component-top {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    gap: 0.65rem;
}

.sh-component-name-row {
    display: flex;
    align-items: center;
    gap: 0.45rem;
}

.sh-dot {
    width: 9px;
    height: 9px;
    border-radius: 999px;
    display: inline-block;
    flex-shrink: 0;
}

.sh-dot-healthy {
    background: #10b981;
    box-shadow: 0 0 0 3px rgba(16, 185, 129, 0.18);
}

.sh-dot-warning {
    background: #f59e0b;
    box-shadow: 0 0 0 3px rgba(245, 158, 11, 0.18);
}

.sh-dot-critical {
    background: #ef4444;
    box-shadow: 0 0 0 3px rgba(239, 68, 68, 0.22);
}

.sh-component-meta {
    display: block;
    font-size: 0.78rem;
    margin-top: 0.15rem;
}

.sh-component-message {
    margin: 0;
    font-size: 0.88rem;
    line-height: 1.45;
}

.sh-hint-box {
    font-size: 0.8rem;
    line-height: 1.45;
    padding: 0.55rem 0.7rem;
    border-radius: 10px;
    border: 1px solid rgba(245, 158, 11, 0.35);
    background: rgba(245, 158, 11, 0.08);
}

.sh-component-footer {
    margin-top: auto;
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 0.5rem;
    padding-top: 0.35rem;
    border-top: 1px solid var(--admin-border);
}

.sh-checked-at {
    font-size: 0.75rem;
}

.sh-component-actions {
    display: flex;
    gap: 0.4rem;
}

.admin-button-xs {
    padding: 0.3rem 0.65rem;
    font-size: 0.78rem;
}

.sh-filters {
    display: flex;
    flex-wrap: wrap;
    gap: 0.6rem;
    margin: 0.9rem 0 1rem;
}

.sh-filter-select {
    width: auto;
    min-width: 155px;
}

.sh-filter-search {
    flex: 1;
    min-width: 210px;
}

.sh-empty-state {
    border: 1px dashed var(--admin-border);
    border-radius: 12px;
    padding: 1.6rem;
    text-align: center;
}

.sh-badges-stack,
.sh-cell-stack {
    display: flex;
    flex-direction: column;
    gap: 0.25rem;
    align-items: flex-start;
}

.sh-cat-badge {
    background: rgba(148, 163, 184, 0.16);
    color: var(--admin-text);
}

.sh-code {
    font-size: 0.75rem;
    background: rgba(148, 163, 184, 0.14);
    padding: 0.15rem 0.4rem;
    border-radius: 6px;
    word-break: break-all;
}

.sh-inline-hint {
    font-size: 0.8rem;
    color: #d97706;
    font-weight: 500;
}
</style>
