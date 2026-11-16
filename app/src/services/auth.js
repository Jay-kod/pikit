import { SocialLogin } from '@capgo/capacitor-social-login';
import { NativeBiometric } from '@capgo/capacitor-native-biometric';
import { Capacitor } from '@capacitor/core';
import { api } from './api';

const SERVER_KEY = 'com.raven.pikit';

export const authService = {
  /**
   * Initialize social login provider
   */
  async init() {
    if (Capacitor.isNativePlatform()) {
      try {
        await SocialLogin.initialize({
          google: {
            webClientId: import.meta.env.VITE_GOOGLE_WEB_CLIENT_ID || '',
          },
        });
      } catch (e) {
        console.warn('SocialLogin init failed or already initialized', e);
      }
    }
  },

  /**
   * Perform Google Sign-In and exchange token with backend
   */
  async loginWithGoogle() {
    let idToken = null;

    if (Capacitor.isNativePlatform()) {
      await this.init();
      const res = await SocialLogin.login({
        provider: 'google',
        options: {
          scopes: ['email', 'profile'],
        },
      });
      idToken = res.result?.idToken;
    } else {
      // In web development / testing fallback
      const mockToken = prompt('Web dev test: Enter mock Google ID token or press OK for demo token:', 'mock_google_token_dev');
      idToken = mockToken || 'mock_google_token_dev';
    }

    if (!idToken) {
      throw new Error('Google sign-in was cancelled or returned no token.');
    }

    // Exchange with Laravel backend
    const response = await api.post('/auth/google', {
      id_token: idToken,
      device_name: Capacitor.getPlatform() || 'web',
    });

    return response;
  },

  /**
   * Check if device supports biometrics
   */
  async checkBiometricsAvailable() {
    if (!Capacitor.isNativePlatform()) return false;
    try {
      const res = await NativeBiometric.isAvailable();
      return !!res.isAvailable;
    } catch {
      return false;
    }
  },

  /**
   * Authenticate with fingerprint/biometrics
   */
  async promptBiometricUnlock() {
    if (!Capacitor.isNativePlatform()) return true;

    await NativeBiometric.verifyIdentity({
      reason: 'Confirm your fingerprint to unlock Pikit',
      title: 'Biometric Unlock',
      subtitle: 'Unlock with your fingerprint',
      description: 'Touch the fingerprint sensor to continue',
    });

    return true;
  },

  /**
   * Store token securely in Keystore/Keychain
   */
  async saveSecureToken(token) {
    if (Capacitor.isNativePlatform()) {
      try {
        await NativeBiometric.setCredentials({
          server: SERVER_KEY,
          username: 'pikit_auth_token',
          password: token,
        });
      } catch (e) {
        console.warn('Failed to save credentials in biometric storage', e);
      }
    }
  },

  /**
   * Delete token from Keystore/Keychain
   */
  async clearSecureToken() {
    if (Capacitor.isNativePlatform()) {
      try {
        await NativeBiometric.deleteCredentials({
          server: SERVER_KEY,
        });
      } catch (e) {
        console.warn('Failed to delete biometric credentials', e);
      }
    }
  },
};
