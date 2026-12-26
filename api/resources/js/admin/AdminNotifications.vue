<script setup>
import { computed, onUnmounted, ref, watch } from 'vue';
import { requestAdminConfirm } from './useAdminConfirm.js';

const props = defineProps({
    data: { type: Object, required: true },
    filters: {
        type: Object,
        default: () => ({ state: 'all', category: 'all', search: '', page: 1, per_page: 25 }),
    },
    refreshing: { type: Boolean, default: false },
    busyId: { type: String, default: '' },
    bulkBusy: { type: Boolean, default: false },
});

const emit = defineEmits([
    'update-filters',
    'refresh',
    'mark-read',
    'mark-unread',
    'mark-all-read',
    'delete',
    'clear-read',
    'open-job',
    'open-customer',
]);

const searchInput = ref(props.filters.search || '');
let searchDebounceTimer = null;

watch(() => props.filters.search, value => {
    const next = value || '';
    if (next !== searchInput.value) {
        searchInput.value = next;
    }
});

onUnmounted(() => {
    if (searchDebounceTimer) {
        clearTimeout(searchDebounceTimer);
    }
});

const summary = computed(() => props.data.summary || {
    total: props.data.rows?.length || 0,
    unread: props.data.unread_count || 0,
    read: 0,
    attention: 0,
    categories: { deliveries: 0, reassignments: 0, drafts: 0, system: 0 },
});

const pagination = computed(() => props.data.pagination || {
    current_page: 1,
    last_page: 1,
    per_page: 25,
    total: props.data.rows?.length || 0,
});

const rows = computed(() => Array.isArray(props.data.rows) ? props.data.rows : []);

const activeState = computed(() => props.filters.state || 'all');
const activeCategory = computed(() => props.filters.category || 'all');

const hasActiveFilters = computed(() => activeState.value !== 'all'
    || activeCategory.value !== 'all'
    || (props.filters.search || '').trim() !== '');

const stateTabs = computed(() => [
    { id: 'all', label: 'All', count: summary.value.total ?? 0 },
    { id: 'unread', label: 'Unread', count: summary.value.unread ?? 0 },
    { id: 'attention', label: 'Needs attention', count: summary.value.attention ?? 0 },
    { id: 'read', label: 'Read', count: summary.value.read ?? 0 },
]);

const categoryChips = computed(() => {
    const counts = summary.value.categories || {};

    return [
        { id: 'all', label: 'All types', count: summary.value.total ?? 0 },
        { id: 'deliveries', label: 'Deliveries', count: counts.deliveries ?? 0 },
        { id: 'reassignments', label: 'Reassignments', count: counts.reassignments ?? 0 },
        { id: 'drafts', label: 'Drafts', count: counts.drafts ?? 0 },
        { id: 'system', label: 'System', count: counts.system ?? 0 },
    ];
});

const groupedRows = computed(() => {
    const groups = [
        { id: 'today', label: 'Today', items: [] },
        { id: 'yesterday', label: 'Yesterday', items: [] },
        { id: 'earlier', label: 'Earlier', items: [] },
    ];
    const now = new Date();
    const startOfToday = new Date(now.getFullYear(), now.getMonth(), now.getDate()).getTime();
    const startOfYesterday = startOfToday - 86_400_000;

    for (const item of rows.value) {
        const parsed = item.created_at ? new Date(item.created_at).getTime() : NaN;
        if (Number.isNaN(parsed) || parsed >= startOfToday) {
            groups[0].items.push(item);
        } else if (parsed >= startOfYesterday) {
            groups[1].items.push(item);
        } else {
            groups[2].items.push(item);
        }
    }

    return groups.filter(group => group.items.length > 0);
});

const rangeSummary = computed(() => {
    const total = pagination.value.total || 0;
    if (total === 0) return '0 notifications';
    const start = ((pagination.value.current_page - 1) * pagination.value.per_page) + 1;
    const end = Math.min(total, start + rows.value.length - 1);
    return `Showing ${start}–${end} of ${total}`;
});

