import { Capacitor } from '@capacitor/core';
import { defineStore } from 'pinia';
import { computed, ref } from 'vue';
import {
  REQUIRED_PERMISSIONS,
  checkDevicePermissions,
  openDeviceAppSettings,
  requestAllCorePermissions,
  requestDevicePermission,
} from '../services/devicePermissions';

const INITIAL_PROMPT_STORAGE_KEY = 'pikit_initial_permissions_prompted_v1';

export const usePermissionsStore = defineStore('permissions', () => {
  const isNative = Capacitor.isNativePlatform();
  const statuses = ref({
    notifications: 'prompt',
    camera: 'prompt',
    location: 'prompt',
    photos: isNative ? 'prompt' : 'granted',
  });
  const locationAccuracy = ref('none');
  const firebaseConfigured = ref(false);
  const sdkInt = ref(0);
  const isChecking = ref(false);
  const isRequesting = ref(false);
  const hasLoaded = ref(false);
  const hasPromptedOnInstall = ref(localStorage.getItem(INITIAL_PROMPT_STORAGE_KEY) === '1');

  const items = computed(() => REQUIRED_PERMISSIONS.map((permission) => ({
    ...permission,
    status: statuses.value[permission.key] || 'prompt',
  })));

  const missingItems = computed(() => items.value.filter((item) => {
    if (!isNative && item.key === 'photos') return false;
    if (!isNative && item.key === 'camera') return item.status === 'denied';
    return item.status !== 'granted';
  }));

  const grantedCount = computed(() => items.value.filter((item) => item.status === 'granted').length);
  const totalCount = computed(() => items.value.length);
  const needsAction = computed(() => {
    if (isNative) {
      return missingItems.value.length > 0;
    }
    return statuses.value.notifications === 'denied' || statuses.value.location === 'denied';
  });

  function applyResult(result) {
    statuses.value = {
      notifications: result.notifications || 'prompt',
      camera: result.camera || 'prompt',
      location: result.location || 'prompt',
      photos: result.photos || (isNative ? 'prompt' : 'granted'),
    };
    locationAccuracy.value = result.locationAccuracy || 'none';
    firebaseConfigured.value = Boolean(result.firebaseConfigured);
    sdkInt.value = Number(result.sdkInt || 0);
    hasLoaded.value = true;
  }

  async function refresh() {
    if (isChecking.value) return statuses.value;
    isChecking.value = true;
    try {
      const result = await checkDevicePermissions();
      applyResult(result);
    } finally {
      isChecking.value = false;
    }
    return statuses.value;
  }

  async function request(key) {
    if (isRequesting.value) return statuses.value;
    isRequesting.value = true;
    try {
      const result = await requestDevicePermission(key);
      applyResult(result);
    } finally {
      isRequesting.value = false;
    }
    return statuses.value;
  }

  async function requestAll() {
    if (isRequesting.value) return statuses.value;
    isRequesting.value = true;
    try {
      const result = await requestAllCorePermissions();
      applyResult(result);
    } finally {
      isRequesting.value = false;
    }
    return statuses.value;
  }

  async function openSettings() {
    return openDeviceAppSettings();
  }

  function markInitialPromptHandled() {
    hasPromptedOnInstall.value = true;
    localStorage.setItem(INITIAL_PROMPT_STORAGE_KEY, '1');
  }

  return {
    isNative,
    statuses,
    locationAccuracy,
    firebaseConfigured,
    sdkInt,
    isChecking,
    isRequesting,
    hasLoaded,
    hasPromptedOnInstall,
    items,
    missingItems,
    grantedCount,
    totalCount,
    needsAction,
    refresh,
    request,
    requestAll,
    openSettings,
    markInitialPromptHandled,
  };
});
