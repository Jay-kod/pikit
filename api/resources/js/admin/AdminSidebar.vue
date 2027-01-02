<script setup>
import { computed, nextTick, onMounted, ref, watch } from 'vue';
import { requestAdminConfirm } from './useAdminConfirm.js';

const COLLAPSED_STORAGE_KEY = 'pikit-admin-sidebar-collapsed';

const props = defineProps({
    navigation: {
        type: Array,
        required: true,
    },
    currentSection: {
        type: String,
        required: true,
    },
    sidebarOpen: {
        type: Boolean,
        default: false,
    },
    projectIconUrl: {
        type: String,
        default: '/admin/branding-assets/icon',
    },
    user: {
        type: Object,
        default: null,
    },
    csrfToken: {
        type: String,
        default: '',
    },
    unreadNotificationCount: {
        type: Number,
        default: null,
    },
    unassignedJobsCount: {
        type: [Number, String],
        default: null,
    },
    openIncidentsCount: {
        type: [Number, String],
        default: null,
    },
});

const emit = defineEmits(['navigate', 'close']);

const sidebarNav = ref(null);
const logoutForm = ref(null);
const filterQuery = ref('');
const collapsedGroups = ref(loadCollapsedGroups());

function loadCollapsedGroups() {
    try {
        const parsed = JSON.parse(localStorage.getItem(COLLAPSED_STORAGE_KEY) || '{}');
        return parsed && typeof parsed === 'object' ? parsed : {};
    } catch {
        return {};
    }
}

function saveCollapsedGroups(value) {
    try {
        localStorage.setItem(COLLAPSED_STORAGE_KEY, JSON.stringify(value));
    } catch {
        // Ignore storage errors
    }
}

function isItemActive(itemId) {
    return props.currentSection === itemId
        || (props.currentSection === 'rider-create' && itemId === 'riders');
}

const activeGroupName = computed(() => {
    for (const group of props.navigation) {
        if (group.items.some(item => isItemActive(item.id))) {
            return group.group;
        }
    }
    return '';
});

const normalizedQuery = computed(() => filterQuery.value.trim().toLowerCase());

const filteredNavigation = computed(() => {
    const query = normalizedQuery.value;
    if (!query) return props.navigation;

    return props.navigation
        .map(group => {
            const groupMatches = group.group.toLowerCase().includes(query);
            const items = groupMatches
                ? group.items
                : group.items.filter((item) => {
                    const haystack = [item.label, item.id, item.hint || '', item.keywords || ''].join(' ').toLowerCase();
                    return haystack.includes(query);
                });

            return items.length > 0 ? { ...group, items } : null;
        })
        .filter(Boolean);
});

const totalVisibleItems = computed(() =>
    filteredNavigation.value.reduce((count, group) => count + group.items.length, 0)
);

function isGroupExpanded(groupName) {
    if (normalizedQuery.value) return true;
    if (activeGroupName.value === groupName) return true;
    return !collapsedGroups.value[groupName];
}

function toggleGroup(groupName) {
    if (normalizedQuery.value) return;
    const next = {
        ...collapsedGroups.value,
        [groupName]: isGroupExpanded(groupName),
    };
    collapsedGroups.value = next;
    saveCollapsedGroups(next);
}

function selectSection(sectionId) {
    emit('navigate', sectionId);
}

async function confirmSignOut() {
    const confirmed = await requestAdminConfirm({
        tone: 'danger',
        badge: 'Session Control',
        title: 'Sign out of Pikit Admin?',
        description: 'Your current admin session on this browser will end and you will need to sign back in.',
        details: props.user?.email
            ? [{ label: 'Signed in as', value: props.user.email }]
            : [],
        confirmLabel: 'Sign out',
        cancelLabel: 'Stay signed in',
    });
    if (!confirmed) return;
    logoutForm.value?.submit();
}