const emptyStateContent = computed(() => {
    if (hasActiveFilters.value) {
        if ((props.filters.search || '').trim() !== '') {
            return {
                title: 'No matching notifications',
                description: 'Try another search keyword or clear your active filters.',
                canReset: true,
            };
        }
        if (activeState.value === 'unread') {
            return {
                title: "You're all caught up",
                description: 'Every notification in this filter is already marked as read.',
                canReset: true,
            };
        }
        if (activeState.value === 'attention') {
            return {
                title: 'No alerts needing attention',
                description: 'No failed deliveries, disputes, cancellations, or reassignments are active.',
                canReset: true,
            };
        }

        return {
            title: 'No notifications in this view',
            description: 'Switch filters or reset to view your full operations inbox.',
            canReset: true,
        };
    }

    return {
        title: 'No delivery updates yet',
        description: 'New delivery requests, rider assignments, and status updates will appear here automatically.',
        canReset: false,
    };
});

function handleSearchInput(event) {
    searchInput.value = event.target.value;
    if (searchDebounceTimer) clearTimeout(searchDebounceTimer);
    searchDebounceTimer = setTimeout(() => {
        emit('update-filters', { search: searchInput.value.trim(), page: 1 });
    }, 280);
}

function clearSearch() {
    if (searchDebounceTimer) clearTimeout(searchDebounceTimer);
    searchInput.value = '';
    emit('update-filters', { search: '', page: 1 });
}

function selectState(state) {
    emit('update-filters', { state, page: 1 });
}

function selectCategory(category) {
    emit('update-filters', { category, page: 1 });
}

function resetFilters() {
    if (searchDebounceTimer) clearTimeout(searchDebounceTimer);
    searchInput.value = '';
    emit('update-filters', { state: 'all', category: 'all', search: '', page: 1 });
}

function triggerMarkAllRead() {
    emit('mark-all-read', activeCategory.value);
}

async function triggerClearRead() {
    const readCount = Number(summary.value.read || 0);
    const confirmed = await requestAdminConfirm({
        tone: 'danger',
        badge: 'Inbox Cleanup',
        title: 'Clear all read notifications?',
        description: 'All notifications already marked as read will be permanently removed from your admin inbox.',
        details: [
            { label: 'Items to remove', value: `${readCount} read notification(s)` },
        ],
        confirmLabel: 'Clear read',
        cancelLabel: 'Keep all',
    });
    if (!confirmed) return;
    emit('clear-read');
}

async function triggerDelete(item) {
    const confirmed = await requestAdminConfirm({
        tone: 'danger',
        badge: 'Delete Alert',
        title: 'Delete this notification?',
        description: 'This removes the notification from your admin inbox.',
        details: [
            { label: 'Subject', value: item.title || item.message || 'Operational alert' },
            { label: 'Category', value: categoryLabel(item.category) },
        ],
        confirmLabel: 'Delete',
        cancelLabel: 'Keep',
    });
    if (!confirmed) return;
    emit('delete', item.id);
}

function changePage(page) {
    if (page < 1 || page > pagination.value.last_page) return;
    emit('update-filters', { page });
}

function categoryLabel(category) {
    return {
        deliveries: 'Delivery',
        reassignments: 'Reassignment',
        drafts: 'Draft',
        system: 'System',
    }[category] || 'Update';
}

function severityLabel(item) {
    if (item.severity === 'critical') return 'Urgent';
    if (item.severity === 'warning') return 'Attention';
    if (item.severity === 'success') return 'Completed';
    return 'Update';
}

function formatStatus(value) {
    return value ? String(value).replaceAll('_', ' ') : '';
}

function formatExactTime(iso) {
    if (!iso) return '';
    const date = new Date(iso);
    return Number.isNaN(date.getTime()) ? '' : date.toLocaleString();
}

function formatRelativeTime(iso) {
    if (!iso) return '';
    const date = new Date(iso);
    if (Number.isNaN(date.getTime())) return '';

    const diffSeconds = Math.floor((Date.now() - date.getTime()) / 1000);
    if (diffSeconds < 45) return 'Just now';
    const diffMinutes = Math.floor(diffSeconds / 60);
    if (diffMinutes < 60) return `${diffMinutes}m ago`;
    const diffHours = Math.floor(diffMinutes / 60);
    if (diffHours < 24) return `${diffHours}h ago`;
    const diffDays = Math.floor(diffHours / 24);
    if (diffDays === 1) {
        return `Yesterday ${date.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' })}`;
    }
    if (diffDays < 7) return `${diffDays}d ago`;

    return date.toLocaleDateString([], { month: 'short', day: 'numeric' });
}
</script>

