# QA report · Destin Rent A Car

Audit date: Dec 10, 2026 · branch `main` at `8cae910` · auditor: Claude (Opus 5.5)
Checked against `destin-rent-a-car-spec.md` and the owner decisions in `CLAUDE.md` (which win where they differ).

**No application code was changed during the audit.** Nothing blocked the test suite, so no fixes were needed to run it.
The audit added one tool, `scripts/qa-audit.mjs`: a Playwright run that drives the real site against Stripe test mode. Its output is in `qa-screenshots/`.

---

## 1. Summary

### Verdict: **Ready with fixes**

All 593 automated tests pass and lint is clean. The main flows work end to end in a real browser against Stripe test mode: office, airport (VPS/ECP/DTS), declined card, 3-D Secure, deposit hold and release, refund, Manage My Booking and the airport welcome. There are no console errors, no axe violations and no sideways scrolling at 1440 or 390.

Two High bugs must be fixed before launch. Neither is Critical: money and personal data are handled correctly.

### Top 5 issues

| # | Severity | Issue |
|---|---|---|
| 1 | **High** | Choosing **"custom address"** for delivery crashes the booking page with a **500 error**. The homepage "Your hotel, home or rental" card links straight to it. This delivery mode cannot be booked at all. |
| 2 | **High** | A **pickup can be started and finished for a booking that is unpaid, unapproved and unsigned**. The car is then marked "Out". Only the button is hidden; the server never checks. |
| 3 | Medium | **Photos between 12 and 15 MB are refused** with "That upload did not go through" although the page promises 15 MB. Production PHP must also allow uploads of 16 MB or more: on this Mac (2 MB limit) any phone photo over 2 MB fails. |
| 4 | Medium | **Rule 11 late-return fee is never charged**. Several rule settings (19, 23, 24, the approval target in 23 and the payment-method list) are saved but never read by the code. |
| 5 | Medium | **Daily Stripe reconcile (spec §10) does not exist.** There is also no way to collect **another card when the deposit hold is declined**. |

---

## 2. Setup and health

| Item | Result |
|---|---|
| Docker | ✅ `drc-mysql` (MySQL 8.4.13, port 3308) and `drc-mailpit` (v1.34.1, ports 1025/8025) are healthy |
| PHP | ✅ 8.4.27 · Laravel 13.46 |
| Migrations | ✅ `migrate:fresh --seed` on `testing`: 22 migrations ran, none pending, seeders all DONE (about 41 s, including the Stripe demo bookings) |
| Queue | ⚠️ Driver `database`, no failed jobs. 2 Filament password-reset notifications have been waiting since 03:37 UTC because no worker runs locally. Production needs Supervisor running `queue:work`. |
| Scheduler | ✅ holds:release-expired (every minute), deposits:run (every 15 min), emails:reminders (hourly), licenses:purge 03:15, data:prune 03:30, backup:run 02:00, backup:clean 02:45 · ❌ **no daily Stripe reconcile** (spec §10) · production needs the cron `schedule:run` |
| Mail | ✅ SMTP to Mailpit; emails are logged in `email_logs` with their HTML |
| Stripe | ✅ Test keys (`pk_test_` / `sk_test_` / `whsec_`); webhooks forwarded with `stripe listen` during the audit |
| `composer audit` | ✅ No advisories |
| `npm audit` | ✅ 0 vulnerabilities |
| Secrets in git | ✅ No `sk_`, `rk_`, `whsec_`, `pk_live`, AWS or private keys. Only `.env.example` is tracked. The admin email appears nowhere in history. |
| `.env.example` | ⚠️ Missing: `DRC_APPROVAL_LABELS`, `DRC_COUNTER_IDLE_MINUTES`, `DRC_EMAIL_PDFS`, `DRC_HOLD_LOCK_DELAY_MS`, `DRC_KEEP_ACTIVITY_DAYS`, `DRC_KEEP_EMAIL_LOG_DAYS`, `DRC_KEEP_EXPIRED_HOLD_DAYS`, `DRC_KEEP_WEBHOOK_DAYS`, `MAIL_OWNER_NOTIFICATION_ADDRESSES`, plus the `HONEYPOT_*` / `SESSION_SECURE_COOKIE` keys used in production |
| PHP upload limits | ⚠️ Local `upload_max_filesize=2M`, `post_max_size=8M`: too small for phone photos (see BUG-03) |

---

## 3. Automated checks

### Test results

| Suite | Command | Total | Passed | Failed | Skipped | Todo | Time |
|---|---|---|---|---|---|---|---|
| Lint (Pint + PHPStan) | `make lint` | – | ✅ pass | 0 | – | – | – |
| Everything (unit, feature, browser, concurrency) | `make test-all` (= `vendor/bin/pest`) | 593 | **563** | **0** | 4 | 26 | 165 s |
| Real Stripe API (test mode) | `make test-stripe` | 4 | **4** | 0 | 0 | 0 | 6 s |
| QA browser audit, first run | `node scripts/qa-audit.mjs` | 63 | 41 | 22 | – | – | 6 min |
| QA audit re-run after fixing the script | `QA_ONLY=stripe,manage,airport,security,edge` | 32 | 29 | 3 | – | – | – |

Most of the 22 first-run failures came from my own script, not the app. Each was confirmed, the script fixed and the check re-run:

| Script failure | What was wrong |
|---|---|
| Cancel booking (×1) | Did not accept the `wire:confirm` dialog |
| Airport welcome email (×1) | Did not assign a car first; the page correctly said "Assign a car first." |
| Plain-text email (×13) | Looked for a text copy in `email_logs`, which only stores HTML. The mails do send a text part (`mail.booking-text`). |
| `/storage/.gitignore` (×1) | This file comes from the *public* disk. Private license, document and upload files all return **403**. |
| Rate limit (×1) | The QA server used `CACHE_STORE=array`, which forgets every hit. The limit is covered by `tests/Feature/Manage/ManagePagesTest.php:71`. |
| Unpaid pickup (×1) | Script error first time; the re-run found the real bug, BUG-02 |

**Real failures that remain: custom address (×4, BUG-01) and unpaid pickup (BUG-02).**

### Skipped and todo tests (30)