function badgeForItem(itemId) {
    if (itemId === 'notifications') {
        const count = Number(props.unreadNotificationCount);
        if (Number.isFinite(count) && count > 0) {
            return {
                text: count > 99 ? '99+' : String(count),
                tone: 'primary',
            };
        }
    }

    if (itemId === 'assign-queue') {
        const count = Number(props.unassignedJobsCount);
        if (Number.isFinite(count) && count > 0) {
            return {
                text: count > 99 ? '99+' : String(count),
                tone: 'warning',
            };
        }
    }

    if (itemId === 'system-health') {
        const count = Number(props.openIncidentsCount);
        if (Number.isFinite(count) && count > 0) {
            return {
                text: count > 99 ? '99+' : String(count),
                tone: 'danger',
            };
        }
    }

    return null;
}

function revealActiveSidebarLink() {
    const nav = sidebarNav.value;
    const activeLink = nav?.querySelector('.psb-link--active');
    if (!nav || !activeLink) return;

    const navRect = nav.getBoundingClientRect();
    const linkRect = activeLink.getBoundingClientRect();
    const topOffset = linkRect.top - navRect.top;
    const bottomOffset = linkRect.bottom - navRect.bottom;
    if (topOffset < 0 || bottomOffset > 0) {
        nav.scrollTo({
            top: Math.max(0, nav.scrollTop + topOffset - (nav.clientHeight - activeLink.offsetHeight) / 2),
            behavior: 'smooth',
        });
    }
}

watch([() => props.currentSection, () => props.sidebarOpen], async () => {
    await nextTick();
    requestAnimationFrame(revealActiveSidebarLink);
}, { flush: 'post' });

onMounted(() => {
    requestAnimationFrame(revealActiveSidebarLink);
});
</script>