<template>
    <section class="page-stack notifications-page">
        <div class="page-heading-row">
            <div>
                <p class="admin-kicker">Operations</p>
                <h1>{{ data.title || 'Notifications' }}</h1>
                <p class="admin-muted">Real-time operational updates across deliveries, rider assignments, and customer drafts.</p>
            </div>

            <div class="notifications-header-actions">
                <button
                    type="button"
                    class="admin-button admin-button-primary"
                    :disabled="bulkBusy || (summary.unread || 0) === 0"
                    @click="triggerMarkAllRead"
                >
                    {{ bulkBusy ? 'Updating…' : activeCategory === 'all' ? `Mark all read (${summary.unread || 0})` : `Mark ${categoryLabel(activeCategory).toLowerCase()} read` }}
                </button>

                <button
                    type="button"
                    class="admin-button"
                    :disabled="bulkBusy || (summary.read || 0) === 0"
                    @click="triggerClearRead"
                >
                    Clear read ({{ summary.read || 0 }})
                </button>

                <button
                    type="button"
                    class="admin-button"
                    :disabled="refreshing || bulkBusy"
                    @click="emit('refresh')"
                >
                    {{ refreshing ? 'Refreshing…' : 'Refresh' }}
                </button>
            </div>
        </div>

        <section class="notifications-overview" :class="{ 'notifications-overview-unread': (summary.unread || 0) > 0 }" aria-live="polite">
            <div class="notifications-overview-copy">
                <span class="notifications-overview-mark" aria-hidden="true">
                    <svg viewBox="0 0 24 24">
                        <path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9" />
                        <path d="M10 21h4" />
                    </svg>
                </span>
                <div>
                    <div class="notifications-overview-title-row">
                        <strong>
                            {{ (summary.unread || 0) > 0
                                ? `${summary.unread} unread notification${summary.unread === 1 ? '' : 's'}`
                                : 'Inbox caught up' }}
                        </strong>
                        <span
                            v-if="(summary.attention || 0) > 0"
                            class="notifications-attention-pill"
                        >
                            {{ summary.attention }} needing attention
                        </span>
                    </div>
                    <p class="admin-muted">
                        {{ (summary.attention || 0) > 0
                            ? 'Prioritize failed deliveries, disputes, cancellations, and rider reassignments first.'
                            : 'Live operational updates refresh automatically while this page is visible.' }}
                    </p>
                </div>
            </div>

            <div class="notifications-overview-stats">
                <button
                    type="button"
                    class="notifications-stat"
                    :class="{ 'notifications-stat-active': activeState === 'unread' }"
                    @click="selectState(activeState === 'unread' ? 'all' : 'unread')"
                >
                    <strong class="notifications-stat-primary">{{ summary.unread || 0 }}</strong>
                    <span>Unread</span>
                </button>
                <button
                    type="button"
                    class="notifications-stat"
                    :class="{ 'notifications-stat-active': activeState === 'attention' }"
                    @click="selectState(activeState === 'attention' ? 'all' : 'attention')"
                >
                    <strong class="notifications-stat-warning">{{ summary.attention || 0 }}</strong>
                    <span>Needs attention</span>
                </button>
                <button
                    type="button"
                    class="notifications-stat"
                    :class="{ 'notifications-stat-active': activeState === 'all' }"
                    @click="selectState('all')"
                >
                    <strong>{{ summary.total || 0 }}</strong>
                    <span>Total</span>
                </button>
                <button
                    type="button"
                    class="notifications-stat"
                    :class="{ 'notifications-stat-active': activeState === 'read' }"
                    @click="selectState(activeState === 'read' ? 'all' : 'read')"
                >
                    <strong>{{ summary.read || 0 }}</strong>
                    <span>Read</span>
                </button>
            </div>
        </section>

        <section class="admin-card notifications-toolbar">
            <div class="notifications-toolbar-top">
                <div class="notifications-state-tabs" role="tablist" aria-label="Notification status filter">
                    <button
                        v-for="tab in stateTabs"
                        :key="tab.id"
                        type="button"
                        role="tab"
                        :aria-selected="activeState === tab.id"
                        class="notifications-tab"
                        :class="{ 'notifications-tab-active': activeState === tab.id }"
                        @click="selectState(tab.id)"
                    >
                        {{ tab.label }}
                        <span>{{ tab.count }}</span>
                    </button>
                </div>

                <label class="notifications-search" for="admin-notifications-search">
                    <svg class="notifications-search-icon" viewBox="0 0 24 24" aria-hidden="true">
                        <circle cx="11" cy="11" r="7" />
                        <path d="m20 20-3.5-3.5" />
                    </svg>
                    <input
                        id="admin-notifications-search"
                        :value="searchInput"
                        class="admin-input"
                        type="search"
                        placeholder="Search by job ref, actor, status, or reason…"
                        @input="handleSearchInput"
                    >
                    <button
                        v-if="searchInput"
                        type="button"
                        class="notifications-search-clear"
                        aria-label="Clear notification search"
                        @click="clearSearch"
                    >
                        ×
                    </button>
                </label>
            </div>

            <div class="notifications-category-row" role="group" aria-label="Notification category filter">
                <button
                    v-for="chip in categoryChips"
                    :key="chip.id"
                    type="button"
                    class="notifications-category-chip"
                    :class="{ 'notifications-category-chip-active': activeCategory === chip.id }"
                    @click="selectCategory(chip.id)"
                >
                    {{ chip.label }}
                    <span>{{ chip.count }}</span>
                </button>

                <button
                    v-if="hasActiveFilters"
                    type="button"
                    class="notifications-reset-link"
                    @click="resetFilters"
                >
                    Reset filters
                </button>
            </div>
        </section>

        <div v-if="groupedRows.length" class="notifications-groups">
            <section v-for="group in groupedRows" :key="group.id" class="notifications-group">
                <header class="notifications-group-heading">
                    <h2>{{ group.label }}</h2>
                    <span>{{ group.items.length }}</span>
                </header>

                <div class="notifications-feed">
                    <article
                        v-for="item in group.items"
                        :key="item.id"
                        class="notification-card"
                        :class="[
                            `notification-severity-${item.severity || 'info'}`,
                            item.is_read ? 'notification-card-read' : 'notification-card-unread',
                        ]"
                    >
                        <div class="notification-icon-col">
                            <span class="notification-icon-badge" :class="`notification-icon-${item.severity || 'info'}`" aria-hidden="true">
                                <svg v-if="item.severity === 'critical'" viewBox="0 0 24 24">
                                    <path d="M12 9v4" />
                                    <path d="M12 17h.01" />
                                    <path d="M10.3 3.9 1.8 18.1A2 2 0 0 0 3.5 21h17a2 2 0 0 0 1.7-2.9L13.7 3.9a2 2 0 0 0-3.4 0Z" />
                                </svg>
                                <svg v-else-if="item.category === 'reassignments'" viewBox="0 0 24 24">
                                    <path d="M16 3h5v5" />
                                    <path d="M4 20 21 3" />
                                    <path d="M21 16v5h-5" />
                                    <path d="M15 15 21 21" />
                                    <path d="M4 4 9 9" />
                                </svg>
                                <svg v-else-if="item.category === 'drafts'" viewBox="0 0 24 24">
                                    <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8Z" />
                                    <path d="M14 2v6h6" />
                                </svg>
                                <svg v-else-if="item.severity === 'success'" viewBox="0 0 24 24">
                                    <path d="M20 6 9 17l-5-5" />
                                </svg>
                                <svg v-else viewBox="0 0 24 24">
                                    <path d="M10 17h4V5H2v12h3" />
                                    <path d="M20 17h2v-3.3a4 4 0 0 0-1.2-2.8L19 9h-5" />
                                    <circle cx="7.5" cy="17.5" r="2.5" />
                                    <circle cx="17.5" cy="17.5" r="2.5" />
                                </svg>
                            </span>
                        </div>

                        <div class="notification-main">
                            <header class="notification-header">
                                <div class="notification-title-group">
                                    <span v-if="!item.is_read" class="notification-unread-dot" aria-label="Unread"></span>
                                    <h3>{{ item.title }}</h3>
                                    <span class="notification-severity-pill" :class="`notification-pill-${item.severity || 'info'}`">
                                        {{ severityLabel(item) }}
                                    </span>
                                    <button
                                        v-if="item.job_id && item.reference"
                                        type="button"
                                        class="notification-ref-chip"
                                        @click="emit('open-job', item.job_id)"
                                    >
                                        {{ item.reference }}
                                    </button>
                                </div>

                                <time
                                    class="notification-time"
                                    :datetime="item.created_at"
                                    :title="formatExactTime(item.created_at)"
                                >
                                    {{ formatRelativeTime(item.created_at) }}
                                </time>
                            </header>

                            <p v-if="item.body" class="notification-body">{{ item.body }}</p>

                            <div v-if="item.reason" class="notification-reason">
                                <strong>Reason:</strong>
                                <span>{{ item.reason }}</span>
                            </div>

                            <footer class="notification-footer">
                                <div class="notification-meta">
                                    <span class="notification-meta-chip">
                                        {{ categoryLabel(item.category) }}
                                    </span>
                                    <span class="notification-meta-text">
                                        By <strong>{{ item.actor || 'System' }}</strong>
                                    </span>
                                    <span v-if="item.status" class="notification-transition-chip">
                                        <template v-if="item.from_status">
                                            {{ formatStatus(item.from_status) }} → {{ formatStatus(item.status) }}
                                        </template>
                                        <template v-else>
                                            {{ formatStatus(item.status) }}
                                        </template>
                                    </span>
                                </div>

                                <div class="notification-actions">
                                    <button
                                        v-if="item.job_id"
                                        type="button"
                                        class="row-action row-action-primary"
                                        @click="emit('open-job', item.job_id)"
                                    >
                                        View job
                                    </button>
                                    <button
                                        v-else-if="item.customer_id"
                                        type="button"
                                        class="row-action"
                                        @click="emit('open-customer', item.customer_id)"
                                    >
                                        View customer
                                    </button>

                                    <button
                                        v-if="!item.is_read"
                                        type="button"
                                        class="row-action"
                                        :disabled="busyId === item.id || bulkBusy"
                                        @click="emit('mark-read', item.id)"
                                    >
                                        {{ busyId === item.id ? 'Saving…' : 'Mark read' }}
                                    </button>
                                    <button
                                        v-else
                                        type="button"
                                        class="row-action"
                                        :disabled="busyId === item.id || bulkBusy"
                                        @click="emit('mark-unread', item.id)"
                                    >
                                        {{ busyId === item.id ? 'Saving…' : 'Mark unread' }}
                                    </button>

                                    <button
                                        type="button"
                                        class="row-action row-action-danger"
                                        :disabled="busyId === item.id || bulkBusy"
                                        aria-label="Delete notification"
                                        @click="triggerDelete(item)"
                                    >
                                        Delete
                                    </button>
                                </div>
                            </footer>
                        </div>
                    </article>
                </div>
            </section>
        </div>

        <section v-else class="admin-card notifications-empty">
            <span class="notifications-empty-mark" aria-hidden="true">
                <svg viewBox="0 0 24 24">
                    <path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9" />
                    <path d="M10 21h4" />
                </svg>
            </span>
            <h2>{{ emptyStateContent.title }}</h2>
            <p class="admin-muted">{{ emptyStateContent.description }}</p>
            <button
                v-if="emptyStateContent.canReset"
                type="button"
                class="admin-button"
                @click="resetFilters"
            >
                Reset filters
            </button>
        </section>

        <nav
            v-if="pagination.last_page > 1"
            class="notifications-pagination"
            aria-label="Notification pages"
        >
            <span class="admin-muted">{{ rangeSummary }} · Page {{ pagination.current_page }} of {{ pagination.last_page }}</span>
            <div class="notifications-pagination-buttons">
                <button
                    type="button"
                    class="admin-button"
                    :disabled="refreshing || pagination.current_page <= 1"
                    @click="changePage(pagination.current_page - 1)"
                >
                    Previous
                </button>
                <button
                    type="button"
                    class="admin-button"
                    :disabled="refreshing || pagination.current_page >= pagination.last_page"
                    @click="changePage(pagination.current_page + 1)"
                >
                    Next
                </button>
            </div>
        </nav>
    </section>
