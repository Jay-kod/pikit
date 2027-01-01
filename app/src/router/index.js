import { createRouter, createWebHistory } from 'vue-router';
import { Capacitor } from '@capacitor/core';
import { useAuthStore } from '../stores/auth';
import { authService } from '../services/auth';

const routes = [
  {
    path: '/',
    name: 'home',
    component: () => import('../views/HomeView.vue'),
    meta: { requiresAuth: true, appShell: true },
  },
  {
    path: '/deliveries',
    name: 'deliveries',
    component: () => import('../views/DeliveriesView.vue'),
    meta: { requiresAuth: true, appShell: true },
  },
  {
    path: '/settings',
    name: 'settings',
    component: () => import('../views/SettingsView.vue'),
    meta: { requiresAuth: true, appShell: true },
  },
  {
    path: '/notifications',
    name: 'notifications',
    component: () => import('../views/NotificationsView.vue'),
    meta: { requiresAuth: true, appShell: true },
  },
  {
    path: '/onboarding',
    name: 'onboarding',
    component: () => import('../views/OnboardingView.vue'),
    meta: { guestOnly: true },
  },
  {
    path: '/login',
    name: 'login',
    component: () => import('../views/LoginView.vue'),
    meta: { guestOnly: true },
  },
  {
    path: '/verify-email',
    name: 'verify-email',
    component: () => import('../views/VerifyEmailOtpView.vue'),
    meta: { guestOnly: true },
  },
  {
    path: '/reset-password',
    name: 'reset-password',
    component: () => import('../views/ResetPasswordView.vue'),
    meta: { guestOnly: true },
  },
  {
    path: '/profile-completion',
    name: 'profile-completion',
    component: () => import('../views/ProfileCompletionView.vue'),
    meta: { requiresAuth: true },
  },
  {
    path: '/account',
    name: 'account',
    component: () => import('../views/AccountView.vue'),
    meta: { requiresAuth: true, appShell: true },
  },
  {
    path: '/account/:section',
    name: 'account-section',
    component: () => import('../views/AccountDetailsView.vue'),
    meta: { requiresAuth: true, appShell: true },
  },
  {
    path: '/biometric-prompt',
    name: 'biometric-prompt',
    component: () => import('../views/BiometricPromptView.vue'),
    meta: { requiresAuth: true },
  },
  {
    path: '/help',
    name: 'help-center',
    component: () => import('../views/HelpView.vue'),
    meta: { requiresAuth: true, appShell: true },
  },
  {
    path: '/legal/:page(terms|privacy)',
    name: 'legal-page',
    component: () => import('../views/LegalView.vue'),
    meta: { requiresAuth: true, appShell: true },
  },
  {
    path: '/jobs/create',
    name: 'create-job',
    component: () => import('../views/CreateJobView.vue'),
    meta: { requiresAuth: true },
  },
  {
    path: '/jobs/:id',
    name: 'job-detail',
    component: () => import('../views/JobDetailView.vue'),
    meta: { requiresAuth: true },
  },
  {
    path: '/rider',
    name: 'rider-home',
    component: () => import('../views/RiderHomeView.vue'),
    meta: { requiresAuth: true, appShell: true, requiresRider: true },
  },
  {
    path: '/rider/apply',
    name: 'rider-apply',
    component: () => import('../views/RiderApplyView.vue'),
    meta: { requiresAuth: true, appShell: true },
  },
  {
    path: '/rider/jobs/:id',
    name: 'rider-job-detail',
    component: () => import('../views/RiderJobDetailView.vue'),
    meta: { requiresAuth: true, requiresRider: true },
  },
];

const router = createRouter({
  history: createWebHistory(),
  routes,
});

const accountSections = new Set(['profile', 'email', 'phone', 'identity', 'permissions', 'devices', 'locations', 'security', 'refunds']);
let isAppInitialized = false;

function defaultHomeRoute(authStore) {
  return { name: authStore.isRider ? 'rider-home' : 'home' };
}

router.beforeEach(async (to, from, next) => {
  const authStore = useAuthStore();

  if (to.name === 'account-section' && !accountSections.has(to.params.section)) {
    return next({ name: 'account' });
  }

  // 1. Initial Launch Routing (runs once on cold start)
  if (!isAppInitialized) {
    isAppInitialized = true;

    // Rule 1: No onboarding_seen -> Intro slides
    if (!authStore.hasSeenOnboarding) {
      if (to.name !== 'onboarding') {
        return next({ name: 'onboarding' });
      }
      return next();
    }

    // Rule 2: Verify existing session token silently without auto-prompting biometrics on launch
    if (authStore.isAuthenticated) {
      try {
        await authStore.fetchUser();

        // Check if profile is complete
        if (!authStore.isProfileComplete) {
          if (to.name !== 'profile-completion') {
            return next({ name: 'profile-completion' });
          }
          return next();
        }

        if (['login', 'verify-email', 'onboarding'].includes(to.name) || (to.name === 'home' && authStore.isRider)) {
          return next(defaultHomeRoute(authStore));
        }
      } catch {
        // Token invalid, expired, or timed out
        await authStore.lockSessionForTimeout();
        return next({ name: 'login' });
      }
    } else {
      // Rule 3: No active token -> Login (user may trigger fingerprint manually there if enabled)
      if (!['login', 'verify-email', 'onboarding', 'reset-password'].includes(to.name)) {
        return next({ name: 'login' });
      }
    }
  }

  // Normal navigation guards
  if (to.meta.requiresAuth && !authStore.isAuthenticated) {
    return next({ name: 'login' });
  }

  if (to.meta.guestOnly && authStore.isAuthenticated) {
    return next(defaultHomeRoute(authStore));
  }

  if (to.name === 'home' && authStore.isAuthenticated && authStore.isRider) {
    return next({ name: 'rider-home' });
  }

  if (to.meta.requiresRider && authStore.user && !authStore.isRider) {
    return next({ name: 'rider-apply' });
  }

  next();
});

export default router;