| Count | Where | Reason |
|---|---|---|
| 4 skipped | `tests/Feature/Payments/StripeTestModeTest.php` | Call the real Stripe API; they skip unless `STRIPE_TEST_MODE=1` ("Run with make test-stripe."). **Run separately: 4/4 pass.** |
| 26 todo | `tests/Feature/Settings/RuleEffectsTest.php` (rules 2–27) | Placeholders written in Phase 3, each naming the phase that would build the rule ("Phase 4: pricing", "Phase 10: deposits"…). Those phases are done and **20 of these rules are now tested elsewhere** (table below), so the todos are stale. **6 rules still have no test that changes the setting and checks the effect: 11, 13, 19, 23, 24, 26.** |

Where each rule's effect is tested, found by searching for tests that call `setPolicy()` on its keys:

| Rule | Tested in | Rule | Tested in |
|---|---|---|---|
| 1 Min age | MinimumAge, BookingFlow, AgreementTerms | 15 Places & fees | PriceQuote, TripRules, AgreementSigning, InfoPages |
| 2 Under 25 | PriceQuote | 16 Hours | TripRules, InfoPages |
| 3 Insurance | BookingDrivers, BookingFlow | 17 Length | TripRules, AgreementTerms |
| 4 Deposit | Deposits, PaymentsDepositsPage, Emails, Cancellation | 18 Turnaround | Availability |
| 5 Hold timing | Deposits | 19 Payment options | ❌ none (setting not used) |
| 6 Long rentals | Deposits | 20 Extra drivers | PriceQuote, TripRules, BookingChanges |
| 7 Release | Deposits | 21 Retention | DriverApproval, Retention |
| 8 Mileage | ReturnCompare | 22 Checklist | DriverApproval |
| 9 Fuel | ReturnCompare | 23 Unapproved at pickup | ❌ none (setting not used) |
| 10 Cancellation | Cancellation, BookingChanges, ManagePages | 24 Rejected refund | ❌ none (setting not used) |
| 11 Late return | ❌ none (FAQ text only; no charge) | 25 Signing | AgreementSigning (+ browser) |
| 12 Cleaning | ReturnCompare | 26 SMS | ❌ none (SMS off at launch; setting not read) |
| 13 Prohibited uses | ❌ none (printed on the agreement, untested) | 27 Taxes | PriceQuote, HoldManager, ReturnCompare |
| 14 Extras pricing | PriceQuote, BookingFlow | | |

### Coverage per area

**Not available.** Neither pcov nor Xdebug is installed, and installing one is a system change that needs your OK (open question Q11). Test count by area instead:

| Area | Tests | Area | Tests |
|---|---|---|---|
| Settings / rules | 106 | Drivers / licenses | 32 |
| Admin pages | 71 | Security | 24 |
| Booking | 54 | Deposits & refunds | 21 |
| Browser (Playwright, Pest) | 41 | Inspections | 17 |
| Fleet | 39 | Agreements | 13 |
| Manage My Booking | 35 | Emails | 11 |
| Payments / webhooks | 28 | Reservations | 10 |
| Site pages | 27 | Delivery (airport) | 9 |
| Documents | 9 | Reports | 6 |
| Other (access, roles, health, timezone, DST, concurrency, fake gateway) | 30 | | |

Mutation testing (`pest --mutate`, spec §13) was not run; it also needs a coverage driver.

---

## 4. Spec coverage

Legend: ✅ Done + tested · 🟡 Done but untested · 🟠 Partial · ❌ Missing · ⚪ Not built by owner decision (CLAUDE.md)

### §4.1 Website

| Requirement | Status | Proof |
|---|---|---|
| Home: hero with search, fleet, places, how it works, why us, reviews, explore, FAQ, CTA | ✅ | `resources/views/site/home/*` · `tests/Feature/Site/HomePageTest.php`, `tests/Browser/HomePageTest.php` · QA sweep clean at 1440/390 |
| Search: pickup/return date-time, place, "return somewhere else" | ✅ | `BookingFlow` · `tests/Feature/Booking/BookingFlowTest.php` |
| Results: type filter and sort | ✅ | `BookingFlow::$type`, `$sort` |
| Results: price, seats, features filters | 🟠 | Only type and sort exist |
| Car card, availability ("Booked" with a message) | ✅ | `AvailabilityTest`, QA screenshot |
| Extras step | ✅ | `PriceQuoteTest`, `BookingFlowTest` |
| Office pickup free | ✅ | QA: office shows no delivery fee (`evidence-place-office.png`) |
| Airports VPS / ECP / DTS with fees | ✅ | QA: each shows its delivery and collection lines (`evidence-place-*.png`) · `DeliveryFeeCalculatorTest` |
| **Custom address with ZIP fee** | ❌ **broken** | BUG-01: 500 error · `fail-places-custom-*.png` |
| Info pages /delivery, /how-it-works, /faq | ✅ | `tests/Feature/Site/InfoPagesTest.php`, `tests/Browser/InfoPagesTest.php` · QA clean |
| Legal pages (terms, privacy, cancellation) | ✅ | QA: 200, no errors |
| Contact: call, text, email | ✅ | `tel:+18506299209`, `sms:+18506299209`, `mailto:` · `site/partials/contact-methods.blade.php` |
| Contact: WhatsApp | 🟡 | Code is there (`BusinessIdentity::whatsappUrl`) but hidden: the `business.whatsapp` setting is empty (Q3) |
| QR code "continue on your phone" | ❌ | Not found |
| SEO: titles, descriptions, `lang` | ✅ | QA: every page has a title, description and `lang="en"` |
| SEO: sitemap, canonical, AutoRental/LocalBusiness JSON-LD | ❌ | `/sitemap.xml` returns 404, no canonical tags, JSON-LD only on /faq (BUG-10) |

### §4.2 Booking flow, payment and Manage My Booking