</template>

<style scoped>
.notifications-page {
    gap: 1rem;
}

.notifications-header-actions {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: .5rem;
}

.notifications-overview {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 1.25rem;
    border: 1px solid var(--admin-border);
    border-radius: 1rem;
    background: linear-gradient(112deg, color-mix(in srgb, var(--admin-primary) 7%, var(--admin-surface)), var(--admin-surface) 70%);
    padding: 1rem 1.2rem;
}

.notifications-overview-unread {
    background: linear-gradient(112deg, color-mix(in srgb, var(--admin-primary) 12%, var(--admin-surface)), var(--admin-surface) 72%);
}

.notifications-overview-copy {
    display: flex;
    min-width: 0;
    align-items: flex-start;
    gap: .85rem;
}

.notifications-overview-mark {
    display: grid;
    width: 2.75rem;
    height: 2.75rem;
    flex: 0 0 auto;
    place-items: center;
    border: 1px solid color-mix(in srgb, var(--admin-primary) 34%, var(--admin-border));
    border-radius: .85rem;
    background: color-mix(in srgb, var(--admin-primary) 10%, var(--admin-surface-raised));
    color: var(--admin-primary);
}

.notifications-overview-mark svg {
    width: 1.25rem;
    height: 1.25rem;
    fill: none;
    stroke: currentColor;
    stroke-linecap: round;
    stroke-linejoin: round;
    stroke-width: 1.85;
}

