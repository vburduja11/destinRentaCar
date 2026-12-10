# Questions for the owner

Every value that is still a **sample** or **"Needs client approval"**, grouped by topic. Each one says where it is used and what customers see while it is empty.

**How to answer.**
- Values in Settings: in admin, go to **Settings › Needs approval**. The **"Needs client approval"** filter is on by default and lists only unanswered values. Type the answer, tap **Save**, then switch on **Approve** (Owner only; a Manager can edit but not approve).
- Cars and places: they live under **Fleet** and **Settings › Places**.
- Wording marked *attorney*: a Florida attorney must write it; the current text is a placeholder that starts with "SAMPLE".

**About the samples.**
- Sample values come from `SamplePricesSeeder`, `BusinessSampleSeeder` and `AirportHandoffSampleSeeder`.
- They only fill empty settings, never overwrite an answer and never run in production.
- On the live site an unanswered value is **empty**. The page leaves that sentence out, or says "Call or text us", rather than guessing.

Last checked: December 10, 2026.

---

## 1. Business identity and contact

| # | Question | Sample now | Where it is used | While it is empty |
|---|---|---|---|---|
| 1.1 | **Legal business name** (as registered with Florida Sunbiz) | `Destin Rent A Car LLC` (sample) | Rental agreement and invoice PDFs (header), structured data for Google (`legalName`) | PDFs show only "Destin Rent A Car"; Google gets no legal name |
| 1.2 | **WhatsApp number** | `(555) 555-0142` (fictional) | Contact buttons on the site (help sheet, mobile "More" menu) | The WhatsApp button is hidden; phone and email stay |
| 1.3 | **Facebook page link** | `example.com` placeholder | Footer social icons, mobile "More" menu, Google structured data (`sameAs`) | The Facebook icon is hidden |
| 1.4 | **Instagram page link** | `example.com` placeholder | Footer social icons, mobile "More" menu, Google structured data (`sameAs`) | The Instagram icon is hidden |
| 1.5 | Google review link | empty | "Write a review" button in the trip-complete email | The email has no review button |
| 1.6 | Google Analytics 4 ID, Search Console and Bing codes | empty | Loaded only after a visitor accepts cookies; verification meta tags | No analytics and no verification tag |

## 2. Airports

| # | Question | Now | Where it is used | While it is empty |
|---|---|---|---|---|
| 2.1 | **How do renters get the keys at VPS, ECP and DTS?** The public pages now say *"When you land, one of our team gives you the keys"* (your request of Dec 10). The admin and emails were built for **self-service**: the car is parked, and an email gives the lot, row, spot and the key spot. Which is right: a team member meets every renter, self-service, or both? | Public pages: team member. Emails: self-service | Airport pages, `/delivery`, `/llms.txt`, the FAQ and the "good to go" and drop-off emails | — (the answer decides which wording stays) |
| 2.2 | **Where we park** at each airport (lot, row, spot), **where the keys are** and the **drop-off spot**. Kept private: these are never shown on public pages. | Sample: "Short-term lot…", lockbox (`AirportHandoffSampleSeeder`) | Only the private airport emails to a paid, approved renter (`AirportEmails`) | Email says "the key spot you found them in"; staff fill the spot per booking |
| 2.3 | **Drive time and miles from our office** to each airport | empty | Place pages under the map: "9 miles, about a 15-minute drive" | The drive line is left out |
| 2.4 | **Airport fee each way** (VPS, ECP, DTS) | Sample: VPS $60, ECP $95, DTS $35 | Price lines when booking, the FAQ | Booking shows "Shown at booking"; public pages no longer show fees |
| 2.5 | **After-hours airport returns:** allowed? | empty | Rule 16, drop-off email | "Call or text us" |
| 2.6 | **Deposit hold timing for airport pickups** (the renter is not at a counter) | Sample: 24 hours before pickup | Rule 5, deposit scheduler | Uses the general rule 5 timing |

## 3. Office and map

| # | Question | Now | Where it is used | While it is empty |
|---|---|---|---|---|
| 3.1 | **Office map coordinates** (latitude, longitude of 80 Seascape Dr: the exact parking/entrance spot) | empty | Google structured data (`geo`), so Google Maps pins the office correctly | No `geo` in the structured data; Google uses the address only |
| 3.2 | Delivery hours and notice | Sample: 8 AM – 6 PM every day, 24 hours' notice | `/delivery`, booking | `/delivery` says "Call or text us to plan a delivery" |
| 3.3 | Address delivery zones and fees (under 10 mi, 10–25 mi, 25–50 mi) | Sample: $35, $60, $95 each way | Booking a custom address | A ZIP outside a zone gets "call for a quote" |

## 4. Cars

