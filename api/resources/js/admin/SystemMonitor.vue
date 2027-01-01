<script setup>
import { computed, onUnmounted, ref, watch } from 'vue';
import { requestAdminConfirm } from './useAdminConfirm.js';

const props = defineProps({
    data: {
        type: Object,
        required: true,
    },
    csrfToken: {
        type: String,
        default: '',
    },
});

const emit = defineEmits(['updated']);

const snapshot = ref(props.data || {});
const refreshing = ref(false);
const maintenanceBusy = ref('');
const statusMessage = ref('');
const statusError = ref('');
const autoRefresh = ref(false);
let autoRefreshTimer = null;

watch(
    () => props.data,
    (next) => {
        if (next && next.collected_at) {
            snapshot.value = next;
        }
    },
);

function formatBytes(bytes) {
    if (bytes === null || bytes === undefined || !Number.isFinite(Number(bytes))) return '—';
    const num = Number(bytes);
    if (num < 1024) return `${num} B`;
    const units = ['KB', 'MB', 'GB', 'TB'];
    let value = num / 1024;
    let index = 0;
    while (value >= 1024 && index < units.length - 1) {
        value /= 1024;
        index++;
    }
    return `${value.toFixed(value >= 100 ? 0 : 1)} ${units[index]}`;
}

function formatDuration(seconds) {
    if (seconds === null || seconds === undefined || !Number.isFinite(Number(seconds))) return '—';
    const total = Math.max(0, Math.floor(Number(seconds)));
    const days = Math.floor(total / 86400);
    const hours = Math.floor((total % 86400) / 3600);
    const mins = Math.floor((total % 3600) / 60);
    if (days > 0) return `${days}d ${hours}h`;
    if (hours > 0) return `${hours}h ${mins}m`;
    return `${mins}m`;
}

function badgeClass(status) {
    if (status === 'critical') return 'admin-badge-danger';
    if (status === 'warning') return 'admin-badge-warning';
    return 'admin-badge-success';
}

function barColorClass(percent) {
    const val = Number(percent);
    if (!Number.isFinite(val)) return 'sm-bar--ok';
    if (val >= 90) return 'sm-bar--critical';
    if (val >= 75) return 'sm-bar--warning';
    return 'sm-bar--ok';
}

const overallLabel = computed(() => {
    const s = snapshot.value?.overall_status;
    if (s === 'critical') return 'Attention needed';
    if (s === 'warning') return 'Elevated usage';
    return 'Healthy';
});

const memoryPercent = computed(() => {
    const pct = snapshot.value?.memory?.system_used_percent;
    return Number.isFinite(Number(pct)) ? Number(pct) : 0;
});

const diskPercent = computed(() => {
    const pct = snapshot.value?.disk?.used_percent;
    return Number.isFinite(Number(pct)) ? Number(pct) : 0;
});

async function refreshSnapshot(background = false) {
    if (refreshing.value) return;
    refreshing.value = true;
    if (!background) {
        statusError.value = '';
    }
    try {
        const headers = {
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-CSRF-TOKEN': props.csrfToken,
            ...(background ? { 'X-Pikit-Background-Poll': '1' } : {}),
        };
        const response = await fetch('/admin/api/system-monitor', {
            credentials: 'same-origin',
            cache: 'no-store',
            headers,
        });
        const payload = await response.json().catch(() => ({}));
        if (!response.ok) {
            if (response.status === 401 && payload?.code === 'session_timeout') {
                window.location.href = '/admin/login?timeout=1';
                return;
            }
            throw new Error(payload.message || `Refresh failed (${response.status}).`);
        }
        snapshot.value = payload;
        emit('updated', payload);
    } catch (error) {
        if (!background) {
            statusError.value = error.message || 'Could not load system telemetry.';
        }
    } finally {
        refreshing.value = false;
    }
}