.notifications-overview-title-row {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: .55rem;
}

.notifications-overview-title-row strong {
    font-size: .95rem;
}

.notifications-overview-copy p {
    margin: .28rem 0 0;
    font-size: .77rem;
    line-height: 1.45;
}

.notifications-attention-pill {
    border: 1px solid color-mix(in srgb, var(--admin-warning) 42%, var(--admin-border));
    border-radius: 999px;
    background: color-mix(in srgb, var(--admin-warning) 12%, transparent);
    padding: .16rem .55rem;
    color: var(--admin-warning);
    font-size: .68rem;
    font-weight: 700;
}

.notifications-overview-stats {
    display: flex;
    flex: 0 0 auto;
    align-items: stretch;
    gap: .4rem;
}

.notifications-stat {
    display: grid;
    min-width: 5.5rem;
    gap: .15rem;
    align-content: center;
    border: 1px solid transparent;
    border-left-color: var(--admin-border);
    border-radius: .65rem;
    background: transparent;
    padding: .35rem .75rem;
    color: var(--admin-text);
    text-align: left;
    transition: background-color 140ms ease, border-color 140ms ease;
}

.notifications-stat:hover {
    background: var(--admin-surface-raised);
}

.notifications-stat-active {
    border-color: color-mix(in srgb, var(--admin-primary) 42%, var(--admin-border));
    background: color-mix(in srgb, var(--admin-primary) 10%, var(--admin-surface-raised));
}