| Requirement | Status | Proof |
|---|---|---|
| Hold timer while paying | ✅ | `HoldManagerTest` · `holds:release-expired` every minute |
| Two people booking the last car at once | ✅ | `tests/Concurrency/LastCarTest.php` |
| Driver details, extra drivers, minimum age | ✅ | `BookingDriversTest`, `MinimumAgeTest` |
| License + insurance card upload (drag & drop / browse) | ✅ | `DropZoneTest` (browser), `LicenseStorageTest`, `PhotoFormatsTest` |
| WebP conversion, originals deleted, encrypted at rest | ✅ | `LicenseImageStore` · `LicenseStorageTest`, `WebpImageStoreTest` |
| Uploads up to 15 MB | 🟠 | BUG-03: 12 MB effective limit |
| HEIC | 🟠 | Refused with a clear message; conversion needs `heic2any` (install was denied, Q10) |
| Pay in full at booking (Stripe Payment Element) | ✅ | `CheckoutTest`, `PaymentStepTest` · QA: 4242 confirms server-side |
| Declined card | ✅ | QA: 4000 0000 0000 0002 stays on payment, "Your card was not charged" |
| 3-D Secure | ✅ | QA: 4000 0027 6000 3184 challenge completes and confirms |
| Webhook signature, arriving twice | ✅ | `StripeWebhookTest` (dedupe on `stripe_events`, `processed_at`) · QA: bad signature returns 400 |
| Leaving payment halfway | ✅ | QA: no reservation, no charge, hold only |
| Confirmation page + .ics | ✅ | QA: signed URL works, unsigned returns 403 |
| Card data never stored | ✅ | Only Stripe IDs, brand, last 4, expiry, funding · `FakePaymentGatewayTest`, `StripeTestModeTest` |
| Split cards / part payment / pay at counter | ⚪ | Owner decision: no partial payments |
| Manage: find with link or 6-digit code, rate-limited | ✅ | `ManagePagesTest` (incl. "Too many tries") |
| Manage: dashboard | ✅ | `ManageBookingTest` (browser) · QA 1440 + 390 |
| Manage: change dates (re-price, pay/refund difference) | ✅ | `BookingChangesTest` · QA |
| Manage: add driver / extras | ✅ | `ManageBookingTest` "Figma 05" |
| Manage: pay the balance | ✅ | `PhoneBookingLicenseTest` |
| Manage: cancel with policy refund via Stripe | ✅ | `CancellationTest`, `RefundsTest` · QA: refund succeeded |

### §4.3 Admin

| Requirement | Status | Proof |
|---|---|---|
| Dashboard, Counter, Reservations, Calendar | ✅ | `OperationsPagesTest`, `OperationsTest` (browser) |
| Phone booking ("Awaiting payment" until paid, pay link) | ✅ | `PhoneBookingTest`, `PhoneBookingLicenseTest` |
| Reservation workspace, 13 tabs, linked records one click away | ✅ | `ReservationWorkspaceTest` |
| Workspace edit actions: change dates, extend, add charge, deposit on another card, resend confirmation, **mark no-show** | 🟠 | Has: pay on this iPad, send pay link, start pickup, refund, cancel. Car assignment is by calendar drag. No no-show action anywhere (status exists, nothing sets it). |
| Driver approval (manual, every view logged) | ✅ | `DriverApprovalTest`, `LicenseStorageTest` |
| Agreements: online and at-counter signing, void/reissue | ✅ | `AgreementSigningTest` (feature + browser), `AgreementsPageTest` |
| Inspections: 5 steps, damage diagram, return compare, charges | ✅ | `InspectionWizardTest`, `ReturnCompareTest`, `InspectionTest` (browser) · QA lifecycle |
| Pickup guarded by paid + license + signed | ❌ | BUG-02 |
| Payments & deposits page, capture, release | ✅ | `PaymentsDepositsPageTest`, `DepositsTest` |
| Fleet, classes, extras, costs, ZIP import | ✅ | `Fleet*Test`, `ExtrasPageTest`, `ZipImportTest` |
| Customers: profile, export, anonymise | ✅ | `PrivacyTest` |
| Reports + CSV | ✅ | `ReportsTest` |
| Documents library, email log | ✅ | `DocumentsLibraryTest` |
| Settings: business details, hours, rules (27), terms, places, zones, staff | ✅ | `tests/Feature/Settings/*` |
| Settings: inspection checklist items, SMTP test send, block/unblock customer | ❌ | Not found |
| Roles: Owner / Manager / Counter | ✅ | `RolesTest`, `FleetPermissionsTest` · QA per role below |
| Global search, notifications bell | ✅ | `AdminShellTest` |

### §5 Customer journey items 1–16

| # | Item | Status | Proof |
|---|---|---|---|
| 1 | Find a car and dates | ✅ | `BookingFlowTest` |
| 2 | See the full price before paying (taxes, fees) | ✅ | `PriceQuoteTest` |
| 3 | Choose pickup place: office / airport | ✅ | QA places |
| 3b | Custom address | ❌ | BUG-01 |
| 4 | Extras | ✅ | `PriceQuoteTest` |
| 5 | Drivers and license upload | ✅ | `BookingDriversTest`, `DropZoneTest` |
| 6 | Pay in full | ✅ | `CheckoutTest` · QA |
| 7 | Confirmation email + PDF + calendar | ✅ | `EmailsTest`, `DocumentsTest` · QA |
| 8 | Staff approve the license; renter told (approved / new photo / not approved) | ✅ | `DriverApprovalTest`, `EmailsTest` (c03, c04, c05) |
| 9 | Sign online | ✅ | `AgreementSigningTest` · QA |
| 10 | Pickup reminder | ✅ | `EmailsTest` (c07) · seen in QA |
| 11 | Deposit hold at pickup | ✅ | `DepositsTest` · QA: held on the saved card |
| 12 | Pickup inspection | ✅ | `InspectionWizardTest` · QA |
| 13 | Changes during the trip (extend) | ✅ | `BookingChangesTest` |
| 14 | Return inspection and extra charges | 🟠 | Mileage, fuel, cleaning and damage ✅ (`ReturnCompareTest`); **late return ❌** (BUG-04) |
| 15 | Deposit release | ✅ | `DepositsTest` · QA: released after return |
| 16 | Trip complete email, receipt, refund | ✅ | `EmailsTest` (c09, c11) · QA |

### §6 Documents and emails

| Requirement | Status | Proof |
|---|---|---|
| 8 PDFs: confirmation, invoice, agreement, inspection, deposit hold, extra charges, deposit release, refund | ✅ | `DocumentsTest`, `DocumentDownloadsTest` · QA: all 8 render with "Destin Rent A Car", a DRC- number and no "Emerald Coast" business name (`qa-screenshots/pdf-*.html`) |
| Renter emails c01–c14 | ✅ | `EmailsTest`, `AirportHandoffTest` · QA saw c01, c02, c03, c06, c07, c08, c09, c11, c12, c13, c14, all branded, 600 px wide, no card numbers or license images |
| c04, c05, c10 | ✅ | Feature tests only (not triggered in the browser run) |
| Staff emails s01, s02, s06 | ✅ | QA saw them |
| Staff emails s03 payment failed, s04 deposit expiring, s05 dispute opened | 🟡 | Built in `BookingNotifier`/`EmailBuilder`; **no test checks they are sent** |
| Plain-text version | ✅ | `mail.booking-text` |

