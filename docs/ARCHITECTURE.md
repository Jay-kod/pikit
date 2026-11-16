# Pikit: Architecture

Last updated: 2026-11-15
Principle: **the simplest architecture that safely supports the MVP.** One Laravel app and one mobile app, no microservices.

## Components
```
[Capacitor app: Vue 3 + Tailwind]  --HTTPS/JSON-->  [Laravel API]  --> [MySQL]
        |  (camera, push, geolocation)                  |--> [Queue worker + scheduler]
        |                                                |--> [Private file storage]
[Filament admin panel] ------------------ same Laravel app
                                                         |--> Paystack (payments + webhooks)
                                                         |--> FCM (push), SMS provider (job-status fallback only)
                                                         |--> Google (ID token verification)
```

## Stack
| Layer | Choice | Why |
|---|---|---|
| Mobile | Vue 3, Vite, Pinia, Vue Router, Tailwind, **Capacitor** | Reuses existing skills; one codebase for Android and iOS |
| Login | **Google Sign-In** via `@capgo/capacitor-social-login` (native account picker) | Free, no passwords, no SMS cost |
| Native plugins | push-notifications, camera, geolocation, browser, preferences | Photo proof, notifications, hosted checkout |
| API | Laravel (current stable), **Sanctum** token auth | Mobile token auth, not SPA cookies |
| DB | MySQL | Existing skill; see DATABASE.md |
| Admin | Laravel **Filament** (assumed) | Fastest route to a safe admin panel |
| Queue | `database` driver first, Redis later | No extra service at the start |
| Files | Private disk, signed temporary URLs | Photos hold waybills and phone numbers |
| Push | Firebase Cloud Messaging (Android now, APNs for iOS later) | |
| Errors | Sentry (optional but recommended) | You must see failures from real riders |
| Hosting | Always-on host with HTTPS (e.g. Railway) | Paystack webhooks need a reliable public endpoint |

## Laravel structure
```
app/
  Enums/            JobStatus, UserRole, PaymentStatus, PhotoType ...
  Models/
  Actions/Jobs/     CreateJob, AssignRider, MarkAtDepot, MarkPickedUp,
                    MarkInTransit, MarkArrived, VerifyDeliveryPin,
                    CancelJob, FailPickup, FailDelivery, CompleteJob
  Services/
    Pricing/        PriceCalculator (single source of truth for price)
    Payments/       PaystackGateway, PaymentReconciler
    Notifications/  JobNotifier (push + SMS fallback)
  Policies/         JobPolicy, PhotoPolicy ...
  Http/
    Controllers/Api/   thin controllers only
    Requests/          Form Requests for all validation
    Resources/         API Resources (never return raw models)
  Events/ + Listeners/ JobStatusChanged -> notify, write history
  Console/            scheduled tasks
```
Controllers validate (Form Request), authorize (Policy), call **one Action**, and return a Resource. Business logic lives in Actions and Services.

## Authentication (Google Sign-In)
Flow:
1. The app calls the plugin, which opens the **native Google account picker** (Android uses Credential Manager). Google blocks OAuth inside embedded WebViews, so a web login page inside Capacitor will not work.
2. The plugin returns a Google **ID token** to the app.
3. App sends it to `POST /auth/google`.
4. Laravel verifies the token with Google's library: valid signature, not expired, issuer is Google, **audience matches our client IDs**, and `email_verified` is true.
5. Find or create the user by `google_id` (never by email alone). Issue a Sanctum token. Return the user and whether `profile_completed_at` is set.
6. If the profile is incomplete, the app shows a one-screen form for the phone number before any job can be requested.

Google Cloud setup (do this first):
- Create a project, configure the OAuth consent screen, and **publish it to production**. Basic scopes (openid, email, profile) are enough. A consent screen left in "testing" blocks real users.
- Create a **Web** client ID: its ID goes to the plugin as `webClientId` and to Laravel as the expected audience.
- Create **Android** client IDs: package name plus the SHA-1 of **each** signing key you use: debug, release/upload, and later Play App Signing. A SHA-1 mismatch is the most common cause of Google sign-in failing only on release builds.
- Create an **iOS** client ID (bundle ID) plus the reversed-client-ID URL scheme in `Info.plist` when you start iOS.
- App ID (package name) is **com.raven.pikit**. Use exactly this in Capacitor, the Android client ID, and the signing config.

Notes:
- A rider is a user who signs in with Google, applies (creates a `riders` row with status `pending`), and is approved by admin, who then sets their role to `rider`.
- If the user later wants a different Google account, they sign out and in; accounts are keyed by `google_id`.
- Sign in with Apple becomes necessary if the app is ever listed on the App Store with third-party login. Not needed for APK links, and not planned for TestFlight-only distribution (confirm when you get there).

### App launch and onboarding flow
```
Launch -> read local state (onboarding_seen, token, biometric_enabled)

1. No onboarding_seen        -> Intro slides (max 3, Skip button, shown once) -> Login
2. Token + biometric on      -> Fingerprint prompt -> Home
                                (fail or cancel -> Login with Google)
3. Token, biometric off      -> Home (GET /me confirms the token is still valid)
4. No token                  -> Login (Google)

After a successful Google sign-in, route by server state:
  profile_completed_at null  -> Profile step (confirm name, phone)
  biometric not yet asked,
  device supports it         -> "Use fingerprint next time?" (Enable / Not now)
  then                       -> Home
```
Rules:
- Permissions are requested **in context**: location when the user taps "use my current location" for the drop-off; notifications after the first job is placed; camera when a rider takes proof. Stacking permission dialogs right after login makes users deny them.
- **Fingerprint unlocks a token stored in the device's secure storage** (Keystore/Keychain). If the fingerprints on the phone change, or the token is expired or revoked, the user signs in with Google again.
- Sanctum tokens get an expiry long enough to be convenient (e.g. weeks) and are revoked on logout.
- "Not now" on fingerprint is never a dead end: the same option lives in Settings.
- Biometric plugin: a Capacitor native-biometric plugin (e.g. `@capgo/capacitor-native-biometric`; verify it is current before adopting).
- Account recovery is Google's: if a user loses access to their Google account, they lose access to their Pikit account. Acceptable for the MVP; admin can reassign manually in a support case.
- Keep the post-login steps to the minimum: profile (phone), then the fingerprint offer.