async function triggerMaintenance(action, meta) {
    const confirmed = await requestAdminConfirm({
        tone: action === 'trim-logs' ? 'warning' : 'primary',
        badge: 'System Maintenance',
        title: meta.title,
        description: meta.description,
        confirmLabel: meta.confirmLabel,
        cancelLabel: 'Cancel',
    });
    if (!confirmed) return;

    maintenanceBusy.value = action;
    statusMessage.value = '';
    statusError.value = '';
    try {
        const response = await fetch(`/admin/api/system-monitor/maintenance/${action}`, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': props.csrfToken,
            },
            body: JSON.stringify({}),
        });
        const payload = await response.json().catch(() => ({}));
        if (!response.ok) {
            if (response.status === 401 && payload?.code === 'session_timeout') {
                window.location.href = '/admin/login?timeout=1';
                return;
            }
            throw new Error(payload.message || `Action failed (${response.status}).`);
        }
        statusMessage.value = payload.message || 'Maintenance completed.';
        if (payload.snapshot) {
            snapshot.value = payload.snapshot;
            emit('updated', payload.snapshot);
        }
    } catch (error) {
        statusError.value = error.message || 'Maintenance action failed.';
    } finally {
        maintenanceBusy.value = '';
    }
}

watch(autoRefresh, (enabled) => {
    if (autoRefreshTimer) {
        window.clearInterval(autoRefreshTimer);
        autoRefreshTimer = null;
    }
    if (enabled) {
        autoRefreshTimer = window.setInterval(() => {
            if (!document.hidden) refreshSnapshot(true);
        }, 30000);
    }
});

onUnmounted(() => {
    if (autoRefreshTimer) window.clearInterval(autoRefreshTimer);
});
</script>