<template>
    <div v-if="sidebarOpen" class="psb-scrim" aria-hidden="true" @click="emit('close')"></div>

    <aside class="psb-sidebar" :class="{ 'psb-sidebar--open': sidebarOpen }" aria-label="Admin navigation">
        <div class="psb-top-glow" aria-hidden="true"></div>

        <!-- Brand & mobile close -->
        <div class="psb-header">
            <button type="button" class="psb-brand" @click="selectSection('dashboard')">
                <span class="psb-brand-icon-wrap">
                    <img :src="projectIconUrl" class="psb-brand-icon" alt="">
                </span>
                <span class="psb-brand-text">
                    <span class="psb-brand-title">
                        <strong>Pikit</strong>
                        <span class="psb-role-pill">ADMIN</span>
                    </span>
                    <small class="psb-brand-sub">
                        <span class="psb-live-dot" aria-hidden="true"></span>
                        Operations Console
                    </small>
                </span>
            </button>

            <button
                type="button"
                class="psb-close"
                aria-label="Close navigation"
                @click="emit('close')"
            >
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M18 6 6 18M6 6l12 12" />
                </svg>
            </button>
        </div>

        <!-- Quick filter -->
        <div class="psb-search-wrap">
            <svg class="psb-search-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <circle cx="11" cy="11" r="7" />
                <path d="m20 20-3.5-3.5" />
            </svg>
            <input
                v-model="filterQuery"
                type="search"
                class="psb-search-input"
                placeholder="Jump to page..."
                aria-label="Filter admin menu"
                @keydown.esc.stop="filterQuery = ''"
            >
            <button
                v-if="filterQuery"
                type="button"
                class="psb-search-clear"
                aria-label="Clear menu filter"
                @click="filterQuery = ''"
            >
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M18 6 6 18M6 6l12 12" />
                </svg>
            </button>
        </div>

        <!-- Grouped navigation -->
        <nav ref="sidebarNav" class="psb-nav admin-scrollbar">
            <section
                v-for="group in filteredNavigation"
                :key="group.group"
                class="psb-group"
            >
                <button
                    type="button"
                    class="psb-group-header"
                    :aria-expanded="isGroupExpanded(group.group)"
                    @click="toggleGroup(group.group)"
                >
                    <span class="psb-group-label">{{ group.group }}</span>
                    <span v-if="!isGroupExpanded(group.group)" class="psb-group-count">{{ group.items.length }}</span>
                    <svg
                        class="psb-group-chevron"
                        :class="{ 'psb-group-chevron--open': isGroupExpanded(group.group) }"
                        viewBox="0 0 24 24"
                        fill="none"
                        stroke="currentColor"
                        stroke-width="2"
                        stroke-linecap="round"
                        stroke-linejoin="round"
                        aria-hidden="true"
                    >
                        <path d="m9 6 6 6-6 6" />
                    </svg>
                </button>

                <div v-show="isGroupExpanded(group.group)" class="psb-group-items">
                    <button
                        v-for="item in group.items"
                        :key="item.id"
                        type="button"
                        class="psb-link"
                        :class="{ 'psb-link--active': isItemActive(item.id) }"
                        :aria-current="isItemActive(item.id) ? 'page' : undefined"
                        :title="item.hint || item.label"
                        @click="selectSection(item.id)"
                    >
                        <span class="psb-link-icon" aria-hidden="true">
                            <!-- Dashboard -->
                            <svg v-if="item.id === 'dashboard'" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round">
                                <rect x="3" y="3" width="7.5" height="8.5" rx="2" />
                                <rect x="13.5" y="3" width="7.5" height="5.5" rx="2" />
                                <rect x="13.5" y="11.5" width="7.5" height="9.5" rx="2" />
                                <rect x="3" y="14.5" width="7.5" height="6.5" rx="2" />
                            </svg>
                            <!-- Notifications -->
                            <svg v-else-if="item.id === 'notifications'" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9" />
                                <path d="M10.3 21a1.94 1.94 0 0 0 3.4 0" />
                            </svg>
                            <!-- Broadcasts -->
                            <svg v-else-if="item.id === 'broadcasts'" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round">
                                <path d="m3 11 14-5v12L3 13v-2Z" />
                                <path d="M17 9.5a3.5 3.5 0 0 1 0 5" />
                                <path d="M6.5 14.5 8 20h2.5l-1-5" />
                            </svg>
                            <!-- Unassigned jobs -->
                            <svg v-else-if="item.id === 'assign-queue'" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round">
                                <circle cx="12" cy="12" r="9" />
                                <path d="M12 7v5l3 2" />
                            </svg>
                            <!-- Jobs -->
                            <svg v-else-if="item.id === 'jobs'" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M12 3 4 7.2v9.6L12 21l8-4.2V7.2L12 3Z" />
                                <path d="M4 7.2 12 11.5l8-4.3" />
                                <path d="M12 11.5V21" />
                            </svg>
                            <!-- Riders -->
                            <svg v-else-if="item.id === 'riders'" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round">
                                <circle cx="6.5" cy="17.5" r="2.5" />
                                <circle cx="17.5" cy="17.5" r="2.5" />
                                <path d="M9 17.5h6M14.5 17.5l-2-6.5h-4l-1.5 4" />
                                <circle cx="13" cy="6.5" r="1.5" />
                                <path d="M14.5 11H18l1.5 4" />
                            </svg>
                            <!-- Disputes -->
                            <svg v-else-if="item.id === 'disputes'" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M10.3 3.9 2.3 18a1.8 1.8 0 0 0 1.6 2.7h16.2a1.8 1.8 0 0 0 1.6-2.7L13.7 3.9a1.9 1.9 0 0 0-3.4 0Z" />
                                <path d="M12 9.5v4.5" />
                                <circle cx="12" cy="17" r=".7" fill="currentColor" />
                            </svg>
                            <!-- Payouts -->
                            <svg v-else-if="item.id === 'payouts'" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round">
                                <rect x="3" y="6" width="18" height="12" rx="2.5" />
                                <path d="M16 12h5" />
                                <circle cx="16.5" cy="12" r=".6" fill="currentColor" />
                                <path d="M7 10h4" />
                            </svg>
                            <!-- Payments -->
                            <svg v-else-if="item.id === 'payments'" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round">
                                <rect x="3" y="5" width="18" height="14" rx="2.5" />
                                <path d="M3 10h18" />
                                <path d="M7 15h4" />
                            </svg>
                            <!-- Refunds -->
                            <svg v-else-if="item.id === 'refunds'" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M3 10h11a5 5 0 1 1 0 10H9" />
                                <path d="m7 6-4 4 4 4" />
                            </svg>
                            <!-- Customers -->
                            <svg v-else-if="item.id === 'customers'" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round">
                                <circle cx="9.5" cy="8.5" r="3" />
                                <path d="M3.5 19a6 6 0 0 1 12 0" />
                                <path d="M16.5 6.5a2.5 2.5 0 0 1 0 4.5" />
                                <path d="M20.5 19a4.8 4.8 0 0 0-3-4.3" />
                            </svg>
                            <!-- ID checks -->
                            <svg v-else-if="item.id === 'kyc'" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round">
                                <rect x="3" y="5" width="18" height="14" rx="2.5" />
                                <circle cx="8.5" cy="11" r="1.8" />
                                <path d="M6 15.5a2.8 2.8 0 0 1 5 0" />
                                <path d="M14 10h4M14 14h3" />
                            </svg>
                            <!-- Webhook activity -->
                            <svg v-else-if="item.id === 'webhooks'" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M3 12h4l2.5-6 4 12 2.5-6H21" />
                            </svg>
                            <!-- Depots -->
                            <svg v-else-if="item.id === 'depots'" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M3 10.5 12 4l9 6.5" />
                                <path d="M5 9.5V20h14V9.5" />
                                <path d="M9.5 20v-6h5v6" />
                            </svg>
                            <!-- Service areas -->
                            <svg v-else-if="item.id === 'service-areas'" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M19 10c0 5-7 11-7 11S5 15 5 10a7 7 0 1 1 14 0Z" />
                                <circle cx="12" cy="10" r="2.3" />
                            </svg>
                            <!-- Integrations -->
                            <svg v-else-if="item.id === 'integrations'" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M10 13a5 5 0 0 0 7.1 0l2-2a5 5 0 0 0-7.1-7.1l-1.2 1.2" />
                                <path d="M14 11a5 5 0 0 0-7.1 0l-2 2a5 5 0 0 0 7.1 7.1l1.2-1.2" />
                            </svg>
                            <!-- Email API -->
                            <svg v-else-if="item.id === 'email-api'" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round">
                                <rect x="3" y="5" width="18" height="14" rx="2.5" />
                                <path d="m4 7 8 6 8-6" />
                            </svg>
                            <!-- Pricing -->
                            <svg v-else-if="item.id === 'pricing'" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M4 7h10M18 7h2" />
                                <circle cx="16" cy="7" r="2" />
                                <path d="M4 17h4M12 17h8" />
                                <circle cx="10" cy="17" r="2" />
                                <path d="M4 12h16" />
                            </svg>
                            <!-- Branding -->
                            <svg v-else-if="item.id === 'branding'" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round">
                                <path d="m12 3 2.2 5.2L19.5 10l-5.3 1.8L12 17l-2.2-5.2L4.5 10l5.3-1.8L12 3Z" />
                                <path d="M19 16v4M17 18h4" />
                            </svg>
                            <!-- App content -->
                            <svg v-else-if="item.id === 'app-content'" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round">
                                <rect x="4" y="4" width="16" height="16" rx="2.5" />
                                <path d="M4 9.5h16" />
                                <path d="M9.5 9.5V20" />
                            </svg>
                            <!-- Team access -->
                            <svg v-else-if="item.id === 'admins'" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M12 3l7.5 3v5c0 4.8-3.1 8.6-7.5 10-4.4-1.4-7.5-5.2-7.5-10V6L12 3Z" />
                                <circle cx="12" cy="10" r="2" />
                                <path d="M8.8 15.2a3.5 3.5 0 0 1 6.4 0" />
                            </svg>
                            <!-- Security -->
                            <svg v-else-if="item.id === 'admin-security'" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round">
                                <rect x="5" y="11" width="14" height="9.5" rx="2.2" />
                                <path d="M8 11V7.8a4 4 0 1 1 8 0V11" />
                                <circle cx="12" cy="15.5" r="1.2" fill="currentColor" />
                            </svg>
                            <!-- System health -->
                            <svg v-else-if="item.id === 'system-health'" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M12 20.5s-7.5-4.7-7.5-10.3A4.3 4.3 0 0 1 12 7.2a4.3 4.3 0 0 1 7.5 3c0 5.6-7.5 10.3-7.5 10.3Z" />
                                <path d="M7.5 12h2.2l1.4-2.8 1.9 5.3 1.4-2.5h2.1" />
                            </svg>
                            <!-- System monitor -->
                            <svg v-else-if="item.id === 'system-monitor'" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round">
                                <rect x="3" y="4" width="18" height="12" rx="2.2" />
                                <path d="M7 10h2.5l1.5-3 2 6 1.5-3H17" />
                                <path d="M8 20h8M12 16v4" />
                            </svg>
                            <!-- Audit log / fallback -->
                            <svg v-else viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M7 4h7l5 5v11a1.8 1.8 0 0 1-1.8 1.8H7A1.8 1.8 0 0 1 5.2 20V5.8A1.8 1.8 0 0 1 7 4Z" />
                                <path d="M14 4v5h5" />
                                <path d="M8.5 13h7M8.5 16.5h5" />
                            </svg>
                        </span>

                        <span class="psb-link-label">{{ item.label }}</span>

                        <span
                            v-if="badgeForItem(item.id)"
                            class="psb-badge"
                            :class="`psb-badge--${badgeForItem(item.id).tone}`"
                        >
                            {{ badgeForItem(item.id).text }}
                        </span>
                    </button>
                </div>
            </section>

            <div v-if="totalVisibleItems === 0" class="psb-empty">
                <p>No pages match "{{ filterQuery }}"</p>
                <button type="button" class="psb-empty-reset" @click="filterQuery = ''">
                    Clear filter
                </button>
            </div>
        </nav>

        <!-- Bottom profile + sign out -->
        <div class="psb-footer">
            <div class="psb-account-card">
                <div class="psb-account-main">
                    <span class="psb-avatar">
                        {{ (user?.name || 'A').slice(0, 1).toUpperCase() }}
                        <span class="psb-avatar-dot" aria-hidden="true"></span>
                    </span>
                    <div class="psb-user-meta">
                        <div class="psb-user-row">
                            <strong>{{ user?.name || 'Administrator' }}</strong>
                        </div>
                        <small>{{ user?.email || 'admin@pikit' }}</small>
                    </div>
                </div>

                <form ref="logoutForm" method="post" action="/admin/logout" class="psb-logout-form" @submit.prevent="confirmSignOut">
                    <input type="hidden" name="_token" :value="csrfToken">
                    <button type="submit" class="psb-logout-btn" title="Sign out of admin console">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M15 3h3a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-3" />
                            <path d="m10 17 5-5-5-5" />
                            <path d="M15 12H3" />
                        </svg>
                        <span>Sign out</span>
                    </button>
                </form>
            </div>
        </div>
    </aside>
