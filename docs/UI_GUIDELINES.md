# Pikit: UI & Design Guidelines

Last updated: 2026-11-16  
App ID: `com.raven.pikit`  
Design System Version: 1.0 (MVP)

---

## 1. Brand Identity & Color Palette

Pikit uses a **single primary brand color** grounded in Nigerian Emerald Green, paired with high-contrast neutrals designed for outdoor sunlight readability on budget Android devices.

### Primary Colors
- **Brand Primary**: `#0D7A57` (`emerald-700`) — Primary buttons, active tabs, brand accents.
- **Brand Dark**: `#064E3B` (`emerald-900`) — Headings, top navigation background.
- **Brand Surface**: `#ECFDF5` (`emerald-50`) — Selected cards, badge backgrounds, input highlights.
- **Brand Light**: `#10B981` (`emerald-500`) — Secondary accents, active indicator dots.

### Neutrals
- **Background**: `#F8FAFC` (`slate-50`) — Screen background.
- **Card / Surface**: `#FFFFFF` (`white`) — Cards, bottom sheets, modals.
- **Border**: `#E2E8F0` (`slate-200`) — Dividers, input outlines.
- **Text Primary**: `#0F172A` (`slate-900`) — Primary headings, body copy.
- **Text Secondary**: `#64748B` (`slate-500`) — Subtitles, captions, timestamps.
- **Text Muted**: `#94A3B8` (`slate-400`) — Placeholders, inactive icons.

---

## 2. Job Status Color System

All badges, progress bars, and timeline indicators MUST use these consistent status colors:

| Status | Background Token | Text / Icon Token | Meaning |
| :--- | :--- | :--- | :--- |
| `awaiting_payment` | `bg-amber-100` | `text-amber-800` | Created, waiting for checkout |
| `paid` | `bg-blue-100` | `text-blue-800` | Payment confirmed, matching rider |
| `rider_assigned` | `bg-sky-100` | `text-sky-800` | Rider dispatched to depot |
| `at_depot` | `bg-sky-100` | `text-sky-800` | Rider arrived at park/depot |
| `picked_up` | `bg-orange-100` | `text-orange-800` | Waybill verified, goods collected |
| `in_transit` | `bg-orange-100` | `text-orange-800` | Moving towards drop-off location |
| `arrived` | `bg-purple-100` | `text-purple-800` | At customer gate, PIN required |
| `delivered` | `bg-emerald-100` | `text-emerald-800` | PIN verified, handover complete |
| `completed` | `bg-emerald-100` | `text-emerald-800` | Payout finished, order closed |
| `failed_pickup` | `bg-rose-100` | `text-rose-800` | Issue at park (e.g. not arrived) |
| `failed_delivery`| `bg-rose-100` | `text-rose-800` | Customer unreachable |
| `disputed` | `bg-purple-100` | `text-purple-800` | Under review by support |
| `cancelled` | `bg-slate-100` | `text-slate-700` | Cancelled by user or expired |
| `refunded` | `bg-rose-100` | `text-rose-800` | Money refunded to customer |

---

## 3. Typography Scale

Using system default sans-serif font stack (`Inter`, `-apple-system`, `BlinkMacSystemFont`, `Segoe UI`, `Roboto`, `sans-serif`) for zero-download load times on low-end networks:

- **Hero Title**: `text-2xl font-bold leading-tight` (24px)
- **Section Heading**: `text-lg font-semibold` (18px)
- **Subheading**: `text-base font-medium` (16px)
- **Body / Input**: `text-base font-normal` (16px — prevents iOS zoom on focus)
- **Caption / Label**: `text-sm font-medium` (14px)
- **Meta / Timestamp**: `text-xs text-slate-500` (12px)

---

## 4. Spacing & Touch Targets

- **Base Grid**: 4px / 8px (`p-2`, `p-4`, `p-6`, `gap-3`, `gap-4`).
- **Minimum Touch Target**: 48x48px on all interactive elements (buttons, inputs, clickable cards, icon buttons).
- **Safe Area Insets**: Always include `pt-[env(safe-area-inset-top)]` and `pb-[env(safe-area-inset-bottom)]` for notched devices.
- **One Primary Action**: Every screen has exactly **one** primary high-emphasis button (`bg-emerald-700 text-white font-semibold py-3.5 rounded-xl shadow-sm`). Secondary actions use ghost, outline, or muted links.

---

## 5. Mandatory Screen States

Every screen in `app/src/views/` MUST implement:
1. **Loading State**: Uses `LoadingState.vue` skeleton or spinner during asynchronous network requests.
2. **Empty State**: Uses `EmptyState.vue` with an encouraging illustration/icon and a clear call-to-action button when lists are empty.
3. **Error State**: Uses `ErrorState.vue` with a retry button and human-friendly explanation.
4. **Offline State**: Uses `OfflineState.vue` or banner when device connectivity drops, allowing cached viewing where applicable.

---

## 6. WhatsApp "Get Help" Integration

- On any active job detail screen, provide a fixed floating WhatsApp support button.
- Format: `https://wa.me/2348000000000?text=Hello%20Pikit%20support,%20I%20need%20help%20with%20delivery%20#<REF>`
- Automatically includes the current job reference so customers never have to copy-paste numbers.

---

## 7. Low-End Android & Low-Data Optimization

1. **Zero External Font Downloads**: Rely on system native fonts.
2. **Iconography**: Inline SVG Heroicons; zero icon font bundles.
3. **Images**: Lazy loaded, compressed, private disk signed thumbnail URLs.
4. **Network Payloads**: Money strictly in integer kobo; lean JSON API Resources.