## Job state machine
Single source of truth: `JobStatus` enum plus an allowed-transitions map, used by every Action.

| From | To | Who | Condition |
|---|---|---|---|
| (new) | awaiting_payment | system | job created; price calculated |
| awaiting_payment | paid | webhook | verified Paystack success |
| awaiting_payment | cancelled | customer / scheduler | manual or expiry |
| paid | rider_assigned | admin | rider approved and available |
| paid | cancelled | customer / admin | triggers refund flow |
| rider_assigned | at_depot | rider | |
| at_depot | picked_up | rider | goods photo + waybill photo required |
| at_depot | failed_pickup | rider | reason + photo required |
| picked_up | in_transit | rider | |
| in_transit | arrived | rider | |
| arrived | delivered | rider | correct PIN (or admin override with note) |
| arrived | failed_delivery | rider | reason required |
| delivered | completed | system | after dispute window |
| any non-terminal | disputed | customer / admin | |
| failed_* / disputed | refunded | admin | |

Every transition writes `job_status_history` and fires `JobStatusChanged`.

## Pricing
`PriceCalculator::quote(depot, dropoff, speedTier, sizeTier, [waitingMinutes])` returns itemized lines and a total in kobo.
- Distance computed server-side from depot and drop-off coordinates (straight-line to start; a routing API later if needed).
- Waiting fee is added at completion if the rider waited beyond the free window. The rule is displayed to the customer **before** they pay.
- `POST /api/quotes` returns a preview. `POST /api/jobs` recalculates and **ignores any price the client sends**.

## Payments (Paystack)
1. App calls `POST /api/jobs`. The server creates the job, calculates the price, and calls Paystack *initialize* (amount in kobo, our unique reference).
2. App opens the returned `authorization_url` in an in-app browser (Capacitor Browser).
3. Paystack calls `POST /api/webhooks/paystack`.
4. Server verifies the `x-paystack-signature` header (HMAC SHA512 of the **raw body** with the secret key). Invalid means 401.
5. Server records the event in `webhook_events` (unique key = idempotent), then verifies the transaction with Paystack's verify endpoint and checks **amount and reference match the job**.
6. Only then: payment marked success, job moves to `paid`, commission and rider earning are fixed.
7. The app's own "payment done" screen is **never trusted**. It just polls the job status.

## API surface (v1 draft; details go in API.md)
- Auth: `POST /auth/google` (exchange Google ID token for a Sanctum token), `POST /auth/logout`, `GET /me`, `PATCH /me` (complete profile: phone)
- Reference: `GET /depots`, `GET /options` (speed and size tiers)
- Customer: `POST /quotes`, `POST /jobs`, `GET /jobs`, `GET /jobs/{job}`, `POST /jobs/{job}/cancel`, `POST /jobs/{job}/pay`, `POST /jobs/{job}/disputes`
- Rider: `GET /rider/jobs`, `POST /rider/jobs/{job}/status`, `POST /rider/jobs/{job}/photos`, `POST /rider/jobs/{job}/verify-pin`, `PATCH /rider/availability`
- Devices: `POST /devices`
- Webhook: `POST /webhooks/paystack` (no auth; signature only)
- All responses via API Resources, versioned under `/api/v1`.

## Notifications
- Push on every status change that matters to the customer.
- SMS or WhatsApp link fallback for: rider assigned, picked up, arrived, delivered. Push alone will not reach everyone.
- Notifications are queued, never sent inside the request.

## Scheduler tasks
- Expire unpaid jobs after the configured window.
- Flag jobs stuck in one status too long (admin alert).

## Security checklist
- Sanctum tokens with expiry; revoke on logout.
- Rate limits: `/auth/google`, PIN verify, quote, uploads.
- Policies on every job action (a customer sees only their jobs; a rider only their assigned jobs).
- Mass assignment: explicit `$fillable`; role and status never fillable from requests.
- Validation through Form Requests; uploads limited by type and size, stored on the private disk, served via signed URLs.
- Delivery PIN: encrypted at rest, attempt-limited, lock plus admin alert after repeated failures.
- No passwords for app users. The only secret on the device is the Sanctum token, kept in secure storage.
- Admin panel login is separate and restricted to admins.
- Secrets only in environment variables; `APP_DEBUG=false` in production.
- Paystack secret key never in the mobile app.
- Daily database backups, tested restore.
- HTTPS only; CORS limited.

## Mobile app notes (Capacitor)
- Compress photos on the device before upload (weak data connections).
- Cache the last known job list so the app opens instantly and shows stale data with a "refreshing" indicator when offline.
- Every screen needs loading, empty, error, and offline states.
- MVP has no background GPS. Status steps are rider-tapped. A background-location plugin comes later, for Android riders first.
- Android release: signed APK shared by link. iOS: TestFlight via a Mac, only after demand is proven.

## Scale
Not a concern for the MVP. Indexes are defined in DATABASE.md. Move the queue to Redis and add read caching when job volume or admin load makes it necessary, and not before.

## Open architecture questions
- Distance: straight-line is good enough to launch; is a routing API worth the cost later?
- Do riders need an offline queue for status updates when data drops mid-delivery? (Likely yes in a later phase.)