</template>

<style scoped>
.psb-scrim {
    display: none;
}

.psb-sidebar {
    position: fixed;
    inset: 0 auto 0 0;
    z-index: 30;
    display: flex;
    width: 17.25rem;
    flex-direction: column;
    overflow: hidden;
    border-right: 1px solid var(--admin-border);
    background: color-mix(in srgb, var(--admin-surface) 97%, var(--admin-bg));
    padding: 0.95rem 0.75rem 0.85rem;
}

.psb-top-glow {
    position: absolute;
    top: -4rem;
    left: -3rem;
    width: 14rem;
    height: 11rem;
    border-radius: 999px;
    background: color-mix(in srgb, var(--admin-primary) 16%, transparent);
    filter: blur(44px);
    pointer-events: none;
}

.psb-header {
    position: relative;
    display: flex;
    align-items: center;
    gap: 0.5rem;
    padding: 0.15rem 0.2rem 0.75rem;
}

.psb-brand {
    display: flex;
    min-width: 0;
    flex: 1;
    align-items: center;
    gap: 0.7rem;
    border: 0;
    background: transparent;
    padding: 0.25rem;
    border-radius: 0.8rem;
    color: var(--admin-text);
    text-align: left;
    transition: background-color 140ms ease;
}

.psb-brand:hover {
    background: color-mix(in srgb, var(--admin-primary) 7%, transparent);
}

