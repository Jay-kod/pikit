# Pikit Engineering & Development Guidelines

Last updated: 2026-11-16  
App ID: `com.raven.pikit`

---

## 1. Prerequisites

- **PHP**: 8.2.12 or higher with extensions: `intl`, `pdo_mysql`, `curl`, `mbstring`, `fileinfo`.
- **Node.js**: v20 or v22 LTS with `npm` 10+.
- **Composer**: v2.2+.
- **Database**: MySQL 8.0+ / MariaDB 10.4+.
- **Mobile Toolchain**: Android Studio Ladybug or newer, Android SDK Platform 34+, Java 17+.

---

## 2. Backend Setup (`api/`)

### 1. Environment Configuration
```bash
cd api
cp .env.example .env
php artisan key:generate
```

Configure your MySQL connection in `api/.env`:
```ini
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=pikit
DB_USERNAME=root
DB_PASSWORD=
DB_QUEUE_TABLE=queue_jobs
```

### 2. Database Migrations & Seeds
Run all 13 migrations and seed Keffi depots, distance bands, and pricing tiers:
```bash
php artisan migrate:fresh --seed
```

### 3. Background Queue Worker
Pikit uses the database queue driver with the custom `queue_jobs` table:
```bash
php artisan queue:work --queue=default --tries=3
```

### 4. Filament Admin User
Create an administrator to access the Filament operations portal:
```bash
php artisan make:filament-user
```
Access the dashboard at `http://localhost:8000/admin`.

### 5. Running Tests
Run the complete automated test suite (77 tests, 344 assertions):
```bash
php artisan test
```

---

## 3. Frontend Mobile App Setup (`app/`)

### 1. Dependencies & Development Server
```bash
cd app
npm install
npm run dev
```

### 2. Production Build
```bash
npm run build
```

### 3. Capacitor Android Sync & Build
Sync the compiled Vite bundle and native plugins to Android:
```bash
npx cap sync android
npx cap open android
```
Or run directly onto a connected physical Android device / emulator:
```bash
npx cap run android
```

---

## 4. Architectural Rules & Standards

### Backend (Laravel 12)
- **Thin Controllers**: Controllers must only receive requests, authorize via Policies, invoke Action/Service classes, and return API Resources.
- **Form Requests**: Every incoming POST/PATCH/PUT payload must be validated via a dedicated `FormRequest`.
- **Policies**: Every domain resource operation must be guarded by a `Policy`.
- **State Machine Transitions**: Job status transitions MUST occur through `TransitionJobStatus` or dedicated Action classes. Direct column mutation on `job->status` without history tracking is strictly forbidden.
- **Monetary Units**: All money fields are integer **kobo**. Never use floats.
- **Queue Collisions**: Never rename queue jobs table back to `jobs` (collision with Pikit `jobs` table). Always use `queue_jobs`.

### Frontend (Vue 3 + Capacitor)
- **Script Setup**: Use Vue 3 `<script setup>` syntax with Composition API.
- **State Management**: Use Pinia stores for cross-component shared state (`stores/auth.js`, `stores/jobs.js`).
- **Touch Targets**: Minimum 48x48px on all buttons and inputs.
- **Four Screen States**: Every screen must handle Loading, Empty, Error, and Offline states.
- **Design Tokens**: Follow `docs/UI_GUIDELINES.md` for colors, status tokens, and typography.