<template>
    <div class="sm-stack">
        <div class="page-heading-row">
            <div>
                <p class="admin-kicker">Host &amp; Runtime Health</p>
                <h1>System monitor</h1>
                <p class="admin-muted">
                    VPS/container disk space, memory headroom, database footprint, and rolling 15-minute API latency.
                </p>
            </div>
            <div class="heading-buttons sm-actions">
                <span class="admin-badge" :class="badgeClass(snapshot.overall_status)">
                    {{ overallLabel }}
                </span>
                <label class="sm-autorefresh-toggle">
                    <input v-model="autoRefresh" type="checkbox" class="admin-checkbox">
                    <span>Auto-refresh (30s)</span>
                </label>
                <button class="admin-button" type="button" :disabled="refreshing" @click="refreshSnapshot(false)">
                    {{ refreshing ? 'Refreshing…' : '↻ Refresh' }}
                </button>
            </div>
        </div>

        <div v-if="statusMessage" class="admin-card sm-banner sm-banner--ok" role="status">{{ statusMessage }}</div>
        <div v-if="statusError" class="error-banner" role="alert">{{ statusError }}</div>

        <!-- Top 4 Resource Gauges -->
        <section class="sm-metrics-grid" aria-label="Primary server resources">
            <article class="admin-card sm-gauge-card">
                <div class="sm-gauge-head">
                    <span class="admin-kicker">Disk space</span>
                    <span class="admin-badge" :class="badgeClass(snapshot.disk?.status)">
                        {{ snapshot.disk?.used_percent != null ? `${snapshot.disk.used_percent}%` : 'N/A' }}
                    </span>
                </div>
                <div class="sm-gauge-value">{{ formatBytes(snapshot.disk?.free_bytes) }} free</div>
                <div class="sm-gauge-sub">
                    {{ formatBytes(snapshot.disk?.used_bytes) }} used of {{ formatBytes(snapshot.disk?.total_bytes) }}
                </div>
                <div class="sm-progress" role="progressbar" :aria-valuenow="diskPercent" aria-valuemin="0" aria-valuemax="100">
                    <span class="sm-progress-fill" :class="barColorClass(diskPercent)" :style="{ width: `${Math.min(100, diskPercent)}%` }" />
                </div>
            </article>

            <article class="admin-card sm-gauge-card">
                <div class="sm-gauge-head">
                    <span class="admin-kicker">Memory</span>
                    <span class="admin-badge" :class="badgeClass(snapshot.memory?.status)">
                        {{ snapshot.memory?.system_used_percent != null ? `${snapshot.memory.system_used_percent}%` : 'PHP' }}
                    </span>
                </div>
                <div class="sm-gauge-value">
                    {{ snapshot.memory?.system_used_bytes != null ? formatBytes(snapshot.memory.system_used_bytes) : formatBytes(snapshot.memory?.php_usage_bytes) }}
                </div>
                <div class="sm-gauge-sub">
                    <template v-if="snapshot.memory?.system_total_bytes != null">
                        of {{ formatBytes(snapshot.memory.system_total_bytes) }} ({{ snapshot.memory.source }}) · PHP peak {{ formatBytes(snapshot.memory.php_peak_bytes) }}
                    </template>
                    <template v-else>
                        PHP usage · peak {{ formatBytes(snapshot.memory?.php_peak_bytes) }}
                    </template>
                </div>
                <div class="sm-progress" role="progressbar" :aria-valuenow="memoryPercent" aria-valuemin="0" aria-valuemax="100">
                    <span class="sm-progress-fill" :class="barColorClass(memoryPercent)" :style="{ width: `${Math.min(100, memoryPercent)}%` }" />
                </div>
            </article>

            <article class="admin-card sm-gauge-card">
                <div class="sm-gauge-head">
                    <span class="admin-kicker">Database</span>
                    <span class="admin-badge" :class="badgeClass(snapshot.database?.status)">
                        {{ snapshot.database?.connected ? `${snapshot.database.ping_ms} ms` : 'Offline' }}
                    </span>
                </div>
                <div class="sm-gauge-value">{{ formatBytes(snapshot.database?.total_size_bytes) }}</div>
                <div class="sm-gauge-sub">
                    {{ snapshot.database?.driver || 'db' }} {{ snapshot.database?.version || '' }} · {{ (snapshot.database?.tables || []).length }} top tables listed
                </div>
            </article>

            <article class="admin-card sm-gauge-card">
                <div class="sm-gauge-head">
                    <span class="admin-kicker">API Speed (15m)</span>
                    <span class="admin-badge" :class="badgeClass(snapshot.performance?.status)">
                        {{ snapshot.performance?.p95_latency_ms ?? 0 }} ms p95
                    </span>
                </div>
                <div class="sm-gauge-value">{{ snapshot.performance?.avg_latency_ms ?? 0 }} ms avg</div>
                <div class="sm-gauge-sub">
                    {{ snapshot.performance?.total_requests ?? 0 }} req ({{ snapshot.performance?.requests_per_minute ?? 0 }}/m) ·
                    4xx: {{ snapshot.performance?.error_4xx ?? 0 }} · 5xx: {{ snapshot.performance?.error_5xx ?? 0 }}
                </div>
            </article>
        </section>

        <div class="sm-two-col">
            <!-- Storage Breakdown & Maintenance -->
            <article class="admin-card sm-panel">
                <div class="sm-panel-head">
                    <div>
                        <p class="admin-kicker">Disk Footprint</p>
                        <h2>Storage breakdown &amp; cleanup</h2>
                    </div>
                </div>
                <div class="sm-breakdown-list">
                    <div v-for="item in snapshot.disk?.breakdown || []" :key="item.key" class="sm-breakdown-row">
                        <div>
                            <strong>{{ item.label }}</strong>
                            <small>{{ item.file_count }} file(s)</small>
                        </div>
                        <span class="sm-mono">{{ formatBytes(item.bytes) }}</span>
                    </div>
                </div>
                <div class="sm-maintenance-row">
                    <button
                        type="button"
                        class="admin-button"
                        :disabled="Boolean(maintenanceBusy)"
                        @click="triggerMaintenance('prune-stale-tokens', {
                            title: 'Prune stale & expired API tokens?',
                            description: 'Deletes expired Sanctum tokens and tokens unused for over 30 days. Active user sessions are unaffected.',
                            confirmLabel: 'Prune tokens',
                        })"
                    >
                        {{ maintenanceBusy === 'prune-stale-tokens' ? 'Pruning…' : 'Prune stale tokens' }}
                    </button>
                    <button
                        type="button"
                        class="admin-button"
                        :disabled="Boolean(maintenanceBusy)"
                        @click="triggerMaintenance('clear-app-cache', {
                            title: 'Clear application caches?',
                            description: 'Flushes reference data, public content, and dashboard metric caches without ending active user sessions.',
                            confirmLabel: 'Clear caches',
                        })"
                    >
                        {{ maintenanceBusy === 'clear-app-cache' ? 'Clearing…' : 'Clear app cache' }}
                    </button>
                    <button
                        type="button"
                        class="admin-button"
                        :disabled="Boolean(maintenanceBusy)"
                        @click="triggerMaintenance('trim-logs', {
                            title: 'Trim laravel.log?',
                            description: 'Truncates storage/logs/laravel.log on disk to reclaim storage space immediately.',
                            confirmLabel: 'Trim log',
                        })"
                    >
                        {{ maintenanceBusy === 'trim-logs' ? 'Trimming…' : 'Trim log file' }}
                    </button>
                </div>
            </article>

            <!-- Runtime, Queue, Host & Timeouts -->
            <article class="admin-card sm-panel">
                <div class="sm-panel-head">
                    <div>
                        <p class="admin-kicker">Host &amp; Sessions</p>
                        <h2>Runtime capacity</h2>
                    </div>
                </div>
                <div class="sm-kv-grid">
                    <div>
                        <small>Host / Environment</small>
                        <strong>{{ snapshot.host?.hostname }} · {{ snapshot.host?.environment }}</strong>
                    </div>
                    <div>
                        <small>PHP / Laravel</small>
                        <strong>PHP {{ snapshot.host?.php_version }} · Laravel {{ snapshot.host?.laravel_version }}</strong>
                    </div>
                    <div>
                        <small>Uptime / CPU</small>
                        <strong>
                            {{ formatDuration(snapshot.host?.uptime_seconds) }}
                            <template v-if="snapshot.host?.cpu_cores"> · {{ snapshot.host.cpu_cores }} cores</template>
                        </strong>
                    </div>
                    <div>
                        <small>Load average (1/5/15m)</small>
                        <strong>{{ snapshot.host?.load_average ? snapshot.host.load_average.join(' / ') : 'Unavailable on OS' }}</strong>
                    </div>
                    <div>
                        <small>API tokens (15m active / total)</small>
                        <strong>{{ snapshot.runtime?.active_api_tokens_15m ?? 0 }} active / {{ snapshot.runtime?.total_api_tokens ?? 0 }} total</strong>
                    </div>
                    <div>
                        <small>Web sessions / Stale tokens</small>
                        <strong>{{ snapshot.runtime?.active_web_sessions ?? '—' }} active / {{ snapshot.runtime?.expired_api_tokens ?? 0 }} expired</strong>
                    </div>
                    <div>
                        <small>Queue ({{ snapshot.runtime?.queue_connection }})</small>
                        <strong>{{ snapshot.runtime?.queue_pending_jobs ?? 0 }} pending · {{ snapshot.runtime?.failed_jobs_count ?? 0 }} failed</strong>
                    </div>
                    <div>
                        <small>Idle timeouts (Admin / Cust / Rider)</small>
                        <strong>
                            {{ snapshot.runtime?.session_timeouts?.admin_minutes ?? 15 }}m /
                            {{ snapshot.runtime?.session_timeouts?.customer_minutes ?? 30 }}m /
                            {{ snapshot.runtime?.session_timeouts?.rider_minutes ?? 60 }}m
                        </strong>
                    </div>
                </div>
            </article>
        </div>

        <div class="sm-two-col">
            <!-- Database Tables -->
            <article class="admin-card sm-panel">
                <div class="sm-panel-head">
                    <div>
                        <p class="admin-kicker">Database Growth</p>
                        <h2>Largest tables</h2>
                    </div>
                </div>
                <div class="table-wrap">
                    <table class="admin-table">
                        <thead>
                            <tr>
                                <th>Table</th>
                                <th>Rows</th>
                                <th>Size</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="tbl in snapshot.database?.tables || []" :key="tbl.name">
                                <td class="sm-mono">{{ tbl.name }}</td>
                                <td>{{ Number(tbl.rows || 0).toLocaleString() }}</td>
                                <td class="sm-mono">{{ formatBytes(tbl.size_bytes) }}</td>
                            </tr>
                            <tr v-if="!(snapshot.database?.tables || []).length">
                                <td colspan="3" class="admin-muted">No table statistics returned.</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </article>

            <!-- Slow Routes -->
            <article class="admin-card sm-panel">
                <div class="sm-panel-head">
                    <div>
                        <p class="admin-kicker">Latency Watchlist</p>
                        <h2>Slow routes (&ge; 300 ms)</h2>
                    </div>
                </div>
                <div class="table-wrap">
                    <table class="admin-table">
                        <thead>
                            <tr>
                                <th>Route</th>
                                <th>Hits</th>
                                <th>Avg</th>
                                <th>Max</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="item in snapshot.performance?.slow_routes || []" :key="item.route">
                                <td class="sm-mono">{{ item.route }}</td>
                                <td>{{ item.count }}</td>
                                <td class="sm-mono">{{ item.avg_ms }} ms</td>
                                <td class="sm-mono">{{ item.max_ms }} ms</td>
                            </tr>
                            <tr v-if="!(snapshot.performance?.slow_routes || []).length">
                                <td colspan="4" class="admin-muted">No slow routes recorded in the current window.</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </article>
        </div>
    </div>