.psb-brand-icon-wrap {
    display: grid;
    width: 2.35rem;
    height: 2.35rem;
    flex: 0 0 auto;
    place-items: center;
    border-radius: 0.75rem;
    border: 1px solid color-mix(in srgb, var(--admin-primary) 28%, var(--admin-border));
    background: color-mix(in srgb, var(--admin-primary) 14%, var(--admin-surface-raised));
    box-shadow: 0 6px 18px color-mix(in srgb, var(--admin-primary) 18%, transparent);
    overflow: hidden;
}

.psb-brand-icon {
    width: 100%;
    height: 100%;
    object-fit: cover;
}

.psb-brand-text {
    min-width: 0;
    flex: 1;
}

.psb-brand-title {
    display: flex;
    align-items: center;
    gap: 0.45rem;
}

.psb-brand-title strong {
    font-size: 1.02rem;
    font-weight: 800;
    letter-spacing: -0.03em;
    line-height: 1.1;
}

.psb-role-pill {
    border: 1px solid color-mix(in srgb, var(--admin-primary) 30%, transparent);
    border-radius: 999px;
    background: color-mix(in srgb, var(--admin-primary) 12%, transparent);
    color: var(--admin-primary);
    padding: 0.08rem 0.42rem;
    font-size: 0.56rem;
    font-weight: 800;
    letter-spacing: 0.12em;
}

