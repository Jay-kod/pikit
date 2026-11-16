# Pikit Security Architecture & Policies

Last updated: 2026-11-16  
App ID: `com.raven.pikit`  
Security Classification: Production Tier 1

---

## 1. Threat Model & Overview

Pikit coordinates real physical assets (parcels, cash transactions, and delivery riders) in Keffi, Nigeria. The platform enforces a zero-trust architecture between client applications and the backend API.

Key risks mitigated:
1. **Theft & Misdelivery**: Handover to incorrect persons.
2. **Payment Forgery & Replay Attacks**: Fake or duplicate webhook notifications.
3. **Brute Force on Delivery PINs**: Guessing 4-digit handover codes.
4. **Data Privacy Leaks**: Unauthorized access to waybills, recipient phone numbers, and delivery photographs.
5. **Privilege Escalation**: Non-admins issuing refunds or assigning jobs.

---

## 2. Authentication & Authorization

### Google Sign-In Verification
- Authenticated via `@capgo/capacitor-social-login` on device.
- Backend verifies the `id_token` against Google's OAuth2 endpoints (`oauth2.googleapis.com/tokeninfo`).
- Validates:
  - Signature and issuer (`accounts.google.com`).
  - Audience matches the authorized Google OAuth client IDs.
  - Expiration timestamp.
  - `email_verified` is strictly `true`.
- Issues a scoped Laravel Sanctum Bearer token with long expiration, revoked on logout.

### Biometric Lock
- Fingerprint / Face unlock is opted into on-device via `@capgo/capacitor-native-biometric`.
- Sanctum token is stored in the hardware-backed Android Keystore / iOS Keychain.
- If biometric authentication fails or is cancelled, the token is cleared from memory and the user re-authenticates with Google.

### Policy Gating
Every single resource operation is protected by a dedicated Laravel Policy (`JobPolicy`):
- Customers can only view, cancel, or pay for their own jobs.
- Riders can only view, update status, upload photos, or submit PINs for jobs specifically assigned to them.
- Admins possess audit-level access across all jobs, disputes, and riders.

---

## 3. Delivery PIN Protection

The 4-digit delivery PIN prevents theft and confirms physical handover.

1. **Generation**: Generated on job creation using cryptographically secure `random_int(1000, 9999)`.
2. **Encryption at Rest**: Stored using Laravel's `'delivery_pin' => 'encrypted'` attribute cast (AES-256-CBC).
3. **Information Hiding**: The PIN is strictly stripped from all rider-facing API responses, pusher payloads, and notification broadcasts. Only the owning customer (and admin) can see it.
4. **Brute-Force Lockout**:
   - Tracked by `jobs.pin_attempts`.
   - Capped at **3 failed attempts**.
   - Upon the 3rd failed attempt, the job locks and cannot be verified via API without manual administrator intervention.

---

## 4. Payment & Webhook Security

### Monetary Integrity
- All money values are strictly handled as unsigned 64-bit integer **kobo** (`amount_kobo`, `total_kobo`, `subtotal_kobo`). Floating-point currency representation is completely forbidden.

### Paystack Webhook Validation
- Paystack webhook endpoint (`POST /api/v1/webhooks/paystack`) is public but strictly guarded by HMAC SHA512 signature verification.
- Validated via `hash_hmac('sha512', $payload, $secretKey)` using timing-attack safe `hash_equals()`.
- Unsigned or invalid requests are aborted immediately with `400 Bad Request`.

### Idempotency Protection
- All incoming webhooks are logged to the `webhook_events` table by composite `event_key` (`paystack_{event}_{id/reference}`).
- Replayed webhooks are recognized and return `200 OK` with status `duplicate`, preventing duplicate job status transitions or double crediting.

### Amount Verification
- On `charge.success`, the backend verifies that `data.amount >= job.total_kobo`. Underpaid transactions fail automatically and flag for admin investigation.

---

## 5. File & Photo Privacy

Delivery photos contain sensitive information (waybill tags, receiver addresses, contact phone numbers).

1. **Private Storage**: Stored exclusively on the `private` storage disk (`storage/app/private`), which is outside the public web root.
2. **Signed Temporary URLs**: Photos can only be accessed through HMAC-signed temporary URLs with a **60-minute expiration window**.
3. **Tamper Prevention**: Any alteration to query parameters or expired timestamps immediately triggers `403 Forbidden`.

---

## 6. Rate Limiting

Sensitive public and authenticated endpoints are rate-limited at the routing layer:
- `POST /api/v1/auth/google`: 10 attempts per minute.
- `POST /api/v1/quotes`: 30 quote calculations per minute.
- Global API throttle: standard 60 requests per minute per IP.