.notifications-stat strong {
    font-size: 1.15rem;
    line-height: 1.1;
}

.notifications-stat span {
    color: var(--admin-muted);
    font-size: .66rem;
}

.notifications-stat-primary {
    color: var(--admin-primary);
}

.notifications-stat-warning {
    color: var(--admin-warning);
}

.notifications-toolbar {
    display: grid;
    gap: .75rem;
    padding: .9rem 1rem;
}

.notifications-toolbar-top {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: .75rem;
}

.notifications-state-tabs {
    display: flex;
    flex-wrap: wrap;
    gap: .35rem;
}

.notifications-tab,
.notifications-category-chip {
    display: inline-flex;
    align-items: center;
    gap: .4rem;
    border: 1px solid transparent;
    border-radius: .65rem;
    background: transparent;
    color: var(--admin-muted);
    padding: .38rem .7rem;
    font-size: .74rem;
    font-weight: 650;
    transition: background-color 140ms ease, border-color 140ms ease, color 140ms ease;
}

.notifications-tab:hover,
.notifications-category-chip:hover {
    background: var(--admin-surface-raised);
    color: var(--admin-text);
}

.notifications-tab-active,
.notifications-category-chip-active {
    border-color: color-mix(in srgb, var(--admin-primary) 34%, var(--admin-border));
    background: color-mix(in srgb, var(--admin-primary) 10%, var(--admin-surface-raised));
    color: var(--admin-text);
}

.notifications-tab span,
.notifications-category-chip span {
    display: inline-grid;
    min-width: 1.2rem;
    height: 1.2rem;
    place-items: center;
    border-radius: 999px;
    background: color-mix(in srgb, var(--admin-muted) 15%, transparent);
    padding: 0 .32rem;
    font-size: .64rem;
}

.notifications-search {
    position: relative;
    display: block;
    width: min(100%, 22rem);
}

.notifications-search .admin-input {
    min-height: 2.45rem;
    padding-right: 2.2rem;
    padding-left: 2.2rem;
    font-size: .78rem;
}

.notifications-search-icon {
    position: absolute;
    top: 50%;
    left: .75rem;
    width: 1rem;
    height: 1rem;
    color: var(--admin-muted);
    fill: none;
    stroke: currentColor;
    stroke-linecap: round;
    stroke-linejoin: round;
    stroke-width: 1.85;
    transform: translateY(-50%);
    pointer-events: none;
}

.notifications-search-clear {
    position: absolute;
    top: 50%;
    right: .45rem;
    display: grid;
    width: 1.65rem;
    height: 1.65rem;
    place-items: center;
    border: 0;
    border-radius: .45rem;
    background: transparent;
    color: var(--admin-muted);
    font-size: 1.05rem;
    line-height: 1;
    transform: translateY(-50%);
}