.psb-brand-sub {
    display: flex;
    align-items: center;
    gap: 0.4rem;
    margin-top: 0.22rem;
    color: var(--admin-muted);
    font-size: 0.68rem;
    font-weight: 550;
}

.psb-live-dot {
    width: 0.42rem;
    height: 0.42rem;
    border-radius: 50%;
    background: var(--admin-primary);
    box-shadow: 0 0 0 3px color-mix(in srgb, var(--admin-primary) 18%, transparent);
}

.psb-close {
    display: none;
    width: 2.15rem;
    height: 2.15rem;
    place-items: center;
    border: 1px solid var(--admin-border);
    border-radius: 0.65rem;
    background: var(--admin-surface-raised);
    color: var(--admin-muted);
}

.psb-close svg {
    width: 1rem;
    height: 1rem;
}

.psb-search-wrap {
    position: relative;
    margin: 0.05rem 0 0.7rem;
}

.psb-search-icon {
    position: absolute;
    top: 50%;
    left: 0.72rem;
    width: 0.9rem;
    height: 0.9rem;
    color: var(--admin-muted);
    transform: translateY(-50%);
    pointer-events: none;
}

.psb-search-input {
    width: 100%;
    height: 2.25rem;
    border: 1px solid var(--admin-border);
    border-radius: 0.72rem;
    background: var(--admin-surface-raised);
    color: var(--admin-text);
    padding: 0 2rem 0 2.15rem;
    font-size: 0.78rem;
    outline: none;
    transition: border-color 140ms ease, box-shadow 140ms ease, background-color 140ms ease;
}

.psb-search-input::placeholder {
    color: var(--admin-muted);
}

.psb-search-input:focus {
    border-color: color-mix(in srgb, var(--admin-primary) 55%, var(--admin-border));
    background: var(--admin-bg);
    box-shadow: 0 0 0 3px color-mix(in srgb, var(--admin-primary) 14%, transparent);
}

.psb-search-clear {
    position: absolute;
    top: 50%;
    right: 0.45rem;
    display: grid;
    width: 1.45rem;
    height: 1.45rem;
    place-items: center;
    border: 0;
    border-radius: 999px;
    background: transparent;
    color: var(--admin-muted);
    transform: translateY(-50%);
}

.psb-search-clear:hover {
    background: color-mix(in srgb, var(--admin-text) 8%, transparent);
    color: var(--admin-text);
}

.psb-search-clear svg {
    width: 0.8rem;
    height: 0.8rem;
}

.psb-nav {
    flex: 1;
    overflow-y: auto;
    padding: 0.1rem 0.15rem 0.85rem 0;
}

.psb-group + .psb-group {
    margin-top: 0.55rem;
    border-top: 1px solid color-mix(in srgb, var(--admin-border) 55%, transparent);
    padding-top: 0.45rem;
}

