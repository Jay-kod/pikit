# Pikit: Database Design (MySQL)

Last updated: 2026-11-15
Status: **Design v1, not yet migrated.**

## Conventions
- Money is stored as **unsigned bigint kobo**. Never float or decimal.
- `id` is bigint auto-increment unless stated. `created_at` and `updated_at` on every table unless stated.
- Foreign keys are real constraints. Financial and job records are **never deleted**. They move through statuses instead.
- Enums are stored as strings and mirrored by PHP backed enums, so adding a value needs no migration.
- Laravel's standard tables (`personal_access_tokens`, `jobs`, `failed_jobs`, `notifications`, `cache`, `sessions` if needed) are assumed and not repeated here.

## Entity overview
```
users 1--1 riders
users 1--* device_tokens
users 1--* jobs (as customer)   users 1--* jobs (as rider)
depots 1--* jobs
jobs 1--* job_price_lines | job_status_history | job_photos | payments | disputes
payments 1--* refunds
jobs 1--1 rider_payouts
```

## Tables

### users
Purpose: one account table for all roles so auth is simple.
| Column | Type | Notes |
|---|---|---|
| name | string | from Google profile, editable |
| email | string | **unique**; from Google, `email_verified` must be true |
| google_id | string | **unique**; Google's stable `sub` claim (the real identity key; email can change) |
| avatar_url | string null | from Google profile |
| phone | string(20) null | **unique when present**, E.164; collected at the profile step, unverified in MVP |
| profile_completed_at | timestamp null | set when phone is provided; required before requesting a job |
| role | string | customer (default), rider, admin |
| status | string | active, suspended |
| deleted_at | timestamp null | soft delete (accounts only) |

The only app login is **Google** (`google_id`); there is no password column. The phone number is a contact detail, not a login identifier, because it is unverified.
Admin panel access uses a separate admin login (Filament) restricted to `role = admin`.
Indexes: unique(google_id), unique(email), unique(phone), index(role, status).
Note: `otp_codes` is intentionally not in the MVP. If fake accounts appear later, phone OTP is added then.

### device_tokens
Purpose: push notifications to one or more devices per user.
`user_id` FK (cascade), `token` (unique), `platform` (android, ios), `last_used_at`.

### riders
Purpose: rider-specific data and vetting, kept off `users` so customers do not carry empty columns.
`user_id` FK **unique**, `status` (pending, approved, suspended), `is_available` bool, `vehicle_type` (bike, tricycle, car), `id_document_path`, `guarantor_name`, `guarantor_phone`, `approved_at null`, `approved_by` FK users null.
Index: (status, is_available).

### depots
Purpose: the pickup points. Managed by admin so customers pick from a list, which avoids typos and bad data.
`name`, `city`, `state`, `address_text`, `landmark`, `lat null`, `lng null`, `is_active`.
Index: (city, is_active).

### Pricing configuration
Purpose: change prices in the admin panel without a deploy.
- **distance_bands**: `min_km`, `max_km`, `fee_kobo`
- **speed_tiers**: `name` (e.g. standard, express), `fee_kobo`, `sla_minutes`, `is_active`
- **size_tiers**: `name` (small, medium, large, bulky), `fee_kobo`, `description`, `is_active`
- **settings**: `key` (unique), `value`. Holds `base_fee_kobo`, `commission_percent`, `free_waiting_minutes`, `waiting_fee_per_10min_kobo`, `unpaid_job_expiry_minutes`.