.notifications-search-clear:hover {
    background: color-mix(in srgb, var(--admin-muted) 14%, transparent);
    color: var(--admin-text);
}

.notifications-category-row {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: .35rem;
    border-top: 1px solid var(--admin-border);
    padding-top: .7rem;
}

.notifications-reset-link {
    margin-left: auto;
    border: 0;
    background: transparent;
    color: var(--admin-primary);
    font-size: .74rem;
    font-weight: 650;
}

.notifications-groups {
    display: grid;
    gap: 1.25rem;
}

.notifications-group {
    display: grid;
    gap: .6rem;
}

.notifications-group-heading {
    display: flex;
    align-items: center;
    gap: .5rem;
}

.notifications-group-heading h2 {
    margin: 0;
    color: var(--admin-muted);
    font-size: .74rem;
    font-weight: 750;
    letter-spacing: .05em;
    text-transform: uppercase;
}

.notifications-group-heading span {
    border-radius: 999px;
    background: var(--admin-surface-raised);
    border: 1px solid var(--admin-border);
    padding: .05rem .45rem;
    color: var(--admin-muted);
    font-size: .66rem;
    font-weight: 700;
}

.notifications-feed {
    display: grid;
    gap: .6rem;
}

.notification-card {
    position: relative;
    display: grid;
    grid-template-columns: auto minmax(0, 1fr);
    gap: .85rem;
    border: 1px solid var(--admin-border);
    border-radius: .95rem;
    background: var(--admin-surface);
    padding: .95rem 1.05rem;
    transition: border-color 140ms ease, background-color 140ms ease;
}

.notification-card-unread {
    border-color: color-mix(in srgb, var(--admin-primary) 34%, var(--admin-border));
    background: linear-gradient(95deg, color-mix(in srgb, var(--admin-primary) 6%, var(--admin-surface)), var(--admin-surface) 38%);
}

.notification-card-unread::before {
    position: absolute;
    top: .75rem;
    bottom: .75rem;
    left: 0;
    width: 3px;
    border-radius: 0 999px 999px 0;
    background: var(--admin-primary);
    content: '';
}

.notification-card-unread.notification-severity-critical::before {
    background: var(--admin-danger);
}

.notification-card-unread.notification-severity-warning::before {
    background: var(--admin-warning);
}

.notification-card-read {
    opacity: .9;
}

.notification-card:hover {
    border-color: color-mix(in srgb, var(--admin-primary) 42%, var(--admin-border));
}

.notification-icon-badge {
    display: grid;
    width: 2.3rem;
    height: 2.3rem;
    place-items: center;
    border: 1px solid var(--admin-border);
    border-radius: .7rem;
    background: var(--admin-surface-raised);
    color: var(--admin-muted);
}

.notification-icon-badge svg {
    width: 1.05rem;
    height: 1.05rem;
    fill: none;
    stroke: currentColor;
    stroke-linecap: round;
    stroke-linejoin: round;
    stroke-width: 1.8;
}

.notification-icon-critical {
    border-color: color-mix(in srgb, var(--admin-danger) 36%, var(--admin-border));
    background: color-mix(in srgb, var(--admin-danger) 10%, var(--admin-surface-raised));
    color: var(--admin-danger);
}

.notification-icon-warning {
    border-color: color-mix(in srgb, var(--admin-warning) 36%, var(--admin-border));
    background: color-mix(in srgb, var(--admin-warning) 10%, var(--admin-surface-raised));
    color: var(--admin-warning);
}

.notification-icon-success {
    border-color: color-mix(in srgb, var(--admin-primary) 36%, var(--admin-border));
    background: color-mix(in srgb, var(--admin-primary) 10%, var(--admin-surface-raised));
    color: var(--admin-primary);
}

.notification-main {
    display: grid;
    gap: .5rem;
    min-width: 0;
}

.notification-header {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: .75rem;
}

.notification-title-group {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: .45rem;
    min-width: 0;
}

.notification-unread-dot {
    width: .5rem;
    height: .5rem;
    flex: 0 0 auto;
    border-radius: 50%;
    background: var(--admin-primary);
}

.notification-title-group h3 {
    margin: 0;
    font-size: .88rem;
    font-weight: 700;
    line-height: 1.3;
}

