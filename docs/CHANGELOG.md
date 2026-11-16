# Pikit Changelog

All notable changes to the Pikit project are documented in this file.  
Format follows [Keep a Changelog](https://keepachangelog.com/en/1.0.0/).

---

## [0.4.0] - 2026-11-16 (Phase 4: Mobile UI & Design System)

### Added
- **Design Guidelines (`docs/UI_GUIDELINES.md`)**: Formalized Nigerian Emerald Green brand tokens (`#0D7A57`), uniform status tokens, typography scale, 48px touch targets, and low-data mobile optimizations.
- **Delivery Booking Screen (`CreateJobView.vue`)**: Multi-step depot selector across Keffi motor parks, waybill details, speed/size options, and live itemized price calculation.
- **Tracking & Details Screen (`JobDetailView.vue`)**: Real-time status stepper timeline, 4-digit Delivery PIN card, assigned rider contact card (Call/WhatsApp), proof photo carousel, Paystack checkout CTA, and floating WhatsApp support button.
- **Enhanced Home Screen (`HomeView.vue`)**: Active deliveries cards, recent history, rebook shortcuts, and four screen states (Loading, Empty, Error, Offline).
- **Client Services & Stores**: `jobsService` API client and `useJobsStore` Pinia store.
- **Capacitor Android Sync**: Compiled production assets synced to Android platform.

---

## [0.3.0] - 2026-11-16 (Phase 3: Payments, Security & Permissions)

### Added
- **Paystack Payment Integration**: `POST /api/v1/jobs/{job}/pay` creating tracked payment records and generating authorization URLs for in-app browser checkout.
- **Secure Webhook Handler**: `POST /api/v1/webhooks/paystack` verifying HMAC SHA512 signatures, validating paid amounts, enforcing idempotency via `webhook_events`, and transitioning jobs to `paid`.
- **Admin Refund Flow**: `ProcessRefund` action and Filament table action for full and partial refunds on failed/cancelled deliveries.
- **Scheduler Automation**: Console commands `jobs:expire-unpaid` (cancels unpaid requests after 60 mins) and `jobs:alert-stuck` (detects delayed deliveries).
- **Push Device Tokens**: `POST /api/v1/devices` and `DELETE /api/v1/devices` for FCM device token registration.
- **Queued Notification Service**: `SendJobStatusNotification` listener providing customer push updates and normalized WhatsApp fallback links.

---

## [0.2.0] - 2026-11-16 (Phase 2: MVP Core Features)

### Added
- **Pricing Engine**: `PriceCalculator` service calculating distance via Haversine formula, base fees, speed/size tiers, and commission splits in unsigned integer kobo.
- **Quotes API**: `POST /api/v1/quotes` returning itemized price lines with rate limits.
- **Customer Job Request Flow**: `CreateJob` action, `JobPolicy`, encrypted `delivery_pin` generation, and `POST /api/v1/jobs`.
- **Rider Application Flow**: `POST /api/v1/rider/apply`, `GET /api/v1/rider/profile`, and `PATCH /api/v1/rider/availability`.
- **Admin Operations**: Filament `RiderResource` and `JobResource` with manual rider assignment (`AssignRider` action).
- **Rider Execution Flow**: `GET /api/v1/rider/jobs`, `POST /api/v1/rider/jobs/{job}/status` (`at_depot`, `picked_up`, `in_transit`, `arrived`, `failed_pickup`, `failed_delivery`), proof photo uploads to private disk, and delivery PIN verification with 3-attempt lockout.
- **Job Cancellation & Timeline**: `POST /api/v1/jobs/{job}/cancel` with pre-pickup validation and full status history timeline.

---

## [0.1.0] - 2026-11-15 (Phase 1: Architecture & Foundation)

### Added
- Project documentation: `PROJECT_CONTEXT.md`, `ARCHITECTURE.md`, `DATABASE.md`, `TODO.md`, `CLAUDE.md`.
- Database schema: 13 migrations covering users, riders, depots, pricing tiers, jobs, price lines, status history, photos, payments, webhooks, refunds, payouts, and disputes.
- Seeders: `DepotSeeder` (Keffi parks) and `PricingSeeder` (tiers and bands).
- Google Token Auth: `POST /api/v1/auth/google`, `GET/PATCH /api/v1/me`, and Sanctum token issuance.
- Mobile Shell: Vue 3 + Tailwind CSS + Pinia + Capacitor Android shell (`com.raven.pikit`) with native social login and biometric plugins.
