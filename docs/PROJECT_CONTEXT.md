# Pikit: Project Context

Last updated: 2026-11-15
Status: **Planning.** No code written yet.

## One-liner
Pikit is a mobile app where a person tells us which depot or motor park their goods are waiting at and where they should be delivered. A rider collects them and delivers them. The sender is charged by distance and speed. (Previously called "Fast Fast".)

## Problem
People often cannot collect goods themselves when they arrive at a depot or park (no time, too far, unwell, not in town). Today they rely on informal agents, WhatsApp dispatch riders, or friends. That means no price transparency, no proof of handoff, and no accountability if goods go missing.

## Users
| Role | Who | What they do |
|---|---|---|
| Customer | Anyone whose goods are waiting at a depot | Requests pickup and delivery, pays, tracks |
| Rider | Vetted independent riders | Collects goods at the depot, delivers, gives proof |
| Admin | Jay / operations | Assigns riders, handles disputes and refunds, sees money |

## Value proposition
Pay one clear price, get your goods collected and delivered with proof at every handoff.

## Where competitors fail (research, Nov 2026)
Sources: reviews and press on Kwik, GIGGo, Sendbox, Chowdeck, Jumia Delivery.
- Tracking that does not reflect reality
- Price surprises and markups
- Slow refunds and weak support
- Address confusion and unavailable receivers
- Trust problems with independent riders
- None seen treating "collect my waybill at the park" as a core flow

## Decisions made (by Jay)
- Name: **Pikit**
- Native app, no PWA, built with **Capacitor + Vue 3 + Tailwind**
- Works on Android and iOS from one codebase
- Distribution by link: Android APK first; iOS via TestFlight later (needs an Apple Developer account); not listing on the App Store for now
- A friend's Mac is available for iOS builds
- Backend in **Laravel + MySQL**
- Payments with **Paystack**
- Login with **Google Sign-In**, built first. No SMS OTP in the MVP.
- App flow: a few intro screens on first open, then Google login, then a profile step (phone), then an optional **fingerprint** opt-in (skippable). **No password anywhere in the app.**
- App ID: **com.raven.pikit**
- Price depends on distance and speed, with other charges where relevant

## Working assumptions (change if wrong)
- Launch area: Keffi first
- Admin assigns riders manually in the MVP (no auto-matching)
- Phone number is collected after Google sign-in (profile step) but **not verified** in the MVP; the receiver's number is entered twice to catch typos
- Riders sign in with Google too, then apply; admin approves and sets their role to rider
- Fingerprint only unlocks a login token stored on the device; if it fails or the token expires, the user signs in with Google again
- Permissions (location, notifications, camera) are requested **at the moment they are needed**, not in a block after login
- App ID `com.raven.pikit` is final: changing it later means redoing Google setup and reinstalling the app
- All money stored as integer **kobo**
- Delivery confirmed by a PIN the receiver gives the rider
- Admin panel built with Laravel (Filament)
- Hosting: an always-on host with HTTPS (e.g. Railway). The home server is not used for production payments.

## MVP scope
**In:**
- One app with customer and rider roles, plus a web admin panel
- Request flow: depot, waybill number/photo, collector name, drop-off with landmark and map pin, speed option, itemized price, Paystack payment
- Rider flow: assigned jobs, status steps, photo proof
- Delivery PIN
- Push notifications plus an SMS/WhatsApp fallback
- Job history
- "Get help" button that opens WhatsApp with the job ID

**Out (later):**
- Auto-matching, live GPS tracking, in-app chat, wallet, promo codes, ratings
- Scheduling, interstate delivery, multi-stop jobs, automated rider payouts
- Public iOS distribution

## Monetization
- Customer pays one delivery fee. Pikit keeps a commission and the rider earns the rest.
- Fee = base + distance band + speed tier + size/weight + depot waiting fee.
- Later: subscriptions or credits for frequent senders, business accounts for sellers who receive stock at depots.
- Actual numbers come from the manual Keffi test, not guesses.

## Open questions (must be answered before launch)
1. Liability: what is the maximum compensation if goods are lost or damaged?
2. Commission percentage and rider pay model
3. Which depots and which drop-off areas at launch?
4. Rider vetting: ID, guarantor, trial period?
5. Cash on delivery or pickup: allowed or not? (adds fraud risk)
6. Who is allowed to release goods at the depot (waybill only, or ID or authorization)?
7. Operating hours
8. Registered business name and CAC status before taking payments at scale

## Key risks
- Rider supply and quality
- Goods liability
- Depot waiting time eating margins
- Android-only reach at first
- Building the app before validating demand (mitigation: run the manual WhatsApp pickup service in Keffi in parallel)

## Related docs
`ARCHITECTURE.md`, `DATABASE.md`, `TODO.md`
(Still to write: `API.md`, `SECURITY.md`, `UI_GUIDELINES.md`, `DEVELOPMENT_GUIDELINES.md`, `CHANGELOG.md`)
