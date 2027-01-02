import { createApp } from 'vue';
import { createPinia } from 'pinia';
import router from './router';
import App from './App.vue';
import { API_BASE_URL } from './services/api';
import { reportClientRuntimeError } from './services/clientTelemetry';
import './assets/main.css';

const app = createApp(App);

app.config.errorHandler = (err, _instance, info) => {
  reportClientRuntimeError(API_BASE_URL, err, info);
};

if (typeof window !== 'undefined') {
  window.addEventListener('error', (event) => {
    reportClientRuntimeError(API_BASE_URL, event.error || event.message, 'window.error');
  });
  window.addEventListener('unhandledrejection', (event) => {
    reportClientRuntimeError(API_BASE_URL, event.reason, 'window.unhandledrejection');
  });
}

app.use(createPinia());
app.use(router);

app.mount('#app');
