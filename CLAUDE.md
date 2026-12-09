# Destin Rent A Car — standing rules

80 Seascape Dr, Miramar Beach, FL 32550. Booking prefix `DRC-`, agreement `RA-`.
Full spec: `destin-rent-a-car-spec.md`. Business decisions: Notion "Destin Rent A Car · Redesign & build hub" (newer than the spec where they differ). Design: Figma `KfFe8HpFEpr1L6obugOL0E`.

## Money and payments
- Stripe is the only paid service. Use `App\Domain\Payments\PaymentGateway`, never Stripe directly; `FakePaymentGateway` in tests.
- Card data never touches our server: store only the Stripe IDs, brand, last 4, expiry and funding type.
- No partial payments: pay in full at booking, plus a deposit hold at pickup. Changes are paid in full when saved. Phone bookings stay "Awaiting payment" until paid. No split cards, no pay-at-counter.
- Money is integer cents. Every Stripe create call has an idempotency key.

## Licenses, uploads and personal data
- Driver's licenses are checked by staff by hand. Every view of a license image is logged.
- Uploads are the driver's license plus the insurance card, by drag and drop or browse. All images are converted to WebP and the originals are deleted.
- Personal data is encrypted and masked to the last 4 (license number, date of birth, policy number).

## Business scope and pending values
- Florida only. No SMS at launch. Email goes over SMTP.
- Never invent prices, fees, insurance or legal terms. Every undecided value is a setting with status "Needs client approval". The violet approval texts (`<x-policy-label>`, "Not configured", "N of 27 approved") are hidden since Dec 9 at the owner's request: switch `drc.approval_labels` (env `DRC_APPROVAL_LABELS`). Keep using the component so they can come back; an unknown value just shows nothing.
- Products come from destinrentacar.com (10 incl. the pontoon boat "Bentley Grand Tourer", $499/day).
- Read settings and the 27 rules only through `App\Domain\Settings\Policy`; define them in `PolicyCatalog`. Never hard-code a rule value. Rule numbers follow Notion page G.

## Display and data rules
- Store UTC, show America/Chicago (`App\Support\LocalTime`).
- Fuel is always shown as E, 1/4, 1/2, 3/4 or F.
- From a booking, every linked record is one click away and links back.
- Sample data is fictional: Jordan A. Reyes, Sam R. Ortiz, 555 phone numbers, @example.com.

## Design
- Geist font only (self-hosted). WCAG 2.2 AA.
- Match Figma exactly. Tokens live in `resources/css/app.css` and come from Figma variables.
- Motion follows the D7 motion spec and its "Signature moments" table, using Tailwind and Alpine only, with reduced-motion fallbacks.

## How you work
- Ask me before changing any business rule.
- Staff MFA is deliberately left for Phase 14 (hardening) so test logins stay simple. Don't add it earlier.
- Test-driven: every feature starts with a failing Pest test. Tests run on MySQL (`testing` DB), never SQLite.
- Before finishing: `make lint` and `make test-all` are green.
- Domain logic in `app/Domain/*` (plain PHP), admin in `app/Filament/*`, website in `resources/views/site/*`.
- Commands: `make up` · `make fresh` · `make serve` · `make dev` · `make test` · `make browser` · `make lint`.