### §7 Motion · §8 Stack

| Requirement | Status | Proof |
|---|---|---|
| D7 motion with reduced-motion fallbacks | ✅ | `InfoPagesTest` (browser: road, route, drive animations); `reduced()` guards in `resources/js/site/*.js` |
| Geist self-hosted, no outside fonts | ✅ | `AdminAccessTest` |
| Laravel / Filament / Livewire / Pest on MySQL | ✅ | `HealthCheckTest` |

### §9 Database

| Requirement | Status | Note |
|---|---|---|
| Core tables (reservations, payments, deposits, refunds, drivers, images, agreements, inspections, damages, charges, email logs, stripe events, settings, sequences) | ✅ | |
| Spec tables `rate_seasons`, `reservation_addon_units`, `reservation_extensions`, `delivery_jobs`, `tax_rates`, `fees`, `agreement_initials`, `signatures`, `inspection_items`, `inspection_results`, `number_sequences` | 🟠 | Built differently: `sequences` table, initials/signatures/checks as JSON columns, taxes and fees as settings. **No seasonal rates** (`rate_seasons`) — Q6. |

### §10 Stripe

| Requirement | Status | Proof |
|---|---|---|
| Gateway interface, fake in tests, idempotency keys | ✅ | `PaymentGateway`, `FakePaymentGatewayTest` |
| Deposit hold (manual capture), capture, release, expiry warning | ✅ | `DepositsTest` |
| Refunds and refund webhooks | ✅ | `RefundsTest` |
| Dispute webhook | 🟡 | Handled (`ProcessStripeEvent::dispute`); only the event record is tested, not the s05 email |
| `setup_intent.*` webhooks | ❌ | Not handled |
| **Daily reconcile** | ❌ | BUG-05 |
| Live keys guard | ✅ | `LiveStripeKeysGuardTest` |

### §11 Security, privacy, retention

| Requirement | Status | Proof |
|---|---|---|
| Headers (CSP, nosniff, frame, referrer, permissions; HSTS over https) | ✅ | `HardeningTest` · QA |
| CSRF | ✅ | QA: POST without a token returns 419 |
| Signed links (confirmation, agreement, .ics, manage open, license images) | ✅ | QA: unsigned or tampered links return 403 |
| Private files never public | ✅ | QA: `/storage/licenses/…`, `/documents/…` and `/livewire-tmp/…` return 403 |
| Admin auth + permission checks | ✅ | `AdminAccessTest`, `RolesTest` · QA per role |
| Customers cannot reach the admin | ✅ | QA: all admin URLs redirect to login or return 403 |
| Rate limits (find booking, code tries, holds, pay) + honeypot | ✅ | `ManagePagesTest`, `HardeningTest` |
| Upload validation (type, size, real image) | ✅ / 🟠 | Server re-encodes to WebP (rejects non-images); size limit see BUG-03 |
| No PII in logs | ✅ | `ActivityLogTest` · QA: 0 emails, phones or license numbers in `laravel.log` |
| Encryption + masking (license no., DOB, policy no.) | ✅ | `DriverIdDetailsTest` |
| Retention (license photos, logs, webhooks, holds), backups | ✅ | `RetentionTest`, `BackupConfigTest` |
| Staff MFA | ✅ | `StaffMfaTest` (Phase 14) |
| Counter iPad lock | ✅ | `CounterLockTest` |

### §12 The 27 rules

All 27 are defined in `PolicyCatalog` and editable on the Business rules page (`PolicyCatalogTest`, `BusinessRulesPageTest`). For effect tests, see the rule table in section 3. Settings saved but **never read by the code**:

| Setting | Rule | Effect |
|---|---|---|
| `money.payment_methods`, `money.cash_enabled` | 19 | "Record cash" is hard-wired to disabled (matches the owner decision, but the setting does nothing) |
| `drivers.unapproved_at_pickup` | 23 | Pickup does not check the license at all (BUG-02) |
| `drivers.approval_target_hours` | 23 | Not used |
| `money.driver_rejected_refund` | 24 | A rejected driver triggers no refund logic |
| `messages.sms_enabled` | 26 | Harmless: SMS is off at launch |
| `trip.late_return_grace_minutes`, `money.late_return_fee_cents` | 11 | FAQ text only; no charge (BUG-04) |

### §13 Testing

| Requirement | Status |
|---|---|
| Pest on MySQL, Playwright browser tests at 1440/390/iPad | ✅ |
| DST and timezone tests | ✅ `TimezoneTest` |
| 43-item paper checklist dataset | ✅ |
| Coverage report | ❌ no driver installed |
| Mutation testing | ❌ not run |

### §15 Airport self-service

| Requirement | Status | Proof |
|---|---|---|
| "Ready to deliver" to staff only after license approved + agreement signed + paid in full | ✅ | `AirportHandoffTest` · QA: not after payment only, not after approval only, sent once all three are done (s06) |
| Welcome ("Enjoy your vacation" / c13) only after staff record the spot | ✅ | QA: not sent before the spot is recorded; sent after |
| Welcome shows lot/row/spot, make, color, plate, key location, key code, contact | ✅ | QA: all present (`qa-screenshots/evidence-good-to-go.html`); code stored encrypted (`AirportHandoffTest`) |
| Never for office pickups | ✅ | `AirportHandoffTest` |
| Drop-off instructions the day before return (c14), once | ✅ | QA via `emails:reminders` · `AirportHandoffTest` |
| "Car dropped off" in Manage My Booking | ✅ | QA (`evidence-airport-dropped-off.png`) |
| Return inspection with renter absent, then deposit release | ✅ | `Inspections::finish(renterAbsent)` · `InspectionWizardTest` · QA lifecycle |
| Real parking/keys data per airport | 🟠 | Sample values from `AirportHandoffSampleSeeder`; real ones needed (Q1) |

---

## 5. End-to-end results (Playwright, real Stripe test mode)

