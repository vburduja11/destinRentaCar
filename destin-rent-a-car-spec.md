# Destin Rent A Car — Full redesign and build (prompt for a new Claude Code project)
> **Business: Destin Rent A Car** (80 Seascape Dr, Miramar Beach, FL 32550 · (850) 629-9209 · info@destinrentacar.com). This spec was first drafted under the working name "Emerald Coast"; it is now Destin Rent A Car everywhere. Booking prefix `DRC-`. "Emerald Coast" below only means the stretch of Florida coast.


## 0. Who you are and what this project is

Act as a senior product designer, Figma design-system architect, motion designer, Laravel 13 / Filament 5 engineer and Stripe payments specialist, working design-first and test-driven.

We are creating **Destin Rent A Car**: a complete, premium car rental website, booking platform, staff admin, printable documents and emails for a local rental business on Florida's Emerald Coast (Fort Walton Beach, Destin, Miramar Beach).

This is a **separate business and a separate project**. It reuses the design work and business rules from an earlier project, "Coastal Ride Rentals", which is already fully designed and specified. Destin Rent A Car must:

1. **Look completely new.** A new brand, a new visual language, new layouts and new motion. It must not look like a recolored copy of Coastal.
2. **Work exactly the same.** Same pages and flows, same database, same Stripe money flow, same admin workbench, same documents and emails, same business rules and the same test suite. Every rule in sections 6–12 below is fixed. Only the look changes.
3. **Have only ONE design version.** One current design per screen per device (desktop 1440, mobile 390, iPad 1180 × 820 for the admin). No "v1/v2", no alternatives side by side. If a screen is redesigned, the old frame moves to an "Archive — not in use" page.

## 1. Sources you must read first (before designing anything)

Read all of these, then write a short summary of what you found back to me before starting Stage 1.

