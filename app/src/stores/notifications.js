import { Capacitor } from '@capacitor/core';
import { defineStore } from 'pinia';
import { ref } from 'vue';
import { api } from '../services/api';
import { showNativeLocalNotification } from '../services/devicePermissions';
import { usePermissionsStore } from './permissions';

const SURFACED_LOCAL_IDS_KEY = 'pikit_surfaced_local_notif_ids';

function loadSurfacedIds() {
  try {
    const raw = localStorage.getItem(SURFACED_LOCAL_IDS_KEY);
    if (!raw) return null;
    const parsed = JSON.parse(raw);
    return Array.isArray(parsed) ? parsed : [];
  } catch {
    return [];
  }
}

function saveSurfacedIds(ids) {
  try {
    localStorage.setItem(SURFACED_LOCAL_IDS_KEY, JSON.stringify(ids.slice(-60)));
  } catch {
    // Ignore storage quota errors
  }
}

export const useNotificationsStore = defineStore('notifications', () => {
  const notifications = ref([]);
  const unreadCount = ref(null);
  const isLoading = ref(false);
  const error = ref('');

  async function surfaceNewAndroidNotifications(list) {
    if (!Capacitor.isNativePlatform() || !Array.isArray(list) || list.length === 0) return;

    const permissionsStore = usePermissionsStore();
    if (!permissionsStore.hasLoaded) {
      await permissionsStore.refresh();
    }
    if (permissionsStore.statuses.notifications !== 'granted' || permissionsStore.firebaseConfigured) {
      return;
    }

    const existing = loadSurfacedIds();
    const unread = list.filter((item) => !item.read_at && item.id);

    // On first initialization of local tracking, avoid flooding old notifications
    if (existing === null) {
      saveSurfacedIds(list.map((item) => String(item.id)).filter(Boolean));
      return;
    }

    const seenSet = new Set(existing.map(String));
    const freshUnread = unread.filter((item) => !seenSet.has(String(item.id)));
    if (freshUnread.length === 0) return;

    for (const item of freshUnread.slice(0, 3)) {
      await showNativeLocalNotification({
        id: item.id,
        title: item.title || 'Pikit update',
        body: item.body || item.message || 'Open Pikit to view this notification.',
      });
    }

    const merged = [...existing, ...freshUnread.map((item) => String(item.id))];
    saveSurfacedIds([...new Set(merged)]);
  }

  async function fetchNotifications(requestOptions = {}) {
    isLoading.value = true;
    error.value = '';
    try {
      const response = await api.get('/me/notifications', requestOptions);
      notifications.value = response.notifications;
      unreadCount.value = response.unread_count;
      surfaceNewAndroidNotifications(response.notifications).catch(() => {});
      return true;
    } catch (requestError) {
      error.value = requestError.message || 'Could not load notifications.';
      return false;
    } finally {
      isLoading.value = false;
    }
  }

  async function markAsRead(id) {
    error.value = '';
    try {
      const response = await api.patch(`/me/notifications/${encodeURIComponent(id)}/read`, {});
      notifications.value = notifications.value.map((notification) => (
        notification.id === id
          ? { ...notification, read_at: response.read_at }
          : notification
      ));
      if (unreadCount.value !== null) {
        unreadCount.value = Math.max(0, unreadCount.value - 1);
      }
      return true;
    } catch (requestError) {
      error.value = requestError.message || 'Could not mark this notification as read.';
      return false;
    }
  }

  async function markAllAsRead() {
    error.value = '';
    try {
      await api.post('/me/notifications/read-all', {});
      const readAt = new Date().toISOString();
      notifications.value = notifications.value.map((notification) => ({
        ...notification,
        read_at: notification.read_at || readAt,
      }));
      unreadCount.value = 0;
      return true;
    } catch (requestError) {
      error.value = requestError.message || 'Could not mark notifications as read.';
      return false;
    }
  }

  function clearNotifications() {
    notifications.value = [];
    unreadCount.value = null;
    error.value = '';
  }

  return {
    notifications,
    unreadCount,
    isLoading,
    error,
    fetchNotifications,
    markAsRead,
    markAllAsRead,
    clearNotifications,
  };
});