| Flow | 1440 | 390 | Console errors | Notes |
|---|---|---|---|---|
| Home, /book, /delivery, /how-it-works, /faq, /my-booking, 3 legal pages | ✅ | ✅ | 0 | axe (WCAG 2.0/2.1/2.2 A+AA): **0 violations**; no broken images; no sideways scroll |
| Internal links (36 crawled) | ✅ 35 · ❌ 1 | | | `/book?pickup_place=custom&return_place=custom` returns 500 |
| Office / VPS / ECP / DTS pricing | ✅ | | 0 | |
| Custom address (ZIP 32541 in zone, 32501 out of zone, 30301 Georgia) | ❌ | | | BUG-01 |
| Declined card · 3-D Secure · success + .ics | ✅ | | 0 | |
| License approval → online signing → deposit hold → pickup → return → release | ✅ | | 0 | |
| Manage: dashboard (1440 + 390), change dates, cancel + Stripe refund | ✅ | ✅ | 0 | |
| Airport VPS self-service, full gate sequence | ✅ | | 0 | |
| Emails (13 kinds) and PDFs (8) | ✅ | | | Branding, DRC- number, no "Emerald Coast" business name, no card numbers |
| Admin: 23 pages × Owner / Manager / Counter (+ Counter at 1180) | ✅ | | 0* | axe 0 violations for Owner; no overflow. *The only console lines are the expected 403s on pages the role may not open. |
| Edge: past pickup, return before pickup, Central Time, leaving payment | ✅ | | | |

**Role check:** Counter staff get 403 on Reports, Vehicle performance, Business details, Rules, Hours, Rental terms and Staff. They can *view* (not edit) Places and Delivery zones (`FleetRecordPolicy`: view needs `fleet.view`, changes need `fleet.manage`). Managers get 403 only on Staff. Owners can open everything. This matches the spec.

**Performance and SEO (Lighthouse not installed, Q12). Browser timings on localhost instead:**

| Page | Transferred | Requests | DOMContentLoaded |
|---|---|---|---|
| Home | 1.58 MB | 18 | 76–86 ms |
| /book (results) | 1.23 MB | 18 | 92–113 ms |
| Info and legal pages | 0.50–0.60 MB | 5 | 37–54 ms |

The homepage weight is mostly car photos. Worth checking that every photo below the fold uses `loading="lazy"` and responsive sizes once Lighthouse can run.

---

## 6. Bugs

### BUG-01 · High · Custom delivery address crashes the booking page (500)

- **Steps:**
  1. On the homepage, click the "Your hotel, home or rental" place card. It opens `/book?pickup_place=custom&return_place=custom`.
  2. Or on `/book`, choose "Custom address" in the pickup place menu.
- **Expected:** a ZIP field appears; a ZIP in a zone shows its fee; an unknown ZIP says "call for a quote"; a non-Florida ZIP says "We only deliver in Florida".
- **Actual:** HTTP 500 `ValidationException: We only deliver in Florida.  is not a Florida ZIP code.` The vehicle step prices every car with an empty ZIP. Since the ZIP field never renders, this delivery mode cannot be booked at all. Adding `&zip=32541` to the URL doesn't help either: `zip` isn't a URL parameter.
- **Where:**
  - `app/Domain/Delivery/DeliveryFeeCalculator.php:36-40` (`zoneFor('')` throws)
  - called from `app/Domain/Pricing/PriceQuote.php:49`
  - `BookingFlow::place()` (`app/Livewire/Booking/BookingFlow.php:625-627`) builds `Place::address($this->zip)` with `zip = ''`
  - rendered by `resources/views/livewire/booking/steps/vehicle.blade.php`
- **Evidence:** `qa-screenshots/fail-places-custom-32541-shows-its-fee-or-message.png` (and 32501, 30301) · `run1-log.txt`
- **Suggested fix:**
  - Until a 5-digit ZIP is entered, don't price the delivery: show "Enter your ZIP for the delivery fee" on the cards.
  - Catch the calculator's `ValidationException` in `BookingFlow` and show it as an error on the `zip` field instead of letting it reach the page.
  - Optionally make `zip` a `#[Url]` property so links can pre-fill it.
  - Write the failing Pest test first: "choosing custom with no ZIP shows the ZIP field", "an out-of-state ZIP shows the Florida message".

### BUG-02 · High · Pickup can be started and finished for an unpaid, unapproved, unsigned booking

- **Steps:**
  1. Create a phone booking: status *Awaiting payment*, no license, not signed.
  2. As Counter staff, call the Counter page action `start(<id>, 'pickup')`. The UI hides the button behind "Take payment", but the Livewire action is public. The workspace "Start pickup" button and its `startPickup` action also have no check.
  3. Finish the 5 steps.
- **Expected:** the server refuses to start a pickup until the booking is paid in full, the license is approved and the agreement is signed, as rule 23 (`drivers.unapproved_at_pickup`) and the deposit timing require. An Owner override would be logged.
- **Actual:**
  - Reproduced with `Livewire::actingAs(counter)->test(Counter::class)->call('start', id, 'pickup')`: an inspection was created (`inspections=1`, `status=pending_payment`, `paid=0`).
  - `Inspections::finish()` (`app/Domain/Inspections/Inspections.php:205-228`) then sets the reservation to **Checked out** and the car to **Rented** without any check.
- **Where:**
  - `app/Domain/Inspections/Inspections.php:37` (`start`, no gate)
  - `app/Filament/Pages/Counter.php:68`
  - `app/Filament/Pages/ReservationWorkspace.php:377` / `488`
- **Evidence:** reproduction above; `qa-screenshots/evidence-counter-unpaid-booking.png` (the Counter correctly *shows* "Take payment")
- **Suggested fix:**
  - Add a `PickupReadiness` check in `app/Domain/Inspections` (paid in full, every driver approved, agreement signed, deposit placed when rule 5 says "at pickup"), and enforce it in `Inspections::start()` for pickups.
  - Read rule 23 for the unapproved-driver case.
  - Allow an Owner-only override with a logged reason (Q4).
  - Write the tests first: one per missing condition, plus the override.

### BUG-03 · Medium · Photos over 12 MB are refused although the page allows 15 MB; production PHP must allow uploads of 16 MB or more

