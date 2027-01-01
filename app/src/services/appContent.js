import { API_BASE_URL, api } from './api';

const CACHE_KEY = 'pikit-app-content-v1';
export const BUNDLED_APP_CONTENT = {
  version: 0,
  onboarding: {
    slides: [
      {
        id: 'depot-pickup',
        title: 'Depot Waybill Pickup',
        description: 'Vetted riders collect and deliver to you.',
        icon: 'depot',
        image_asset_id: null,
        image_alt: 'A depot building',
        image_url: null,
      },
      {
        id: 'transparent-pricing',
        title: 'Clear, Upfront Pricing',
        description: 'Exact distance and speed fare upfront.',
        icon: 'price',
        image_asset_id: null,
        image_alt: 'Transparent delivery pricing',
        image_url: null,
      },
      {
        id: 'proof-pin-handshake',
        title: 'Proof & PIN Handshake',
        description: 'Photo proof and 4-digit PIN at handoff.',
        icon: 'proof',
        image_asset_id: null,
        image_alt: 'Delivery verified with a PIN',
        image_url: null,
      },
    ],
  },
  home: { announcement: { enabled: false, title: '', body: '', image_asset_id: null, image_alt: '', image_url: null } },
  help: { faqs: [], contact: { phone: '', email: '', whatsapp_url: '' } },
  legal: { terms: { title: 'Terms of service', body: '' }, privacy: { title: 'Privacy policy', body: '' } },
  feature_flags: { home_announcements: false, help_center: false, legal_pages: false },
};

function isAppContent(value) {
  return value
    && Array.isArray(value.onboarding?.slides)
    && value.onboarding.slides.length > 0
    && value.home?.announcement
    && Array.isArray(value.help?.faqs)
    && value.help?.contact
    && value.legal?.terms
    && value.legal?.privacy
    && value.feature_flags;
}

function getCachedContent() {
  try {
    const cached = JSON.parse(localStorage.getItem(CACHE_KEY) || 'null');
    return isAppContent(cached) ? cached : null;
  } catch (error) {
    console.warn('Saved app content cache could not be read.', error);
    return null;
  }
}

export function getInitialAppContent() {
  return getCachedContent() || BUNDLED_APP_CONTENT;
}

export async function loadAppContent() {
  try {
    const content = await api.get('/app-content', { cache: 'no-store' });
    if (!isAppContent(content)) {
      throw new Error('The app content response is incomplete.');
    }

    try {
      localStorage.setItem(CACHE_KEY, JSON.stringify(content));
    } catch (error) {
      console.warn('App content was loaded but could not be cached.', error);
    }
    return { content, source: 'remote' };
  } catch (error) {
    console.warn('Could not refresh app content; using saved or bundled copy.', error);
    const cached = getCachedContent();
    return { content: cached || BUNDLED_APP_CONTENT, source: cached ? 'cache' : 'bundled' };
  }
}

export function appContentImageUrl(path) {
  if (!path) return '';
  return new URL(path, API_BASE_URL).href;
}
