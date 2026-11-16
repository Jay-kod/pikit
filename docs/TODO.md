# Pikit: TODO

Last updated: 2026-11-15
Rule: finish a phase before starting the next. Phase 0 runs **in parallel** with Phase 1.

## Phase 0: Validation and product definition (parallel, start now)
- [ ] Pick one Keffi depot and one trusted rider
- [ ] Take pickup requests on WhatsApp (goods, waybill number, drop-off, urgency)
- [ ] Charge a flat zone fee; log every job: time spent, price, problems
- [ ] Target: 15 to 20 paid jobs in 2 weeks
- [ ] Answer the open questions in PROJECT_CONTEXT.md (liability cap, commission, depots, rider vetting, cash policy)
- [ ] Check name availability: Play Store, X/Instagram/TikTok handles, domain, CAC name search
- [ ] Say "Pikit" aloud to 5 people and ask them to type it

## Phase 1: Architecture and foundation
- [x] App ID fixed: `com.raven.pikit`
- [x] Create repo, branches, `.env.example`, `CLAUDE.md` with project rules
- [x] Laravel install, Sanctum, Filament, queue (database driver)
- [x] Migrations and seeders from DATABASE.md (seed depots, tiers, settings)
- [x] Enums, JobStatus transitions map
- [x] Vue 3 + Tailwind + Capacitor shell running on an Android phone
- [ ] Staging deploy with HTTPS (e.g. Railway)
- [ ] **Google Sign-In end to end (first feature):**
  - [ ] Google Cloud project, consent screen published, Web and Android client IDs (debug SHA-1)
  - [ ] `@capgo/capacitor-social-login` working on a real phone
  - [x] `POST /auth/google`: verify ID token (audience, expiry, email_verified), find or create by `google_id`, issue Sanctum token
  - [x] Profile step (phone) and `GET/PATCH /me`
  - [x] Intro slides (3 max, skippable, shown once) and launch routing
  - [x] Fingerprint opt-in: secure token storage plus biometric unlock, with Settings toggle
  - [ ] Add the release-key SHA-1 before sharing any APK

## Phase 2: MVP core features
- [x] Rider application flow (Google sign-in, apply, admin approves)
- [x] PriceCalculator plus `POST /quotes` with itemized price
- [x] Customer request flow (depot, waybill, collector, drop-off, speed)
- [x] Admin: approve riders, assign rider to job
- [x] Rider app: job list, status steps, photo proof
- [x] Delivery PIN flow
- [x] Customer job timeline and history

## Phase 3: Payments, security and permissions
- [x] Paystack initialize plus in-app browser checkout
- [x] Webhook: signature check, idempotency, amount and reference verification
- [x] Refund flow (admin)
- [x] Policies on all actions; rate limits; private file storage with signed URLs
- [x] Push notifications plus SMS/WhatsApp fallback
- [x] Scheduler: unpaid expiry, stuck-job alert

## Phase 4: UX/UI refinement
- [x] UI_GUIDELINES.md (one brand color, status color set, type scale, spacing)
- [x] Loading, empty, error, offline states on every screen
- [x] "Get help" WhatsApp button with job ID
- [x] Saved places and one-tap rebook
- [x] Low-data and low-end Android pass

## Phase 5: Testing and QA
- [x] Feature tests: state machine, pricing, payment webhook, policies
- [x] Test payments with Paystack test keys, including duplicate and forged webhooks
- [ ] Real jobs with 2 to 3 riders on real phones
- [ ] Fix what the riders and customers actually hit

## Phase 6: Deployment
- [ ] Production environment, backups, monitoring (Sentry)
- [ ] Signed Android APK on a link, with an install guide for "unknown sources"
- [ ] Switch Paystack to live keys
- [ ] Soft launch in Keffi
- [ ] Later: Play Store ($25 one-time), iOS TestFlight (Apple Developer, $99/year)

## Phase 7: Analytics, optimization and monetization
- [ ] Track: jobs per day, cancel rate, failed pickups, average waiting time, repeat customers, margin per job
- [ ] Tune prices and commission from real data
- [ ] Consider subscriptions or business accounts

## Phase 8: Scaling and advanced features
- [ ] Auto-matching, live GPS (Android riders first), in-app chat, ratings, wallet, more cities

## Core Documentation
- [x] API.md
- [x] SECURITY.md
- [x] UI_GUIDELINES.md
- [x] DEVELOPMENT_GUIDELINES.md
- [x] CHANGELOG.md