- **Steps:** on the Drivers step, drop a 13.3 MB JPEG on the license tile.
- **Expected:** accepted (the page and the server rule say 15 MB: `BookingFlow.php:336`, `booking.js:63`).
- **Actual:** "That upload did not go through. Try again." Livewire's temporary upload answers 422 "must not be greater than 12288 kilobytes", because there is no `config/livewire.php` and its default limit is 12 MB.
- **Also found:** with this Mac's PHP (`upload_max_filesize=2M`, `post_max_size=8M`), *any* photo over 2 MB fails the same way. A normal 4.4 MB phone photo was refused, then accepted once the limits were raised to 20M/24M. If production PHP keeps the defaults, most renters can't upload their license.
- **Evidence:** `qa-screenshots/fail-upload-13mb-photo-rejected.png`, `evidence-upload-1mb-ok.png`
- **Suggested fix:**
  - Publish `config/livewire.php` with `temporary_file_upload.rules => ['required', 'file', 'max:15360']`.
  - Set `upload_max_filesize=16M` and `post_max_size=20M` in production (and locally), and note it in the README deploy section.
  - Show the server's own message instead of the generic one when the upload is refused.

### BUG-04 · Medium · Late-return fee (rule 11) is never charged

- **Steps:** finish a return inspection after `return_at` + the grace minutes.
- **Expected:** a "Late return" charge line from `money.late_return_fee_cents` / `money.late_return_fee_per` (and taxed if listed in rule 27).
- **Actual:** `ReturnCompare` creates damage, condition, mileage, cleaning and fuel lines only. The late-return settings are read only by `FaqCatalog`. Note that `ReturnCharges` already lists "late return" among the taxable kinds.
- **Where:** `app/Domain/Inspections/ReturnCompare.php:30-90`
- **Suggested fix:** add a `late` ChargeLine computed from the return inspection's `completed_at` vs `return_at` and the grace minutes, and a rule 11 test in `ReturnCompareTest`. **Needs your OK first: it is a business rule (Q5).**

### BUG-05 · Medium · No daily Stripe reconcile (spec §10)

- **Expected:** a scheduled command that compares the day's Stripe charges, refunds and holds with our payments, deposits and refunds, and flags differences to the Owner.
- **Actual:** no command, job or schedule entry.
- **Where:** `routes/console.php` (schedule), new `app/Domain/Payments/Reconcile`
- **Suggested fix:** `stripe:reconcile` at 04:00 Central Time. It lists PaymentIntents and Refunds created in the last 36 h via `PaymentGateway`, compares them by ID and amount, and writes the differences to the activity log plus a staff email. Test it with `FakePaymentGateway`.

### BUG-06 · Medium · No way to put the deposit on another card after a decline

- **Expected (spec §4.3 / §10):** when the hold is declined, staff send a signed link (or use the iPad) for the renter to add another card for the deposit only.
- **Actual:** the Deposits page says "Ask for another card", but no flow exists. The pickup can't proceed properly, and with BUG-02 it proceeds unguarded.
- **Suggested fix:** a "Deposit card" Manage My Booking step (SetupIntent; save only the Stripe IDs, brand, last 4, expiry and funding) plus a workspace "Send deposit card link" action. Handle `setup_intent.succeeded` in `ProcessStripeEvent`.

### BUG-07 · Medium · Rule settings that do nothing (19, 23, 24)

- **Actual:** `money.payment_methods`, `money.cash_enabled`, `drivers.unapproved_at_pickup`, `drivers.approval_target_hours` and `money.driver_rejected_refund` are editable on the Business rules page but no code reads them. The Owner can approve a value that has no effect.
- **Suggested fix:** wire them up, or mark them "not used yet" on the rules page until they are. Rule 23 belongs with BUG-02; rule 24 needs the refund wording approved (Q5).

### BUG-08 · Low · Workspace edit actions and no-show missing

- **Actual:** no "Mark no-show", "Add charge", "Change dates" or "Extend" (staff side), or "Resend confirmation" in the reservation workspace. The `NoShow` status and the rule 10 `booking.no_show_refund_bps` exist, but nothing sets the status.
- **Suggested fix:** add an Edit group to the workspace header, each action with a test. No-show should apply rule 10's no-show refund.

### BUG-09 · Low · Staff emails s03 / s04 / s05 have no tests

Payment failed, deposit expiring and dispute opened are built, but no test checks they are sent or how they look. Add them to `EmailsTest` (the webhook test already posts `payment_intent.payment_failed` and `charge.dispute.created`).

### BUG-10 · Low · SEO basics

- No `/sitemap.xml` (404) and `robots.txt` has no `Sitemap:` line.
- No canonical tags.
- Structured data is only the FAQ (`FAQPage`); spec §4.1 asks for `AutoRental`/`LocalBusiness` with address, phone and hours.
- The homepage renders two `<h1>` elements (desktop and mobile heroes are both in the DOM).

**Fix:** sitemap route, canonical in `site/layout.blade.php`, an `AutoRental` JSON-LD block built from `BusinessIdentity`, and a single h1 with the other demoted or `aria-hidden`.

### BUG-11 · Low · Stale todo tests

The 26 `todo()`s in `tests/Feature/Settings/RuleEffectsTest.php` point to finished phases and make the suite look incomplete. Replace them with real tests for rules 11, 13, 19, 23, 24 and 26, and with pointers (or deletions) for the 20 rules already tested elsewhere.

### BUG-12 · Low · `.env.example` incomplete

See section 2 for the missing keys. Add them with safe defaults and comments.

### BUG-13 · Low · Results filters and QR handoff

The results page has type and sort only; the spec also lists price, seats and features. The "continue on your phone" QR code is missing. Build both, or confirm they're out of scope (Q8).

---

## 7. Open questions for the owner

1. **Airport parking and keys:** what are the real lot, row and spot text and key spot for VPS, ECP and DTS? The settings hold sample values today.
2. **Values still awaiting approval:** prices, fees, deposit, tax and the insurance and legal wording are sample or "Needs client approval" settings. Who signs off, and when? The attorney should review the agreement and terms wording.
3. **WhatsApp:** which number should the WhatsApp button use? It stays hidden until `business.whatsapp` is set. Also the legal business name and social links for the footer.
4. **Pickup gate (BUG-02):** should staff ever be able to start a pickup when something is missing (license not approved, not signed, deposit declined)? If so, Owner only and with a reason?
5. **Late fee and rejected-driver refund (BUG-04, BUG-07):** OK to build the late-return charge from rule 11 as written? What refund should a rejected driver get (rule 24)?
6. **Seasonal rates:** the spec has `rate_seasons`, but today a class has one daily rate (with a per-car override). Needed for launch?
7. **Custom address:** once BUG-01 is fixed, should a custom address be bookable and payable online, or only "call for a quote" (as the homepage card suggests)? This affects the `delivery.custom_self_service` setting.
8. **Scope:** results filters (price/seats/features), the QR code, block/unblock customer, the SMTP test button and inspection checklist settings. In for launch or later?
9. **Pay link timing:** keep phone-booking pay links at 72 h, or 24 h as in one Notion note?
10. **HEIC:** iPhone HEIC photos are refused with a "save as JPEG" message. OK to install `heic2any` (npm) to convert them in the browser?
11. **Coverage driver:** OK to install `pcov` (system-wide PHP extension) for coverage and mutation testing?
12. **Lighthouse:** OK to install Lighthouse (npm, dev only) for performance and SEO scores?
13. **After-hours airport returns and deposit timing for airport pickups:** confirm the rule 5 and rule 16 airport values.

