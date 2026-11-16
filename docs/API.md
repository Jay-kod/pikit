# Pikit API Reference

Base URL: `https://api.pikit.ng/api/v1` (Production) / `http://localhost:8000/api/v1` (Local)  
Current Version: `v1`  
Protocol: JSON over HTTPS  
Authentication: Bearer Token (Laravel Sanctum)

---

## 1. Authentication & Common Headers

### Request Headers
```http
Accept: application/json
Content-Type: application/json
Authorization: Bearer <sanctum_token>
```

### Standard Error Response Format
All errors return JSON with HTTP status 4xx or 5xx:
```json
{
  "message": "The given data was invalid.",
  "errors": {
    "phone": [
      "The phone has already been taken."
    ]
  }
}
```

---

## 2. Reference Data (Public & Cached)

### `GET /api/v1/depots`
Returns active motor parks and depots in Keffi.

#### Response `200 OK`
```json
{
  "data": [
    {
      "id": 1,
      "name": "Keffi Central Motor Park",
      "address": "Abuja-Keffi Expressway, Keffi",
      "phone": "+2348011223344",
      "latitude": 8.847100,
      "longitude": 7.873100,
      "is_active": true
    }
  ]
}
```

---

### `GET /api/v1/options`
Returns speed tiers and package size tier rates.

#### Response `200 OK`
```json
{
  "speed_tiers": [
    {
      "id": 1,
      "name": "standard",
      "multiplier": 1.0,
      "flat_fee_kobo": 0,
      "description": "Standard delivery within 2 to 3 hours"
    },
    {
      "id": 2,
      "name": "express",
      "multiplier": 1.25,
      "flat_fee_kobo": 50000,
      "description": "Priority delivery within 60 minutes"
    }
  ],
  "size_tiers": [
    {
      "id": 1,
      "name": "small",
      "flat_fee_kobo": 0,
      "max_weight_kg": 5
    },
    {
      "id": 2,
      "name": "medium",
      "flat_fee_kobo": 50000,
      "max_weight_kg": 15
    },
    {
      "id": 3,
      "name": "large",
      "flat_fee_kobo": 100000,
      "max_weight_kg": 35
    }
  ]
}
```

---

### `POST /api/v1/quotes`
Calculates an instant, itemized price quote in integer kobo.  
**Rate limit**: 30 requests / minute.

#### Request Body
```json
{
  "depot_id": 1,
  "dropoff_lat": 8.8480,
  "dropoff_lng": 7.8750,
  "speed_tier_id": 1,
  "size_tier_id": 1
}
```

#### Response `200 OK`
```json
{
  "distance_km": 2.4,
  "subtotal_kobo": 150000,
  "total_kobo": 150000,
  "commission_kobo": 30000,
  "rider_earning_kobo": 120000,
  "lines": [
    {
      "type": "base",
      "label": "Base Pickup Fee",
      "amount_kobo": 100000
    },
    {
      "type": "distance",
      "label": "Distance Charge (2.4 km)",
      "amount_kobo": 50000
    }
  ]
}
```

---

## 3. Authentication & Profile

### `POST /api/v1/auth/google`
Verifies a Google ID token from `@capgo/capacitor-social-login`, creates or finds the user, and issues a Sanctum token.  
**Rate limit**: 10 requests / minute.

#### Request Body
```json
{
  "id_token": "eyJhbGciOiJSUzI1NiIs..."
}
```

#### Response `200 OK`
```json
{
  "token": "1|sanctum_token_string_here",
  "user": {
    "id": 1,
    "name": "Ibrahim Bello",
    "email": "ibrahim@gmail.com",
    "avatar_url": "https://lh3.googleusercontent.com/...",
    "phone": "+2348011223344",
    "role": "customer",
    "status": "active",
    "is_profile_complete": true
  }
}
```

---

### `GET /api/v1/me`
Fetches authenticated user profile.

---

### `PATCH /api/v1/me`
Completes phone number verification.

#### Request Body
```json
{
  "phone": "+2348011223344"
}
```

---

### `POST /api/v1/auth/logout`
Revokes the current access token.

---

## 4. Customer Deliveries