- **Target Figma file (design everything here, do not create another file):** https://www.figma.com/design/KfFe8HpFEpr1L6obugOL0E. Open it, screenshot every page and tell me what is there before you change anything. As of Dec 9, 2026 it holds an earlier, unfinished website redesign labelled "Destin Rent a Car — website redesign" (red #FF3726 / blue #005CB5 / navy #0C142E, Lexend, Miramar Beach office, phone 850-629-9209), built for a different, older Laravel backend (GET /cars, POST /bookings, QuoteService, 10-minute hold, Turo sync, hosted Stripe Checkout). Pages: Cover, Foundations, Components, 01 Home (desktop, tablet 768, mobile), 02 Fleet & Results, 03 Vehicle Detail, 04 Booking Flow, 05 Content Pages, 06 Motion & Interactions, 07 Hero Concepts, Backend Mapping, 08 Booking Experience V2, 09 Stripe Checkout.
  - **Clean it up to one version.** Move every existing page that will be replaced (all of the above, including the "V2" and "Hero Concepts" alternatives) into one page "Archive — not in use" (keep, don't delete). The working pages must then hold only the new Destin Rent A Car design.
  - **Keep and reuse** what fits our rules: real fleet and category photos in "01 Home › Assets" (confirm photo rights; skip the Mercedes C-Class with a UK plate), the **"{Make Model} or Similar"** vehicle-class naming and its disclosure text (wording needs owner approval), the Stripe line-item thumbnail icons (seat, booster, beach chair, umbrella, cooler, delivery, collection, surcharge, license fee, tax) for receipts and the price summary, and the separate **Florida Rental Car Surcharge** and **Vehicle License Recovery Fee** lines (amounts are settings, "Needs client approval").
  - **Do not carry over** anything that conflicts with this prompt: the old backend's routes and 10-minute rule, Turo sync, hosted Stripe Checkout (we use the embedded Payment Element, section 10), or the red/blue look (Destin Rent A Car gets its own new brand).
- **Coastal Ride Rentals Figma file (reference only, read-only):** https://www.figma.com/design/jWaAp885gNpRGwEiVhwt4E. Use it as the **screen inventory and behavior reference**: what every screen contains, every state, every flow. **Never edit this file.** Pages:
  - Website — Homepage (desktop + mobile), incl. "Motion spec" frame 41:2042
  - Website — Booking flow (desktop) 80:2652
  - Website — Booking flow (mobile) 80:2653
  - Website — Manage booking (desktop + mobile) 80:2654
  - Admin — Filament 5 (desktop + iPad) 132:2571
  - Documents & PDFs (print + email) 221:1683
  - Components & States 1:2, Assets 1:3
  - Archive — old versions (ignore everything on this page)
- **Notion master spec (business rules + build spec):** https://app.notion.com/p/42f26897f97081af9712d0d01e441bf8 — read every child page: A Standing rules, B Homepage, C Booking flow, D Manage booking, E Delivery and collection, F Documents/PDFs/emails, G 27 open client policies + backlog, H Next stages, Admin (Filament 5) and its 10 sub-pages, and **I. Technical build spec** https://app.notion.com/p/43026897f970810ca743c41243eaa7c3 with I1 stack, I2/I3 database schema, I4 admin build map, I5 customer website, I6 Stripe, I7 PDFs and email, I8 security, I9 testing, I10 phased plan.

Where this prompt and Notion disagree, this prompt wins. Where Notion is more detailed, follow Notion. Ask me before changing any business rule.

## 2. Non-negotiable rules (carry over from Coastal)

- **Stripe is the only paid outside service.** No ID-verification company, no SMS gateway, no paid email service, no Google Maps or paid geocoding, no paid calendar/timeline library, no paid Filament plugins, no Stripe Tax. Everything else is built in-house.
- **Driver's licenses are checked by our staff, by hand.** Customer uploads front and back photos; staff check photo, name, expiry and age in the admin and compare with the real card at pickup. Every view of a license image is logged.
- **Email** goes through the business's own mail server (SMTP). **No SMS at launch.**
- **Florida only.** One office. App stores UTC and displays America/Chicago (Fort Walton Beach is Central Time).
- **Every undecided value is a setting** with status "Needs client approval" and shows a violet label in the UI (Needs client approval / Not configured / Price to be confirmed / Policy pending). Never invent prices, fees, insurance products or legal terms. Nothing from the 27 policies is hard-coded.
- **Sample data is fictional only.** Example: Jordan A. Reyes, Toyota Sienna, Fri Jun 11 – Mon Jun 14 2027, 3 days. Phones 555-xxxx, emails @example.com. Never copy real customer data from the client's paper forms.
- **Card data never touches our server.** Store only Stripe IDs, brand, last 4, expiry and funding type.
- License number, date of birth and insurance policy number are encrypted and masked (last 4) in the admin.
- **Easy for non-technical staff:** big text, plain words, one main action per screen, details only on demand.
- **Destin Rent A Car is its own business and its own project.** Never use Coastal Ride Rentals' name, legal entity, address, phone, email, logo or look anywhere. Coastal is only a reference for screens, flows and rules.
- **Business details are not confirmed yet.** The target Figma file shows a Miramar Beach office, 850-629-9209 and Info@destinrentacar.com, which belong to the older "Destin Rent a Car" draft. Ask me for Destin Rent A Car's legal name, office address, phone, email and website before printing them on anything. Until then keep them as settings with clear placeholders and a "Needs client approval" tag. The office address drives the delivery zones (distance rings are measured from the office), so zone names and distances also wait for this answer.
- **Numbering:** use an Destin Rent A Car prefix, e.g. booking `#DRC-10458`, agreement `RA-10458`, invoice `INV-2027-0458` (prefix is a setting; confirm with me).

## 3. Process: design-first, then test-driven build

Work in stages. At the end of each stage, stop, show me screenshots and links, and wait for my approval before the next stage.

**Design stages (Figma, Destin Rent A Car file only)**

- **Stage D1 — Brand and design system.** Propose ONE new brand direction for Destin Rent A Car (not two or three). Suggested starting point, which you may refine: emerald / deep sea-green, crisp white "sugar sand", warm sun gold accent, deep ink for text; editorial serif or modern grotesk display face + highly legible text face (free/self-hostable fonts only); soft glassy surfaces and gentle gradients that evoke emerald water. Must pass WCAG 2.2 AA contrast. Build Figma variables (color, type, spacing, radius, shadow, motion durations/easings), status colors (success, warning, error, info, policy-violet), icon set, and all components with variants and states (default, hover, focus, pressed, disabled, loading, error). Show me a one-page brand board before continuing.
- **Stage D2 — Website homepage** (desktop 1440 + mobile 390).
- **Stage D3 — Booking flow** (desktop + mobile), all states.
- **Stage D4 — Manage My Booking** (desktop + mobile).
- **Stage D5 — Filament 5 admin workbench** (desktop + iPad landscape).
- **Stage D6 — Documents and PDFs + HTML emails.**
- **Stage D7 — Motion spec + clickable prototypes** for every flow.

**Build stages (code)** follow the 14-phase plan in Notion I10 (Foundation → Settings & policies → Fleet/places/extras → Availability/pricing/holds → Customer site → Stripe → Drivers & licenses → Agreements → Inspections → Deposits & refunds → Manage My Booking → Admin operations → Emails/PDFs/reports → Hardening & launch). Every phase starts with failing tests.

**Figma file organization (one version only):**
1. Cover
2. Brand & Design System
3. Website — Homepage (desktop + mobile)
4. Website — Booking flow (desktop)
5. Website — Booking flow (mobile)
6. Website — Manage booking (desktop + mobile)
7. Admin — Filament 5 (desktop + iPad)
8. Documents & PDFs (print + email)
9. Motion & Prototypes
10. Archive — not in use

Auto Layout everywhere, real components and variants, consistent naming, no detached duplicates. Each working page holds exactly one current frame per screen per device.

## 4. Website screens to design

### 4.1 Homepage (desktop 1440, mobile 390 app-like)

Desktop sections:
1. **Hero** with a large Destin Rent A Car scene (water, sand, cars), brand logo, headline, "Call or Text" pill, and a working **booking search bar**: pickup date & time, return date & time, pickup place, return place (with "Return somewhere else" toggle), **Find a car** button.
2. **Fleet** — "Find your Emerald Coast ride": vehicle class cards (photo, name, category, seats, bags, transmission, price per day, View details, Check availability), carousel arrows, "See all vehicles". Prices are sample data, labelled.
3. **Explore the Emerald Coast** — editorial photo + text split, CTA.
4. **Delivery & pickup options** — office (free), VPS airport, hotel, any address in the service area (fees "price to be confirmed").
5. **How it works** — 3 steps: Choose your ride → Reserve your dates → Hit the road.
6. **Why choose us** — 4 benefit tiles (no invented promises like 24/7 support).
7. **Testimonials** — carousel, clearly marked placeholders, no fake ratings.
8. **FAQ** accordion — age, license, deposit, insurance, mileage, fuel, pickup/return, cancellation (answers marked "policy pending").
9. **Final CTA** — Browse available vehicles + Call or Text.
10. **Footer** — address, phone, nav (Home, Rent a Car, About, FAQ, Contact), legal (Rental Terms, Privacy, Cancellation), social placeholders.

Mobile: compact, app-like, minimal scrolling: sticky header, compact hero with search sheet, address strip, swipe fleet carousel, coast card, 3-up how it works, 2×2 benefit tiles, swipe testimonials, compact FAQ, final CTA card, compact footer, **fixed bottom app bar** (Home, Cars, My booking, Call) and a menu-open state.

### 4.2 Booking flow (desktop + mobile)

Order is fixed: **Trip details (dates + places) → Vehicle → Extras → Drivers & license → Review → Payment → Agreement → Confirmation.** A reservation summary (desktop right column, mobile sticky checkout bar + price sheet) is on every step and updates live.

Desktop screens:
- **01 Search & select vehicle** — dates, times, places, filters (type, price, seats, features), result cards with price/day and trip total, Select.
- **01b Availability states** — invalid dates, vehicle just booked, date conflict, **checkout hold expired** (15-minute hold with visible countdown).
- **01c "Where should we meet you?"** — pickup and return pickers: Our office (free, $0.00 line still shown), VPS airport (flat fee each way, curbside), hotel/resort (zone fee), any address (zone fee), other airports ECP/PNS (quote by phone). Address check messages: in zone (shows zone + fee), outside zones ("call for a quote or pick up at our office"), outside Florida ("we only deliver in our Florida service area"), after hours (may cost extra, to be confirmed). Pickup and return places can differ.
- **02 Enhance your trip (extras)** — family (infant seat, toddler seat, booster), beach gear (chairs, umbrellas, wagon, cooler), services (additional driver, GPS, prepaid fuel if offered). Each: image, name, description, price "$XX.XX · Price to be confirmed", per day / per trip, quantity stepper, max per booking, live availability ("2 left for your dates"), add/remove.
- **03 Drivers & license** — renter details (legal name, DOB, email, phone, address, local contact, insurance company/agent/phone/policy no.), license number, state/country, expiry, front + back photo (upload or "Use your phone camera" via QR link that expires in 15 min), privacy note + consent, additional drivers.
- **03b License states** — blurry, glare, wrong side, expired, uploaded, **waiting for staff check** ("Our team checks your license by hand, usually within a few hours"), approved, needs a new photo, not approved.
- **04 Review & rental requirements** — trip, places, drivers, extras, full price breakdown (rental, extras, delivery fee, collection fee, surcharges, tax, total), rules (age, license, insurance, deposit, mileage, fuel, cancellation, late return, damage, prohibited uses) with violet "policy pending" labels, card-authorization consent, accept checkboxes.
- **05 Payment & security deposit** — Stripe Payment Element (card, Apple Pay, Google Pay), "Pay now" = full rental total, deposit explained separately ("a hold of $XXX.XX is placed at pickup", debit-card note).
- **05b Payment states** — processing, 3-D Secure, declined, success; deposit lifecycle explainer (scheduled → held → partly kept → released).
- **06 Rental agreement & signature** — agreement text, initials on key terms, signature pad, e-sign consent; or "You'll sign at pickup" if online signing is off. Agreement is finalized at pickup with mileage and fuel.
- **07 Confirmation** — "See you on the Emerald Coast", booking number, trip, status, what to bring, pickup instructions, add to calendar (.ics), Manage booking link.

Mobile screens (390): M01 Search · M01b Pickup & return place sheet · M02 Results · M03 Vehicle detail · M04 Extras · M05 Price breakdown sheet · M06 Drivers & license · M07 License camera · M08 Check your photo · M09 Review & requirements · M10 Payment · M11 Sign agreement · M12 Confirmed. Sticky checkout bar with total + Next.

### 4.3 Manage My Booking (desktop + mobile, no customer accounts)

- **Find my booking** — booking number + email (rate-limited) → emails a signed link; or a 6-digit email code.
- **Booking dashboard** — trip, places, car, drivers and their license status, extras, payments and balance, deposit status, documents (agreement, invoices, receipts as PDF downloads), help.
- **Actions:** change dates (re-check availability, re-price, pay or refund the difference; becomes "Send request" when auto-approval is off), extend rental (mobile sheet with new return date, extra cost, pay with saved card), add extras, add a driver, upload/replace license photo when staff asked, **pay balance** including **"Pay part of the balance"** (split across cards), sign agreement online if allowed, cancel (shows refund amount from policy before confirming), download documents.

## 5. Admin — Filament 5 workbench (desktop + iPad landscape)

New Emerald look, same structure and behavior as the Coastal admin (Figma page 132:2571 and Notion "Admin (Filament 5)" + I4). Colorful but calm: emerald/sea-green brand, accent colors for KPI cards, violet reserved for policy labels. Easy for non-technical staff: big text, fewer panels, one clear next action, plain language. iPad: 52 px primary buttons, large touch targets, sidebar collapses to a rail.

Navigation groups: **Operations** (Dashboard, Counter, Reservations, Calendar, Inspections, Agreements, Documents), **Fleet & customers** (Fleet, Vehicle classes, Customers, Driver approval, Extras), **Money** (Payments & deposits, Reports, Vehicle performance), **Settings** cluster. Global search: booking number (with or without #), customer name, email, phone, plate, unit number, Stripe PaymentIntent or charge ID. Bell notifications: new online booking, license to review, payment failed, deposit expiring, dispute.

Screens (one version each, desktop + iPad where used at the counter):
1. **Dashboard** — Next up card (next pickup/return with one big button, e.g. "Pickup at 10:00 AM · in 25 min" with ready checks: paid, license OK, signed), Today stats (pickups, returns, out now, needs you), Today's schedule (pickups, returns, delivery and collection jobs), Needs-you list (licenses to review, unpaid balances, deposits expiring within 48 h, failed payments, unsigned agreements, overdue returns, incomplete inspections).
2. **Counter (iPad)** — today's customers as big rows → check-out steps: confirm driver and license (match real card), take payment if due, inspection, sign, hand keys.
3. **Reservations list** — tabs Today, Upcoming, Out now, Returns due, Needs attention, Cancelled, All; filter chips; columns number, customer, car, dates, places, status, balance.
4. **New booking wizard (phone and walk-in)** — dates and places → car → extras → drivers → price check → **Pay on this iPad**, **Send pay link**, or pay at counter. Source saved as phone / walk_in.
5. **Calendar** — built in-house: one row per car, days across, booking bars, grey maintenance blocks, drag to reassign car with availability re-check; day/week/month.
6. **Reservation workspace = the booking hub.** Header: number, status, balance subheading ("$X due" / "Paid in full" / "Nothing paid yet"). Progress bar Booked → License OK → Paid → Signed → Out → Returned → Closed with one primary "next step" button. Action groups: *Take action* (Pay on this iPad, Send pay link, Record cash payment, Start pickup, Start return, Refund, Cancel) and *Edit* (Change dates, Assign car, Extend, Add charge, Deposit card, Insurance, Resend confirmation, Mark no-show). Sections: Overview, Customer, Vehicle, Drivers, Extras, Payments (every charge, split card, cash, refund, deposit hold with amount, method, last 4, staff, time, receipt PDF, "View in Stripe"), Deposit, Delivery/collection jobs, Inspections, Agreements, Extensions, Documents (View, Download, Email to renter, Regenerate as new version), Emails sent (stored HTML preview), Activity. **Everything links back to the booking** (dashboard items, table rows, calendar bars, payments, deposits, inspections, agreements, customer and vehicle pages, documents library, notifications).
7. **Inspections** — list (due today first) + **5-step iPad wizard**, one job per screen, saves after each step and can resume: (1) Car & miles — staff type odometer, dashboard photo as proof, fuel in eighths; (2) Quick check — "Yes, all good" default, the 15 mechanical/safety checks only on demand; (3) Damage — tap-to-mark on left/right/front/rear/top diagrams + photos; (4) Condition — 14 areas, Good default, cost only on Fair/Poor; (5) Sign — customer + staff. **Return compare**: pickup vs return side by side, new damage highlighted, miles driven vs allowed, fuel difference, "Add these charges" creates return lines.
8. **Agreements** — list + detail (read-only after signing; Download, Email copy, Void & reissue for Manager+). **Signing page**: simple view by default, "Show every field" opens the full contract; term initials, acknowledgements, renter + clerk signatures on iPad.
9. **Fleet** — card grid with class/status filters; **vehicle detail** with "Money from this car" (earned, costs, net, days rented, utilisation), bookings, costs, blocks, photos, inspections, damage history. Vehicle classes: rates, deposit, seats, photo, online on/off.
10. **Customers** — directory, profile (masked ID fields, trips, payments, block/unblock), **Driver approval queue**: one driver at a time, front/back photos (view logged), checklist (photo clear, name matches, not expired, age OK), Approve / Ask for new photo / Reject with reason; "How IDs are checked: our staff".
11. **Extras & equipment** — catalog, per-unit inventory (Seat #3, status available/cleaning/damaged/retired, expiry date for car seats), in use today vs available.
12. **Payments & deposits** — tabs Payments, Deposits held (sorted by expiry), Refunds, Failed. Actions: capture deposit (full/part, reason), release, refund (full/part, reason required), charge saved card, send pay link.
13. **Reports** — revenue stats, revenue by month, bookings by source, date range, CSV export; **Vehicle performance**: per car revenue, days rented, utilisation %, costs, net, revenue per day.
14. **Settings cluster** — Business details; **Business rules: rule-by-rule setup** (one of the 27 rules per step, plain question, status badge, Owner-only Approve); Taxes & fees; **Delivery & collection zones** (places table, zone rings + ZIP list, simple static ring map, delivery rules); Business hours & closures; Inspection checklist items; Agreement terms versions; Email (SMTP test send); Payments (cash on/off — Owner only); Staff & roles (Owner only, invite, deactivate, reset MFA); Activity log (Owner).
15. **Documents library** — latest version of each PDF, filters by type, customer, booking number, date.
16. Shared states: empty, loading skeletons, modals, toasts, confirmation dialogs for money/destructive actions.

**Roles:** Owner, Manager, Counter staff — permissions exactly as in Notion I4 (e.g. only Owner approves policies, manages staff and sees the activity log; counter staff can't see reports; refunds/deposit capture for counter staff = needs client approval).

## 6. Documents (PDF, US Letter 612 × 792 pt, 36 pt margins) and HTML emails

Shared Doc / Header (logo, title, meta), Doc / Footer (business details, page x of y, content hash on signed docs), violet "Needs client approval" tag. New Gulf styling, print-friendly (works in black and white). Built later with dompdf, so design table-based layouts (no CSS grid).

1. **Rental agreement (4 pages):** p1 details & charges (every field of the client's paper form: renter, address, local contact, employer, insurance, drivers, vehicle, unit no., plate, VIN, dates/times out & due & in, miles out/in, fuel out/in, rate, days, extras, delivery and collection lines ($0.00 for office), surcharge, tax, total, deposit, paid, balance); p2 terms 1–4; p3 terms 5–10; p4 sign-off (renter, clerk, checked out by / checked in by, Florida insurance note, "Attention law enforcement" notice). Maryland note is NOT included. All 43 paper-contract items must appear on the agreement or inspection PDF.
2. **Vehicle inspection report (2 pages):** pickup vs return — vehicle, mileage, fuel, 15 checks, damage diagram + list, 14-area condition grid with costs, photos, signatures.
3. **Reservation confirmation.**
4. **Invoice & payment receipt** (lists every payment with card brand + last 4, or "Paid in cash").
5. **Security deposit hold receipt.**
6. **Additional charges invoice** (refuel, extra miles, cleaning, damage, late return, tax).
7. **Deposit release notice** (amount kept with reasons, amount released).
8. **Refund receipt.**

Sample numbers to keep consistent everywhere: booking #DRC-10458 / RA-10458 / INV-2027-0458, Jordan A. Reyes, Toyota Sienna unit DRC-208, 3 days × $112 + child seat $18 + surcharge $6 + 7.5% tax = $387.00; deposit hold $250; after return refuel $24.75 + 12 extra miles $3.00 + cleaning $45.00 + tax $5.46 = $78.21 kept, $171.79 released; refund example #DRC-10472 Maya L. Chen $412.80. All rates/fees are placeholders tagged "Needs client approval".

**HTML emails (600 px, plain HTML + text version, no tracking pixels, never include license images or full card numbers):** Booking confirmed (+ confirmation PDF, .ics), Payment receipt, License approved / new photo needed / not approved, Agreement ready to sign, Pickup reminder, Deposit hold placed, Trip complete & deposit released, Additional charges, Refund issued, Pay link; staff emails: new online booking, license to review, payment failed, deposit expiring, dispute.

## 7. Animations and motion (new Gulf motion language, same discipline)

Calm and premium. Transform and opacity only (GPU-friendly). Everything falls back to simple fades under `prefers-reduced-motion`. Document every animation in a Figma "Motion spec" frame with duration, easing, delay and trigger, and wire Smart Animate prototypes. Minimum set:

- **Hero entrance** (under 1.2 s): background settles from ~108% to 100% scale (1000 ms ease-out); nav fades down; logo, headline, search bar and trust items fade up with staggered delays (~80–150 ms). Optional slow parallax on the water layer.
- **Scroll reveal:** headings and cards fade up 16 px over 500 ms when 20% visible (IntersectionObserver), cards stagger 80 ms, run once.
- **Vehicle card hover:** lift 4 px, deeper shadow, emerald border, photo zoom to 104% (250–300 ms).
- **Buttons:** color 180 ms; press scale 0.98 for 100 ms; focus ring instant.
- **FAQ accordion:** grid-template-rows 0fr → 1fr over 300 ms; plus rotates into minus.
- **How it works:** connector line draws left → right (800 ms), step discs pop 0.9 → 1 with 120 ms stagger.
- **Sticky header:** slides in after the hero leaves the viewport (250 ms).
- **Carousels:** slide 400 ms ease-in-out on arrow or swipe, no autoplay, active dot stretches.
- **Final CTA:** slow ambient glow loop (disabled under reduced motion).
- **Mobile app bar:** hides on scroll down, returns on scroll up (200 ms).
- **Booking flow:** step-to-step slide/fade, summary line items animate in when an extra is added, total counts up, hold countdown pulses in the last minute, success check draws on confirmation, bottom sheets slide up with backdrop fade.
- **Admin:** subtle KPI count-up on load, skeleton shimmer, toast slide-in, progress bar fills on the booking hub, wizard step transitions on the iPad.

Implementation: Tailwind transitions + Alpine.js (x-intersect, x-transition); no heavy animation libraries unless free and small.

## 8. Tech stack (same backend as Coastal, built from scratch)

- PHP 8.4, **Laravel 13**, **Filament 5** (Livewire 4), Tailwind CSS 4.1 + Vite, Alpine.js, **MySQL 8.4 LTS** (InnoDB, utf8mb4).
- Database queue + Supervisor, database cache/sessions, Laravel scheduler (one cron).
- Packages (free only): stripe/stripe-php (pinned API version, NOT Cashier), spatie/laravel-permission, spatie/laravel-activitylog v5, barryvdh/laravel-dompdf 3.x, spatie/laravel-backup, spatie/laravel-honeypot, spatie/image or intervention/image (strip EXIF), signature_pad (JS). Dev: Pest 4 + browser plugin (Playwright), Larastan, Pint.
- Layout: `app/Domain/*` (Availability, Pricing, Reservations, Drivers, Payments, Agreements, Inspections, Delivery, Settings) as plain PHP classes; `app/Filament/*` for admin; `resources/views/site/*` for the website (Blade + Livewire steps). Website and admin call the same domain classes (`AvailabilityService`, `PriceQuote`, `DeliveryFeeCalculator`, `HoldManager`, `CreateReservationFromHold`, `BookingHub`), so a price is identical on the site, admin and PDF.
- Fonts and images self-hosted (no Google Fonts calls); WebP + srcset; WCAG 2.2 AA; SEO (AutoRental/LocalBusiness structured data, sitemap).
- Verify versions with a web search on the day you start.

## 9. Database (from Notion I2 + I3 — implement exactly)

Conventions: BIGINT ids + ULID `public_id` for anything opened by link; money in integer cents; DATETIME UTC; VARCHAR + PHP backed enums; real foreign keys; soft deletes on vehicles, customers, reservations, add-ons; encrypted casts + HMAC hash for lookups; **every booking snapshots prices and all policy values** at booking time.

Tables: locations, delivery_zones, delivery_zone_zips, zip_codes (free US Census ZCTA file, Florida), business_hours, closures, vehicle_classes, rate_seasons, vehicles, vehicle_photos, vehicle_costs, vehicle_blocks, addons, addon_units, customers, drivers, license_images, license_image_views, reservations (statuses pending_payment, confirmed, checked_out, returned, closed, cancelled, no_show; source web/phone/walk_in), reservation_holds, reservation_drivers, reservation_addons, reservation_addon_units, reservation_lines (kinds rental, addon, delivery, collection, surcharge, underage, additional_driver, tax, discount, fuel, mileage, cleaning, damage, late_return, other; stages booking, extension, return, adjustment), reservation_extensions, delivery_jobs, payments (incl. method cash, is_deposit_card), deposits, refunds, stripe_events, tax_rates, fees, agreement_templates, agreements, agreement_initials, signatures, inspections, inspection_items, inspection_results, inspection_damages, inspection_photos, documents (with reservation_id), number_sequences, settings, users (+ MFA), spatie roles/permissions, activity_log, email_logs (+ stored html), plus Laravel defaults.

**Double-booking protection:** every create/change/assign runs in a transaction that locks the vehicle_classes row (SELECT … FOR UPDATE), re-checks reservations + active holds + blocks + turnaround buffer, then writes. Concurrency test: two customers book the last minivan at once → exactly one wins. Holds expire (15 min setting); a job releases them every minute. Add-on units are held and counted the same way.

## 10. Stripe money flow and counter rules (from Notion I6 — implement exactly)

- **Stripe Payment Element + PaymentIntents** embedded in our design (not hosted Checkout). Our own `PaymentGateway` interface, `StripePaymentGateway` and `FakePaymentGateway` for tests. Idempotency key on every create (e.g. `res:10458:deposit:1`). Metadata: booking number, purpose, environment. One Stripe Customer per customer. Tax calculated by us. PCI SAQ A.
- **At booking:** one card, full rental total, automatic capture, `setup_future_usage=off_session` (card saved for deposit and after-return charges, with consent in the review step).
- **Deposit hold:** separate manual-capture PaymentIntent on the saved card, placed per policy (default at pickup; staff press "Place deposit"; 3-D Secure completed on the iPad if needed). Request extended authorization `if_available`, never assume it; store `capture_before` as `deposits.expires_at`. Long rentals per policy: renew ~24 h before expiry, or charge-and-refund, or limit online length.
- **After return:** charges ≤ hold → partial capture, rest released; no charges → cancel hold; charges > hold → capture full hold + off-session charge for the difference, pay link if that fails.
- **Refunds:** full or partial, reason required; suggested automatically on cancellation and driver rejection per policy.
- **No pickup until paid:** check-out is blocked while balance > $0. Booking shows "Balance $X due" with **Pay on this iPad**, **Send pay link**, and **Record cash payment** (if cash is on). **Owner-only override** "Start pickup anyway" with a required reason, saved (who, when, amount owed, reason), logged, shown on the booking; covers only that amount; staff never see it.
- **Cash** (setting `money.cash_enabled`, off by default, only Owner can turn on): $0.01 up to balance, received-by = signed-in staff (read-only), optional note, saved as payments row method=cash; receipt says "Paid in cash"; only Owner edits/voids with reason; voids excluded from totals.
- **Split the balance across cards** on Manage My Booking and Pay on this iPad: $1 minimum (or the balance if smaller), one PaymentIntent per card, each with its own receipt; paid only at $0; succeeded-webhook handling is idempotent and row-locked; overpayment goes to Refunds to send. Online checkout stays one card for the full total.
- **Deposit on a different card** at pickup via a signed 1-hour link on the counter iPad; becomes the deposit once `requires_capture`, old hold cancelled; pickup waits while it's unfinished.
- **Card-name check:** if more than one card was used, staff tick "Every card is in the renter's or a listed driver's name" before pickup (who/when/count stored; new card = new check).
- Stripe Terminal card reader: awaiting client decision, not built.
- **Webhooks** `/stripe/webhook` (CSRF-exempt, signature verified), stored in `stripe_events` and processed by queued jobs (repeats ignored): payment_intent.succeeded, amount_capturable_updated, payment_failed, requires_action, canceled; charge.refunded, refund.updated, refund.failed; charge.dispute.created/closed; setup_intent.succeeded. A booking is confirmed from the server-side PaymentIntent status, never from the browser alone.
- **Scheduled jobs:** every 15 min place due deposits; hourly renew/alert deposits expiring within 24 h; daily reconcile with Stripe (last 3 days) and show differences on the dashboard.
- **Consistency:** balance = total − payments + refunds and matches everywhere (booking, receipt PDF, dashboard, workspace, Manage My Booking) after webhooks, split cards, cash and refunds. Bookings are never hard-deleted.

## 11. Security, privacy, retention (Notion I8)

License images on a private disk, random names, encrypted before writing, EXIF stripped, JPEG/PNG/HEIC only, shown only through short-lived signed admin routes with permission check and `Cache-Control: no-store`, every view logged; never in email, PDFs, logs or unencrypted backups. Retention per policy (licenses e.g. 30 days after trip closes via daily purge job; abandoned uploads 7 days; webhooks 90 days; email logs 1 year; activity log 2 years). Owner-only customer data export/anonymise. Staff login with required MFA; shorter session + Lock button on the counter iPad; policies on every resource and action; HTTPS, HSTS, CSP (our domain + Stripe only), CSRF, rate limits, honeypot, signed expiring URLs, composer/npm audit in CI, nightly encrypted backups with tested restore.

## 12. The 27 client policies (all settings, all "Needs client approval")

1 Minimum driver age (21 on paper) · 2 Under-25 rules · 3 Insurance wording (renter's own insurance primary under Florida law) · 4 Deposit per vehicle class · 5 When the hold is placed · 6 Rentals longer than the hold window · 7 Deposit release timing · 8 Mileage allowance and overage fee · 9 Fuel / refuel charge · 10 Cancellation and refunds · 11 Late return grace and fees · 12 Damage and cleaning wording · 13 Prohibited uses (smoking, pets, off-road, leaving Florida) · 14 Add-on prices and pricing model · 15 Delivery/collection zones, fees, airport fee, hours, notice · 16 Pickup/return hours and after-hours returns · 17 Min/max rental length (1–30 days on paper) · 18 Turnaround buffer · 19 Payment options · 20 Additional driver fee and limit · 21 License image retention · 22 License check details (decided: staff by hand) · 23 Driver approval timing and what happens if not approved before pickup · 24 Refund if a driver is rejected · 25 Sign online, at pickup, or both · 26 SMS (out at launch) · 27 Taxes and surcharges (FL rental surcharge $2/day on paper; confirm with accountant).

Each rule has a test that changes the setting and checks the effect (e.g. raise min age to 25 → a 23-year-old is blocked). Live Stripe keys are refused while any rule still needs approval (Owner can override).

## 13. Testing (TDD, Notion I9)

Red → green → refactor for every feature. Pest 4 on **MySQL 8.4** (not SQLite). Unit tests for PriceQuote (days, per-day vs per-trip extras with caps, delivery/collection fees, surcharges, under-25, additional drivers, tax rounding — the sample trip must total exactly $387.00), AvailabilityService, DeliveryFeeCalculator (ring distance, ZIP override, outside Florida), DepositPlanner, age/expiry checks. Feature tests for the booking flow with FakePaymentGateway, hold expiry, webhooks with saved Stripe JSON (replays ignored), refunds, emails with the right PDFs, license access logged and denied to the wrong role, retention purge, counter rules (pickup blocked until paid, owner override, cash, split cards, deposit card, card-name check). Filament/Livewire tests for every admin action. Concurrency test. **Pest browser tests (Playwright)**: desktop and phone booking happy path, Manage My Booking, iPad (1180 × 820) check-out and check-in, and one test per Figma prototype flow. Acceptance datasets: all 43 paper-contract items (field exists, saved, printed on PDF) and all 27 rules. Pest `--mutate` on pricing, availability and deposits. Time tests with `travelTo()` incl. Central Time DST edges. CI: Pint, Larastan, full Pest suite, browser tests on main.

## 14. Definition of done

- Destin Rent A Car Figma file: one coherent new brand, one version per screen per device, every screen and state listed above, motion spec, clickable prototypes (homepage, desktop booking, mobile booking, Manage My Booking, admin desktop, iPad counter, iPad inspection). Coastal file untouched.
- Every Figma screen exists in code and matches it; every document and email exists; all tests green; staff can run a full day on staging.
- A short README for me: how to run locally, staging, Stripe test mode with the Stripe CLI, and the list of client decisions still open.

**Start now with Section 1: read the sources, summarize what is in the Destin Rent A Car Figma file, and propose the single brand direction for Stage D1. Then wait for my approval.**

## 15. Airport self-service pickup and return (decided by the owner, Dec 9, 2026)

The office pickup at Miramar Beach stays in person. Airport pickups and returns (VPS, ECP and DTS) are self-service:

1. **Before pickup, everything is done online.** The renter uploads the driver's license and insurance card, staff approve them by hand, the renter signs the agreement online, and the booking is paid in full.
2. **Staff deliver the car.** When the booking is approved, signed and paid, staff get a "Ready to deliver" notification. They park the car at the airport, hide the keys (a lockbox, or in or on the car), and record the parking spot, the key location and any code in the admin.
3. **"Good to go" email.** It is sent only once the license is approved, the agreement is signed and the booking is paid in full, and the staff have recorded the parking details. It says:
   - where the car is (airport, lot, row and spot)
   - the car's make, color and plate
   - where the keys are, and the code
   - how to contact us
4. **Return works in reverse.** The renter parks in the airport lot, leaves the keys in the agreed place and taps "Car dropped off". Before the return the renter gets a drop-off instructions email.
5. **Check and release.** Staff collect the car and do the return inspection. Then the deposit hold is released, minus any charges under agreement term 4.

Figma, on the Documents page:
- emails C13 "Good to go" and C14 "Airport drop-off instructions"
- staff email S06 "Ready to deliver"

Still open with the owner:
- the exact parking and key spot at each airport
- when the deposit hold is placed for an airport pickup, since nobody is at the counter
- whether after-hours airport returns are allowed
- whether a custom address is also self-service

The owner decided that renters do not take photos at self-service pickup or drop-off. Staff do the inspection.