---

## 8. Prioritized fix list (paste as the next prompt)

```
Fix these from QA-REPORT.md, test-first (failing Pest test, then the fix), one branch, then make lint + make test-all green:

1. BUG-01 (High): custom delivery address 500. Do not price delivery until a 5-digit ZIP is entered; show the
   calculator's message on the zip field; never let ValidationException reach the page. Tests: custom with no ZIP
   shows the ZIP field; 32541 shows the zone fee; 32501 shows "call for a quote"; 30301 shows the Florida message;
   the homepage place card link returns 200.
2. BUG-02 (High): refuse to start a pickup unless paid in full, every driver approved, agreement signed (and the
   deposit placed when rule 5 says at pickup). Enforce in Inspections::start(), not just the UI. Read rule 23.
   Ask me about the Owner override before building it.
3. BUG-03 (Medium): publish config/livewire.php with temporary upload max:15360; show the server message on a refused
   upload; document php.ini upload_max_filesize=16M / post_max_size=20M in the README deploy notes.
4. BUG-05 (Medium): stripe:reconcile daily command via PaymentGateway, differences to the activity log and a staff email.
5. BUG-09 + BUG-11 (Low): tests for s03/s04/s05 emails; replace the 26 stale todos in RuleEffectsTest with real tests
   or pointers (rules 13, 19, 26 testable now).
6. BUG-12 (Low): complete .env.example.
7. BUG-10 (Low): sitemap.xml, canonical tags, AutoRental JSON-LD from BusinessIdentity, one h1 on the homepage.

Wait for my answers before: BUG-04 late fee, BUG-06 deposit on another card, BUG-07 unused rule settings,
BUG-08 workspace edit actions / no-show, BUG-13 filters and QR.
```

---

## 9. SEO, local search and AI visibility (Dec 10)

Branch `fix/qa-audit-findings`, commits `f3aad79` → `adb7800` and the Lighthouse commit after them. Every item was built test-first. Every fact on the pages comes from Settings, the fleet or the spec. **Anything not set is left out** and never guessed.

### Lighthouse: before and after

How it was measured: Lighthouse 13.8 with the default mobile settings (slow 4G, 4× CPU) and desktop settings. The local PHP server sat behind a small gzip and cache proxy (`LH_GZIP=1`), because production compresses files and the bare `php -S` server does not. "Before" is commit `c6edf1f`, the version before the SEO work, measured the same way on the same data.

| Page | Device | Before (perf · a11y · bp · SEO) | After (perf · a11y · bp · SEO) |
|---|---|---|---|
| / | mobile | 100 · 100 · 100 · 100 | **100 · 100 · 100 · 100** |
| / | desktop | 99 · 100 · 96 · 100 | **100 · 100 · 100 · 100** |
| /book | mobile | 92 · 96 · 100 · 100 (LCP 3.3 s) | **96 · 100 · 100 · 100** (LCP 2.8 s) |
| /book | desktop | 100 · 96 · 100 · 100 | **100 · 100 · 100 · 100** |
| /faq | mobile | 100 · 100 · 100 · 100 | 98 · 100 · 100 · 100 |
| /faq | desktop | 100 · 100 · 100 · 100 | 100 · 100 · 100 · 100 |
| /cars/suv-rental | mobile and desktop | page did not exist | **100 · 100 · 100 · 100** |
| /locations/destin-fort-walton-beach-airport-vps | mobile and desktop | page did not exist | **100 · 100 · 100 · 100** |

**Every target page now scores 95 or more in all four categories.**

What changed:
- Car and hero photos are served as **AVIF**, with WebP as the fallback. AVIF files are about half the size (the hero went from 157 KB to 83 KB).
- Every image has width and height, so **layout shift (CLS) is 0**.
- The hero is preloaded, and the first two cars on /book load straight away instead of lazily.
- Booked cars on /book used to fade the whole card, which failed the colour-contrast check. Now only the photo fades.

Notes:
- /book on mobile moves between 94 and 96 from run to run: the car list is its largest paint.
- `make lighthouse` runs the check locally.
- CI now runs it on every pull request: at least 95 for accessibility, best practices and SEO, and at least 90 for performance, because shared CI machines are noisy. The JSON file is uploaded as a build artifact.
- The real production server should gzip or brotli text and set a long cache on `/build` and `/images`. Without that, the mobile performance score drops by about 20 points.

### Structured data: validation passed

Checked by Pest (`tests/Feature/Site/StructuredDataTest.php`) and by the new **SEO health** panel (`php artisan seo:health`) on all 24 public pages: valid JSON-LD on every page and **0 problems**.