### `GET /api/v1/jobs`
List user's delivery requests with pagination.  
**Query Parameters**: `status` (optional), `page` (optional).

---

### `POST /api/v1/jobs`
Create a new delivery request. Generates encrypted `delivery_pin` and itemized price lines.

#### Request Body
```json
{
  "depot_id": 1,
  "waybill_number": "WB-49012",
  "goods_description": "2 cartons of footwear",
  "collector_name": "Ibrahim Bello",
  "collector_phone": "+2348011223344",
  "collector_note": "Ask for driver Danjuma at Kano line",
  "dropoff_address": "House 12, High Court Road, GRA, Keffi",
  "dropoff_landmark": "Opposite Central Mosque",
  "dropoff_lat": 8.8471,
  "dropoff_lng": 7.8731,
  "receiver_name": "Fatima Bello",
  "receiver_phone": "+2348055556666",
  "speed_tier_id": 1,
  "size_tier_id": 2
}
```

#### Response `201 Created`
```json
{
  "job": {
    "id": 42,
    "reference": "PKT-20261116-A1B2C3",
    "status": "awaiting_payment",
    "delivery_pin": "5821",
    "total_kobo": 200000,
    "created_at": "2026-11-16T20:00:00Z"
  },
  "message": "Delivery request created successfully."
}
```

---

### `GET /api/v1/jobs/{job}`
Returns full job details, real-time status timeline, assigned rider, and proof photo thumbnails.  
*Note: The 4-digit `delivery_pin` is strictly visible only to the owning customer and admin.*

---

### `POST /api/v1/jobs/{job}/cancel`
Cancels a delivery request prior to physical goods collection.

#### Request Body
```json
{
  "reason": "Changed my mind"
}
```

---

### `POST /api/v1/jobs/{job}/pay`
Initializes Paystack hosted checkout for an `awaiting_payment` delivery.

#### Response `200 OK`
```json
{
  "authorization_url": "https://checkout.paystack.com/3910abc...",
  "access_code": "3910abc",
  "reference": "PKP-20261116-XYZ123",
  "amount_kobo": 200000,
  "message": "Payment initialized successfully."
}
```

---

## 5. Rider Operations

### `POST /api/v1/rider/apply`
Submit application to become a delivery rider (requires vehicle type, guarantor, and ID document upload).

---

### `GET /api/v1/rider/profile`
Check rider verification status (`pending`, `approved`, `suspended`).

---

### `PATCH /api/v1/rider/availability`
Toggle rider online/offline status (`is_available: true|false`).

---

### `GET /api/v1/rider/jobs`
List jobs assigned to the authenticated rider.  
**Query Parameters**: `scope=active|completed`.

---

### `POST /api/v1/rider/jobs/{job}/status`
Transition job along the state machine.  
Allowed transitions:
- `at_depot`
- `picked_up` *(requires at least one waybill or goods proof photo)*
- `in_transit`
- `arrived`
- `failed_pickup` *(requires reason note)*
- `failed_delivery` *(requires reason note)*

#### Request Body
```json
{
  "status": "picked_up",
  "note": "Waybill verified and goods loaded"
}
```

---

### `POST /api/v1/rider/jobs/{job}/photos`
Upload private proof photo (`multipart/form-data`).

#### Form Fields
- `type`: `waybill` | `goods_pickup` | `delivery_proof` | `issue`
- `photo`: Image file (jpeg, png, max 10MB)

---

### `POST /api/v1/rider/jobs/{job}/verify-pin`
Verify customer 4-digit PIN upon drop-off.  
**Protection**: Locked after 3 incorrect attempts.

#### Request Body
```json
{
  "pin": "5821"
}
```

#### Response `200 OK`
Transitions job to `delivered`.

---

## 6. Push Device Tokens

### `POST /api/v1/devices`
Register or refresh FCM push token.

#### Request Body
```json
{
  "token": "fcm_token_string_here",
  "platform": "android"
}
```

---

### `DELETE /api/v1/devices`
Deregister device token on sign-out.

---

## 7. Webhooks (External)

### `POST /api/v1/webhooks/paystack`
Receives Paystack payment events.  
**Header**: `x-paystack-signature` (HMAC SHA512).  
**Idempotency**: Tracked via `webhook_events.event_key`.