.psb-group-header {
    display: flex;
    width: 100%;
    align-items: center;
    gap: 0.4rem;
    border: 0;
    border-radius: 0.55rem;
    background: transparent;
    padding: 0.36rem 0.5rem;
    color: var(--admin-muted);
    text-align: left;
    transition: color 140ms ease, background-color 140ms ease;
}

.psb-group-header:hover {
    background: color-mix(in srgb, var(--admin-text) 4%, transparent);
    color: var(--admin-text);
}

.psb-group-label {
    flex: 1;
    font-size: 0.65rem;
    font-weight: 800;
    letter-spacing: 0.1em;
    text-transform: uppercase;
}

.psb-group-count {
    border-radius: 999px;
    background: var(--admin-surface-raised);
    border: 1px solid var(--admin-border);
    padding: 0.04rem 0.38rem;
    font-size: 0.62rem;
    font-weight: 700;
    color: var(--admin-muted);
}

.psb-group-chevron {
    width: 0.82rem;
    height: 0.82rem;
    opacity: 0.65;
    transition: transform 150ms ease;
}

.psb-group-chevron--open {
    transform: rotate(90deg);
}

.psb-group-items {
    display: flex;
    flex-direction: column;
    gap: 0.14rem;
    margin-top: 0.18rem;
}

.psb-link {
    position: relative;
    display: flex;
    width: 100%;
    align-items: center;
    gap: 0.62rem;
    min-height: 2.35rem;
    border: 1px solid transparent;
    border-radius: 0.72rem;
    background: transparent;
    padding: 0.38rem 0.55rem;
    color: var(--admin-muted);
    font-size: 0.82rem;
    font-weight: 560;
    text-align: left;
    transition: background-color 140ms ease, border-color 140ms ease, color 140ms ease, transform 140ms ease;
}

.psb-link::before {
    position: absolute;
    top: 50%;
    left: -1px;
    width: 3px;
    height: 1.15rem;
    border-radius: 0 999px 999px 0;
    background: transparent;
    content: "";
    transform: translateY(-50%);
    transition: background-color 140ms ease;
}

.psb-link:hover {
    background: color-mix(in srgb, var(--admin-primary) 7%, var(--admin-surface-raised));
    color: var(--admin-text);
}

.psb-link--active {
    border-color: color-mix(in srgb, var(--admin-primary) 26%, var(--admin-border));
    background: linear-gradient(
        90deg,
        color-mix(in srgb, var(--admin-primary) 15%, var(--admin-surface)) 0%,
        color-mix(in srgb, var(--admin-primary) 6%, var(--admin-surface)) 100%
    );
    color: var(--admin-text);
    font-weight: 700;
}

.psb-link--active::before {
    background: var(--admin-primary);
}

.psb-link:focus-visible {
    outline: 2px solid var(--admin-primary);
    outline-offset: 1px;
}

.psb-link-icon {
    display: grid;
    width: 1.72rem;
    height: 1.72rem;
    flex: 0 0 auto;
    place-items: center;
    border: 1px solid color-mix(in srgb, var(--admin-border) 85%, transparent);
    border-radius: 0.52rem;
    background: var(--admin-surface-raised);
    color: var(--admin-muted);
    transition: border-color 140ms ease, background-color 140ms ease, color 140ms ease;
}

.psb-link-icon svg {
    width: 0.96rem;
    height: 0.96rem;
}

.psb-link:hover .psb-link-icon {
    color: var(--admin-text);
}

.psb-link--active .psb-link-icon {
    border-color: color-mix(in srgb, var(--admin-primary) 35%, var(--admin-border));
    background: color-mix(in srgb, var(--admin-primary) 16%, var(--admin-surface));
    color: var(--admin-primary);
}