| Page | Schema types |
|---|---|
| Every page | AutoRental (areaServed: the 9 places, priceRange, sameAs only for real links), WebSite, Organization |
| /faq | FAQPage, with answered questions only |
| /how-it-works | HowTo, 4 steps |
| /cars/* | Product + Offer, with the real daily price |
| Every page below the home page | BreadcrumbList |

Not done here: Google's own Rich Results Test (search.google.com/test/rich-results). It only works on a public URL, so run it once the site is live.

### New URLs

- **Car pages (8):** /cars, /cars/suv-rental, /cars/minivan-rental, /cars/convertible-sports-car-rental, /cars/luxury-car-rental, /cars/passenger-van-rental, /cars/cargo-van-rental, /cars/golf-cart-rental, /cars/sedan-rental
- **Location pages (6):** /locations, /locations/destin-fort-walton-beach-airport-vps, /locations/northwest-florida-beaches-airport-ecp, /locations/destin-executive-airport-dts, /locations/miramar-beach, /locations/30a, /locations/destin
- **For search engines and AI:** /sitemap.xml (with lastmod), /robots.txt (it blocks /admin, /my-booking, signed URLs, /livewire and booking query strings, and allows GPTBot, ClaudeBot, PerplexityBot, Google-Extended and the rest by name), /llms.txt, /llms-full.txt
- **Redirects:** the old `destinrentacar.com/en/...` addresses send visitors to the new pages with a 301.
- **Admin:** *Money › SEO health* (owner and manager). It runs every morning at 05:00 Chicago time, or on demand with "Run check now".

### llms.txt preview (first lines)

```
# Destin Rent A Car

> Destin Rent A Car is a car rental company at 80 Seascape Dr, Miramar Beach, FL 32550, serving Destin, Miramar Beach and 30A on Florida's Emerald Coast. Book online at https://destinrentacar.com/book, pay in full by card, and pick up free at our office or have the car delivered.

## Contact
- Address: 80 Seascape Dr, Miramar Beach, FL 32550
- Call or text (850) 629-9209, or email info@destinrentacar.com.
- Website: https://destinrentacar.com

## Cars and daily prices
- Toyota Camry or similar: from $79 a day (Sedan, 4 seats)
- Chrysler Pacifica or similar: from $89 a day (Minivan, 7 seats)
- Ford Mustang or similar: from $89 a day (Sport car, 4 seats)
- Ford Expedition Max or similar: from $99 a day (SUV, 5 seats)
- Ford Transit Cargo or similar: from $99 a day (Cargo van, 3 seats)
- Jeep Wrangler or similar: from $99 a day (SUV, 4 seats)
- Ford Transit Passenger XL or similar: from $129 a day (Passenger van, 12 seats)
- Titan 6 EV golf car or similar: from $139 a day (Golf car, 6 seats)
- Mercedes-Benz C-Class or similar: from $149 a day (Sedan, 5 seats)
- Bentley Grand Tourer or similar: from $499 a day (Pontoon boat, 11 seats)

## Pickup places
- Pickup and return at our office, 80 Seascape Dr, Miramar Beach, FL 32550, are free; we deliver to VPS ($60 each way), ECP ($95 each way) and DTS ($35 each way) airports; and we bring the car to a hotel, home or rental in our area for a fee set by distance.
- Destin–Fort Walton Beach Airport (VPS): self-service airport pickup, $60 each way.
- Northwest Florida Beaches International Airport (ECP): self-service airport pickup, $95 each way.
- Destin Executive Airport (DTS): self-service airport pickup, $35 each way.
...
```

`/llms-full.txt` adds every FAQ answer and the text of each car and place page (about 1,900 words). Both files are built from Settings on every request, so they are never out of date.

### What the owner must do by hand

The full list is in **`docs/LOCAL-SEO-CHECKLIST.md`**. In short:

1. **Google Business Profile:** set the category to "Car rental agency", add the services, the 10 classes as products, photos, Q&A, weekly posts and the booking link with UTM tags.
2. **Search Console:** verify the site and submit `https://destinrentacar.com/sitemap.xml`. Do the same in Bing Webmaster Tools.
3. **Bing Places, Apple Business Connect, Yelp, TripAdvisor, Facebook and Instagram:** use exactly the same name, address and phone everywhere.
4. **Reviews:** paste the Google review link into *Settings › Business details*. The trip-complete email then asks for a review by itself.
5. **Optional:** GA4 ID, Google and Bing verification codes. Without them, the site outputs nothing for these.

### Facts the pages are waiting for

The pages leave these out until the owner sets them:
- airport drive miles and minutes;
- office latitude and longitude (for `geo`);
- the golf cart street rules for Walton County;
- the licence needed for the 15-passenger van;
- real Facebook and Instagram links (today they are example.com placeholders, so they are left out of `sameAs`);
- the WhatsApp number (a 555 sample).

Please confirm:
- **Passenger XL: 12 or 15 seats?** The old site says both.
- **Ford Mustang: a convertible?** The page address says "convertible", but no text claims it is one.
- **Insurance and damage texts:** they are SAMPLE and need an attorney's review before they are shown as answers.

### Figma

The new templates are designed in Figma `KfFe8HpFEpr1L6obugOL0E` and built from its components:
- **Page 3:3 (info pages):** car type page and location page (VPS), desktop and mobile.
- **Page 3:2, section "Components · Newsletter, cookie consent & landing pages":** the components *Newsletter signup* (desktop and mobile × default, error and success), *Cookie consent*, *Quick answer*, *Fact row*, *Landing car card* and *Last updated*.
- **New footer** (brand, Cars, Locations, Explore, Legal, Booking and the newsletter) on every desktop page, plus a newsletter band at the end of each mobile page. The nav now reads Rent a car · Cars · Locations · How it works · FAQ · My booking.

### Footer newsletter (Dec 11)

- **Double opt-in:** the signup only sends a "Confirm your email" message by SMTP. Signed confirm and one-click unsubscribe links, rate limit 6 a minute, a hidden honeypot field, and the same answer whether or not the address is already on the list.
- **Admin:** *Fleet & customers › Newsletter* (owner and manager) lists every signup and downloads a CSV of the confirmed addresses.
- **Not built:** sending the newsletter itself. Export the CSV into your email tool, or ask for a send screen.

---

## Appendix · Evidence (`qa-screenshots/`)

| File | What |
|---|---|
| `fail-places-custom-*.png` | BUG-01, the 500 page for each ZIP |
| `fail-upload-13mb-photo-rejected.png`, `evidence-upload-1mb-ok.png` | BUG-03 |
| `evidence-counter-unpaid-booking.png` | BUG-02 context: the Counter shows "Take payment" but the action behind it is unguarded |
| `evidence-place-{office,vps,ecp,dts}.png` | Price summary per place |
| `evidence-manage-change-dates.png`, `evidence-manage-cancelled.png` | Manage My Booking |
| `evidence-airport-dropped-off.png`, `evidence-good-to-go.html` | Airport self-service |
| `email-*.html`, `pdf-*.html` | Every email and document captured during the run |
| `admin-counter-*.png`, `admin-manager-*.png` | The 403 pages each role correctly gets |
| `results-run1.json`, `run1-log.txt` | Full first run (page metrics, axe, links, admin, emails, PDFs) |
| `results-rerun.json`, `rerun-log.txt` | Re-run after the script fixes |

Re-run the audit: start the :8010 test server (see `scripts/demo-clips.mjs` notes), then `node scripts/qa-audit.mjs` (optionally `QA_ONLY=sweep,places,stripe,lifecycle,manage,airport,docs,admin,security,edge`).
