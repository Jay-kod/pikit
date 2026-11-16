import { createRouter, createWebHistory } from 'vue-router';
import HomeView from '../views/HomeView.vue';
import OnboardingView from '../views/OnboardingView.vue';
import LoginView from '../views/LoginView.vue';
import ProfileCompletionView from '../views/ProfileCompletionView.vue';
import BiometricPromptView from '../views/BiometricPromptView.vue';
import { useAuthStore } from '../stores/auth';
import { authService } from '../services/auth';

const routes = [
  {
    path: '/',
    name: 'home',
    component: HomeView,
    meta: { requiresAuth: true },
  },
  {
    path: '/onboarding',
    name: 'onboarding',
    component: OnboardingView,
    meta: { guestOnly: true },
  },
  {
    path: '/login',
    name: 'login',
    component: LoginView,
    meta: { guestOnly: true },
  },
  {
    path: '/profile-completion',
    name: 'profile-completion',
    component: ProfileCompletionView,
    meta: { requiresAuth: true },
  },
  {
    path: '/biometric-prompt',
    name: 'biometric-prompt',
    component: BiometricPromptView,
    meta: { requiresAuth: true },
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
];

const router = createRouter({
  history: createWebHistory(),
  routes,
});

let isAppInitialized = false;

router.beforeEach(async (to, from, next) => {
  const authStore = useAuthStore();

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

    // Rule 2 & 3: User has token
    if (authStore.isAuthenticated) {
      // If biometric is enabled, prompt fingerprint unlock
      if (authStore.isBiometricEnabled) {
        try {
          await authService.promptBiometricUnlock();
        } catch {
          // If biometric fails or cancelled, send to login
          authStore.logout();
          return next({ name: 'login' });
        }
      }

      // Confirm token is still valid via GET /me
      try {
        await authStore.fetchUser();

        // Check if profile is complete
        if (!authStore.isProfileComplete) {
          if (to.name !== 'profile-completion') {
            return next({ name: 'profile-completion' });
          }
          return next();
        }

        if (to.name === 'login' || to.name === 'onboarding') {
          return next({ name: 'home' });
        }
      } catch {
        // Token invalid or revoked
        authStore.logout();
        return next({ name: 'login' });
      }
    } else {
      // Rule 4: No token -> Login
      if (to.name !== 'login' && to.name !== 'onboarding') {
        return next({ name: 'login' });
      }
    }
  }

  // Normal navigation guards
  if (to.meta.requiresAuth && !authStore.isAuthenticated) {
    return next({ name: 'login' });
  }

  if (to.meta.guestOnly && authStore.isAuthenticated) {
    return next({ name: 'home' });
  }

  next();
});

export default router;