.notification-severity-pill {
    border: 1px solid var(--admin-border);
    border-radius: 999px;
    padding: .1rem .48rem;
    font-size: .64rem;
    font-weight: 700;
}

.notification-pill-critical {
    border-color: color-mix(in srgb, var(--admin-danger) 36%, transparent);
    background: color-mix(in srgb, var(--admin-danger) 12%, transparent);
    color: var(--admin-danger);
}

.notification-pill-warning {
    border-color: color-mix(in srgb, var(--admin-warning) 36%, transparent);
    background: color-mix(in srgb, var(--admin-warning) 12%, transparent);
    color: var(--admin-warning);
}

.notification-pill-success {
    border-color: color-mix(in srgb, var(--admin-primary) 36%, transparent);
    background: color-mix(in srgb, var(--admin-primary) 12%, transparent);
    color: var(--admin-primary);
}

.notification-pill-info {
    background: var(--admin-surface-raised);
    color: var(--admin-muted);
}

.notification-ref-chip {
    border: 1px solid color-mix(in srgb, var(--admin-primary) 34%, var(--admin-border));
    border-radius: .45rem;
    background: color-mix(in srgb, var(--admin-primary) 8%, var(--admin-surface-raised));
    padding: .12rem .45rem;
    color: var(--admin-primary);
    font-family: ui-monospace, SFMono-Regular, Consolas, monospace;
    font-size: .68rem;
    font-weight: 700;
}

.notification-ref-chip:hover {
    border-color: var(--admin-primary);
}

.notification-time {
    flex: 0 0 auto;
    color: var(--admin-muted);
    font-size: .71rem;
    white-space: nowrap;
}

.notification-body {
    margin: 0;
    color: var(--admin-text);
    font-size: .8rem;
    line-height: 1.5;
}

.notification-reason {
    display: flex;
    flex-wrap: wrap;
    gap: .35rem;
    border: 1px solid var(--admin-border);
    border-radius: .6rem;
    background: var(--admin-surface-raised);
    padding: .45rem .65rem;
    font-size: .74rem;
    line-height: 1.45;
}

.notification-reason strong {
    color: var(--admin-muted);
}

.notification-footer {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: .65rem;
    margin-top: .1rem;
}

.notification-meta {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: .45rem;
    font-size: .71rem;
    color: var(--admin-muted);
}

.notification-meta-chip,
.notification-transition-chip {
    border: 1px solid var(--admin-border);
    border-radius: 999px;
    background: var(--admin-surface-raised);
    padding: .1rem .48rem;
    color: var(--admin-muted);
    font-size: .66rem;
    font-weight: 650;
    text-transform: capitalize;
}

.notification-meta-text strong {
    color: var(--admin-text);
    font-weight: 600;
}

.notification-actions {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: .35rem;
}

.notifications-empty {
    display: grid;
    justify-items: center;
    gap: .5rem;
    padding: 2.5rem 1.25rem;
    text-align: center;
}

.notifications-empty-mark {
    display: grid;
    width: 3rem;
    height: 3rem;
    place-items: center;
    border: 1px solid var(--admin-border);
    border-radius: .9rem;
    background: var(--admin-surface-raised);
    color: var(--admin-primary);
}

.notifications-empty-mark svg {
    width: 1.35rem;
    height: 1.35rem;
    fill: none;
    stroke: currentColor;
    stroke-linecap: round;
    stroke-linejoin: round;
    stroke-width: 1.75;
}

.notifications-empty h2 {
    margin: .2rem 0 0;
    font-size: 1rem;
}

.notifications-empty p {
    max-width: 28rem;
    margin: 0 0 .35rem;
    font-size: .8rem;
    line-height: 1.45;
}

.notifications-pagination {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: .75rem;
    border-top: 1px solid var(--admin-border);
    padding-top: .85rem;
    font-size: .78rem;
}

.notifications-pagination-buttons {
    display: flex;
    gap: .5rem;
}

@media (max-width: 860px) {
    .notifications-overview {
        flex-direction: column;
        align-items: flex-start;
    }

    .notifications-overview-stats {
        width: 100%;
        flex-wrap: wrap;
    }

    .notifications-stat:first-child {
        border-left-color: transparent;
        padding-left: .4rem;
    }

    .notifications-search {
        width: 100%;
    }
}

@media (max-width: 600px) {
    .notification-card {
        grid-template-columns: 1fr;
    }

    .notification-icon-col {
        display: none;
    }

    .notification-header {
        flex-direction: column;
        gap: .25rem;
    }
}
</style>
