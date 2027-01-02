import { Capacitor } from '@capacitor/core';
import pkg from '../../package.json';

const STORAGE_KEY = 'pikit:client_recent_failures';
const FAILURE_TTL_MS = 180_000;
const DEDUPE_TTL_MS = 30_000;
const PAGE_LOAD_ID = `${Date.now().toString(36)}-${Math.random().toString(36).slice(2, 8)}`;

const recentSentMap = new Map();

function getPlatform() {
  try {
    if (Capacitor.isNativePlatform()) {
      const p = Capacitor.getPlatform();
      if (p === 'android' || p === 'ios') return p;
    }
  } catch {
    // Fallback to web when Capacitor is unavailable in unit/browser environments.
  }
  return 'web';
}

function getCurrentRoutePath() {
  try {
    return `${window.location.pathname || '/'}${window.location.hash || ''}`.slice(0, 180);
  } catch {
    return '/';
  }
}

function normalizeEndpoint(method, endpoint) {
  const cleanMethod = String(method || 'GET').toUpperCase();
  const rawPath = String(endpoint || '/').split('?')[0];
  return `${cleanMethod} ${rawPath}`.slice(0, 180);
}

function isTelemetryEndpoint(endpoint) {
  return String(endpoint || '').includes('telemetry/client-events');
}

function readFailures() {
  try {
    const raw = globalThis.sessionStorage?.getItem(STORAGE_KEY);
    if (!raw) return [];
    const parsed = JSON.parse(raw);
    if (!Array.isArray(parsed)) return [];
    const cutoff = Date.now() - FAILURE_TTL_MS;
    return parsed.filter((item) => item && typeof item.at === 'number' && item.at >= cutoff);
  } catch {
    return [];
  }
}

function writeFailures(items) {
  try {
    globalThis.sessionStorage?.setItem(STORAGE_KEY, JSON.stringify(items.slice(-15)));
  } catch {
    // Ignore storage quota or private-mode errors.
  }
}

function shouldThrottle(key) {
  const now = Date.now();
  const last = recentSentMap.get(key) || 0;
  if (now - last < DEDUPE_TTL_MS) {
    return true;
  }
  recentSentMap.set(key, now);
  return false;
}

function sendTelemetry(apiBaseUrl, payload, authHeader = null) {
  if (typeof globalThis.fetch !== 'function' || !apiBaseUrl) {
    return;
  }

  const headers = {
    'Content-Type': 'application/json',
    Accept: 'application/json',
  };
  if (authHeader && typeof authHeader === 'string' && authHeader.startsWith('Bearer ')) {
    headers.Authorization = authHeader;
  }

  globalThis.fetch(`${apiBaseUrl}/telemetry/client-events`, {
    method: 'POST',
    headers,
    keepalive: true,
    body: JSON.stringify({
      platform: getPlatform(),
      app_version: pkg?.version || null,
      route: getCurrentRoutePath(),
      ...payload,
    }),
  }).catch(() => {});
}

export function recordApiFailure({ apiBaseUrl, method, endpoint, status, message, authHeader = null }) {
  if (isTelemetryEndpoint(endpoint)) return;
  const numericStatus = Number.isFinite(Number(status)) ? Number(status) : 0;
  if (numericStatus !== 0 && numericStatus < 500) {
    return;
  }

  const normalizedEndpoint = normalizeEndpoint(method, endpoint);
  const items = readFailures().filter((item) => item.key !== normalizedEndpoint);
  items.push({
    key: normalizedEndpoint,
    status: numericStatus,
    message: String(message || 'Request failed').slice(0, 140),
    at: Date.now(),
    loadId: PAGE_LOAD_ID,
  });
  writeFailures(items);

  if (shouldThrottle(`fail:${normalizedEndpoint}:${numericStatus}`)) {
    return;
  }

  sendTelemetry(apiBaseUrl, {
    event_type: 'api_error',
    endpoint: normalizedEndpoint,
    http_status: numericStatus,
    summary: `Client hit HTTP ${numericStatus} on ${normalizedEndpoint}: ${String(message || 'Request failed').slice(0, 140)}`,
    context: {
      previous_status: numericStatus,
    },
  }, authHeader);
}

export function recordApiSuccess({ apiBaseUrl, method, endpoint, authHeader = null }) {
  if (isTelemetryEndpoint(endpoint)) return;

  const normalizedEndpoint = normalizeEndpoint(method, endpoint);
  const items = readFailures();
  const matchIndex = items.findIndex((item) => item.key === normalizedEndpoint);
  if (matchIndex === -1) return;

  const failed = items[matchIndex];
  items.splice(matchIndex, 1);
  writeFailures(items);

  const afterRefresh = failed.loadId !== PAGE_LOAD_ID;
  const eventType = afterRefresh ? 'refresh_recovery' : 'retry_recovered';

  if (shouldThrottle(`${eventType}:${normalizedEndpoint}`)) {
    return;
  }

  sendTelemetry(apiBaseUrl, {
    event_type: eventType,
    endpoint: normalizedEndpoint,
    http_status: failed.status ?? null,
    summary: afterRefresh
      ? `User recovered ${normalizedEndpoint} after refreshing/reloading the app (previous HTTP ${failed.status ?? 0}).`
      : `User succeeded on ${normalizedEndpoint} after a retry (previous HTTP ${failed.status ?? 0}).`,
    context: {
      previous_status: failed.status ?? 0,
      recovery_delay_ms: Math.max(0, Date.now() - failed.at),
      recovered_after_refresh: afterRefresh,
    },
  }, authHeader);
}

export function reportClientRuntimeError(apiBaseUrl, error, info = '') {
  const message = String(error?.message || error || 'Unhandled client error').trim();
  if (!message || message.includes('AbortError') || message.includes('ResizeObserver loop')) {
    return;
  }

  if (shouldThrottle(`js:${message.slice(0, 100)}`)) {
    return;
  }

  sendTelemetry(apiBaseUrl, {
    event_type: 'client_error',
    endpoint: getCurrentRoutePath(),
    summary: `Unhandled app error: ${message.slice(0, 190)}`,
    context: {
      component_hook: info ? String(info).slice(0, 100) : undefined,
      stack: error?.stack ? String(error.stack).slice(0, 400) : undefined,
    },
  });
}