### jobs
Purpose: the core record. One pickup-and-delivery request.
| Column | Type | Notes |
|---|---|---|
| reference | string(16) | **unique**, human-friendly, e.g. PKT-8K3Q2 |
| customer_id | FK users | restrict |
| rider_id | FK users null | set on assignment |
| depot_id | FK depots | restrict |
| status | string | see state machine in ARCHITECTURE.md |
| waybill_number | string null | |
| goods_description | text | |
| size_tier_id | FK | |
| speed_tier_id | FK | |
| collector_name, collector_phone | string | who the depot will release goods to |
| collector_note | string null | ID or authorization details |
| dropoff_address, dropoff_landmark | string | landmark is required |
| dropoff_lat, dropoff_lng | decimal(10,7) null | map pin |
| receiver_name, receiver_phone | string | |
| distance_km | decimal(6,2) | calculated server-side |
| subtotal_kobo, total_kobo | bigint | total = sum of price lines |
| commission_kobo, rider_earning_kobo | bigint | fixed when the job is paid, so later setting changes never alter old jobs |
| delivery_pin | string (encrypted cast) | **encrypted, not hashed**, so the customer can view it again in the app |
| pin_attempts | tinyint | capped; lock after too many wrong tries |
| delivered_at, cancelled_at | timestamp null | |
| cancel_reason, failure_reason | string null | |

Indexes: unique(reference), index(status), index(customer_id, created_at), index(rider_id, status), index(depot_id, status).
No soft delete. Jobs are a financial record.

### job_price_lines
Purpose: an auditable itemized price (base, distance, speed, size, waiting). It is what the customer sees before paying and what resolves price disputes.
`job_id` FK (cascade), `type` (base, distance, speed, size, waiting, discount), `label`, `amount_kobo`.

### job_status_history
Purpose: the audit trail and the timestamps for the customer timeline. Every status change writes a row.
`job_id` FK (cascade), `from_status null`, `to_status`, `actor_id` FK users null (null means system), `note null`, `created_at`.
Index: (job_id, created_at).

### job_photos
Purpose: proof at each handoff, which is the trust feature competitors lack.
`job_id` FK (cascade), `type` (waybill, goods_pickup, delivery_proof, issue), `path` (private disk), `taken_by` FK users, `created_at`.

### payments
Purpose: every Paystack attempt for a job. A job can have more than one (failed, then retried).
`job_id` FK, `user_id` FK, `provider` (default paystack), `reference` (**unique**), `amount_kobo`, `currency` (NGN), `status` (initialized, success, failed, abandoned, refunded), `channel null`, `paid_at null`.
Index: (job_id, status).
Rule: the amount is **always taken from the server-side job total**, never from the app.

### webhook_events
Purpose: idempotency and debugging. Paystack can send the same event more than once, and we must process each only once.
`provider`, `event_key` (e.g. event name + reference), `payload` json, `processed_at null`. **Unique(provider, event_key).**

### refunds
Purpose: track refunds as their own records, not as edits to payments.
`payment_id` FK, `job_id` FK, `amount_kobo`, `reason`, `status` (pending, processed, failed), `provider_reference null`, `created_by` FK users.

### rider_payouts
Purpose: manual payouts in the MVP, with a record of what was paid and when.
`rider_id` FK users, `job_id` FK **unique** (one payout per job), `amount_kobo`, `status` (pending, paid), `paid_at null`, `paid_by` FK users null, `note null`.
Index: (rider_id, status).

### disputes
Purpose: a structured place for problems instead of WhatsApp threads.
`job_id` FK, `opened_by` FK users, `reason` text, `status` (open, resolved), `resolution_note null`, `resolved_by` FK users null, `resolved_at null`.
Index: (status, created_at).

### saved_places (phase 4, retention)
Purpose: one-tap rebooking. `user_id` FK (cascade), `label`, `address`, `landmark`, `lat`, `lng`.

## Integrity rules enforced in code (not just the database)
- A job's status changes **only** through the state-machine action classes. No direct `update(['status' => ...])` anywhere.
- `commission_kobo` and `rider_earning_kobo` are written once, at payment confirmation.
- Photos are served through short-lived signed URLs only.

## Open schema questions
- Do we need a `vehicles` table, or is `vehicle_type` enough for the MVP? (Assumed enough.)
- Multiple depots per city with different opening hours? (Not modeled yet.)