</template>

<style scoped>
.sm-stack { display: flex; flex-direction: column; gap: 1.15rem; }
.sm-actions { align-items: center; }
.sm-autorefresh-toggle { display: inline-flex; align-items: center; gap: .45rem; font-size: .78rem; color: var(--admin-muted); cursor: pointer; }
.sm-banner { padding: .85rem 1rem; font-size: .82rem; font-weight: 600; }
.sm-banner--ok { border-color: color-mix(in srgb, var(--admin-primary) 35%, var(--admin-border)); color: var(--admin-primary); }
.sm-metrics-grid { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: .85rem; }
.sm-gauge-card { padding: 1rem 1.1rem; display: flex; flex-direction: column; gap: .45rem; }
.sm-gauge-head { display: flex; align-items: center; justify-content: space-between; gap: .5rem; }
.sm-gauge-value { font-size: 1.35rem; font-weight: 760; letter-spacing: -.03em; margin-top: .2rem; }
.sm-gauge-sub { font-size: .73rem; color: var(--admin-muted); line-height: 1.4; }
.sm-progress { margin-top: .35rem; height: .45rem; width: 100%; border-radius: 999px; background: var(--admin-surface-raised); overflow: hidden; }
.sm-progress-fill { display: block; height: 100%; border-radius: 999px; transition: width 220ms ease; }
.sm-bar--ok { background: var(--admin-primary); }
.sm-bar--warning { background: var(--admin-warning); }
.sm-bar--critical { background: var(--admin-danger); }
.sm-two-col { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 1rem; align-items: start; }
.sm-panel { padding: 1.15rem; display: flex; flex-direction: column; gap: .9rem; }
.sm-panel-head h2 { margin: .25rem 0 0; font-size: 1.05rem; letter-spacing: -.02em; }
.sm-breakdown-list { display: flex; flex-direction: column; gap: .5rem; }
.sm-breakdown-row { display: flex; align-items: center; justify-content: space-between; gap: .75rem; border: 1px solid var(--admin-border); border-radius: .65rem; background: var(--admin-surface-raised); padding: .6rem .8rem; font-size: .8rem; }
.sm-breakdown-row small { display: block; color: var(--admin-muted); font-size: .7rem; margin-top: .1rem; }
.sm-maintenance-row { display: flex; flex-wrap: wrap; gap: .55rem; padding-top: .25rem; }
.sm-kv-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: .8rem .9rem; }
.sm-kv-grid small { display: block; color: var(--admin-muted); font-size: .7rem; margin-bottom: .18rem; }
.sm-kv-grid strong { display: block; font-size: .8rem; line-height: 1.35; overflow-wrap: anywhere; }
.sm-mono { font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace; font-size: .76rem; }
@media (max-width: 1120px) {
    .sm-metrics-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    .sm-two-col { grid-template-columns: 1fr; }
}
@media (max-width: 640px) {
    .sm-metrics-grid { grid-template-columns: 1fr; }
    .sm-kv-grid { grid-template-columns: 1fr; }
}
</style>