.psb-link-label {
    min-width: 0;
    flex: 1;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.psb-badge {
    display: inline-grid;
    min-width: 1.35rem;
    height: 1.25rem;
    place-items: center;
    border-radius: 999px;
    padding: 0 0.4rem;
    font-size: 0.66rem;
    font-weight: 800;
    line-height: 1;
}

.psb-badge--primary {
    background: color-mix(in srgb, var(--admin-primary) 18%, transparent);
    color: var(--admin-primary);
}

.psb-badge--warning {
    background: color-mix(in srgb, var(--admin-warning) 18%, transparent);
    color: var(--admin-warning);
}

.psb-badge--danger {
    background: color-mix(in srgb, var(--admin-danger) 18%, transparent);
    color: var(--admin-danger);
}

.psb-empty {
    margin: 0.75rem 0.2rem;
    border: 1px dashed var(--admin-border);
    border-radius: 0.85rem;
    padding: 1rem 0.85rem;
    text-align: center;
}

.psb-empty p {
    margin: 0;
    color: var(--admin-muted);
    font-size: 0.76rem;
}

.psb-empty-reset {
    margin-top: 0.55rem;
    border: 1px solid var(--admin-border);
    border-radius: 0.55rem;
    background: var(--admin-surface-raised);
    color: var(--admin-primary);
    padding: 0.3rem 0.65rem;
    font-size: 0.72rem;
    font-weight: 700;
}

.psb-footer {
    margin-top: auto;
    border-top: 1px solid var(--admin-border);
    padding-top: 0.7rem;
}

.psb-account-card {
    display: flex;
    flex-direction: column;
    gap: 0.6rem;
    border: 1px solid var(--admin-border);
    border-radius: 0.9rem;
    background: var(--admin-surface-raised);
    padding: 0.65rem;
}

.psb-account-main {
    display: flex;
    min-width: 0;
    align-items: center;
    gap: 0.6rem;
}

.psb-avatar {
    position: relative;
    display: grid;
    width: 2.15rem;
    height: 2.15rem;
    flex: 0 0 auto;
    place-items: center;
    border-radius: 0.72rem;
    border: 1px solid color-mix(in srgb, var(--admin-primary) 28%, var(--admin-border));
    background: color-mix(in srgb, var(--admin-primary) 14%, var(--admin-surface));
    color: var(--admin-primary);
    font-size: 0.84rem;
    font-weight: 800;
}

.psb-avatar-dot {
    position: absolute;
    right: -2px;
    bottom: -2px;
    width: 0.52rem;
    height: 0.52rem;
    border: 2px solid var(--admin-surface-raised);
    border-radius: 50%;
    background: var(--admin-primary);
}

.psb-user-meta {
    min-width: 0;
    flex: 1;
}

.psb-user-row strong,
.psb-user-meta small {
    display: block;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.psb-user-row strong {
    font-size: 0.76rem;
    font-weight: 700;
    color: var(--admin-text);
}

.psb-user-meta small {
    margin-top: 0.14rem;
    color: var(--admin-muted);
    font-size: 0.66rem;
}

.psb-logout-form {
    margin: 0;
}

.psb-logout-btn {
    display: flex;
    width: 100%;
    align-items: center;
    justify-content: center;
    gap: 0.45rem;
    min-height: 2.05rem;
    border: 1px solid var(--admin-border);
    border-radius: 0.62rem;
    background: var(--admin-surface);
    color: var(--admin-muted);
    padding: 0.35rem 0.6rem;
    font-size: 0.73rem;
    font-weight: 650;
    transition: border-color 140ms ease, color 140ms ease, background-color 140ms ease;
}

.psb-logout-btn svg {
    width: 0.86rem;
    height: 0.86rem;
}

.psb-logout-btn:hover {
    border-color: color-mix(in srgb, var(--admin-danger) 42%, var(--admin-border));
    background: color-mix(in srgb, var(--admin-danger) 8%, var(--admin-surface));
    color: var(--admin-danger);
}

@media (max-width: 767px) {
    .psb-sidebar {
        display: none;
        width: min(19rem, 86vw);
        box-shadow: 0 24px 70px rgb(0 0 0 / 45%);
    }

    .psb-sidebar.psb-sidebar--open {
        z-index: 40;
        display: flex;
    }

    .psb-scrim {
        position: fixed;
        inset: 0;
        z-index: 35;
        display: block;
        background: rgb(4 10 8 / 60%);
        backdrop-filter: blur(4px);
    }

    .psb-close {
        display: grid;
    }
}
</style>