| # | Question | Now | Where it is used | While it is empty |
|---|---|---|---|---|
| 4.1 | **Ford Transit Passenger XL: 12 or 15 seats?** The live site's description says "up to 15 passengers"; the spec sheet we copied says 12. | 12 seats | Car cards, `/cars/passenger-van-rental`, the booking filter by seats | — (set it under Fleet) |
| 4.2 | **Is the Ford Mustang a convertible?** It is on the "Convertible & Sports Car" page. | Listed as a sports car, 4 seats, 3 doors | `/cars/convertible-sports-car-rental`, page title and description | — |
| 4.3 | **Passenger van: which license does a renter need?** (A 15-passenger van may need more than a regular license.) | empty | FAQ, passenger van page ("Which license do I need?") | "Ask us before you book: call or text (850) 629-9209." |
| 4.4 | **Golf cart street rules in Walton County:** where renters may drive it | empty | FAQ, golf cart page ("Where can I drive a golf cart?") | "Street rules depend on the road and the county. Call or text us before you drive." |

## 5. Legal wording (attorney)

| # | Question | Now | Where it is used | While it is empty |
|---|---|---|---|---|
| 5.1 | **Insurance wording** (rule 3): whose insurance is primary, what proof is needed | `SAMPLE:` placeholder | Rental agreement (initialled term "Your own insurance is primary"), FAQ, `/llms-full.txt` | The agreement term has no wording behind it; the FAQ leaves the answer out |
| 5.2 | **Damage wording** (rule 12): how damage is assessed and charged | `SAMPLE:` placeholder | Rental agreement (initialled term "Damage and cleaning") | The agreement term has no wording behind it |
| 5.3 | Rental terms, privacy and cancellation pages | `SAMPLE` legal texts | `/terms`, `/privacy`, `/cancellation`, agreement PDF | — (the attorney replaces them) |

## 6. Money: fees, deposit and tax

| # | Question | Sample now | Where it is used | While it is empty |
|---|---|---|---|---|
| 6.1 | **Daily prices per car** | From destinrentacar.com ($79 Camry … $499 Bentley) | Booking, and the "from" price on car pages, worked out from cars in stock | — |
| 6.2 | **Deposit hold** (rule 4) | $250 (owner, Dec 9) | Booking, deposit at pickup, FAQ | Booking can't place a hold |
| 6.3 | **Sales tax** (rule 27) | 7%: Florida 6% + 1% Walton County (owner, Dec 9) | Every quote, return charges | No tax line |
| 6.4 | Florida rental surcharge and Vehicle License Recovery Fee | $2/day each (sample) | Quotes | Line left out |
| 6.5 | **Late return fee** (rule 11) and grace period | $25 per hour after 60 minutes | Return check-in (`ReturnCompare`), FAQ | No late fee is charged; FAQ leaves it out |
| 6.6 | **Refund when a driver is rejected** (rule 24) | Full refund and the hold released (sample, QA fix) | Staff "Reject driver" action | Staff can't reject until it is set ("Set the refund… in rule 24 first") |
| 6.7 | Cancellation (rule 10) | Free up to 48 h, 50% after, no refund for a no-show | Manage My Booking, FAQ, terms | "Call us to cancel" |
| 6.8 | Young-driver fee (rule 2), minimum age (rule 1) | Under 25 not offered; minimum age 21 | Booking age check, FAQ | — |
| 6.9 | Mileage (rule 8) | 600 miles a day, $2.50 per extra mile | Quotes, return charges, FAQ | Unlimited miles is not claimed; line left out |
| 6.10 | Fuel and refuel charge (rule 9) | Full to full, $60 flat | Return charges, FAQ | Line left out |
| 6.11 | Cleaning fee (rule 12) | $150 | Return charges | Not charged |
| 6.12 | After-hours return fee (rule 16) | Allowed with a $50 fee | Return booking, FAQ | "Call or text us" |
| 6.13 | Additional drivers (rule 20) | $10 per day, up to 2 | Booking | Extra drivers not offered online |
| 6.14 | Extras (rule 14) | Child seat $12, beach chairs, cooler, umbrella $10 per day | Booking extras step | "Price on request" |

## 7. Operations

| # | Question | Sample now | Where it is used |
|---|---|---|---|
| 7.1 | Turnaround buffer between rentals (rule 18) | 120 minutes | Availability |
| 7.2 | Driver approval target and what happens if not approved by pickup (rule 23) | 2 hours; check at the counter | Staff reminders |
| 7.3 | How long pay links last | 72 hours | Emailed pay and deposit links |
| 7.4 | Signing (rule 25) | Online or at the counter | Booking, pickup |

---

When every row is answered and approved, the admin shows **27 of 27 approved**. At that point the Stripe live-key guard allows live keys (until then it refuses them unless the Owner sets the documented override). `make prod-check` checks the server side; see `docs/DEPLOY.md`.
