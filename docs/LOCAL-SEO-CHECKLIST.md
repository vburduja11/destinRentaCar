# Local SEO checklist · Destin Rent A Car

These are the steps the owner has to do by hand. No code can do them, because each one needs a login to an outside account. Do them in this order. Tick each box when it is done.

**One rule above all:** name, address and phone (NAP) must be **exactly the same everywhere**: the website footer, Google, Bing, Apple, Yelp, TripAdvisor and Facebook. Copy them from *Settings › Business details* in the admin, which is also where the website reads them.

| Field | Value (from Settings › Business details, Dec 10) |
|---|---|
| Name | Destin Rent A Car |
| Address | 80 Seascape Dr, Miramar Beach, FL 32550 |
| Phone | (850) 629-9209 |
| Website | https://destinrentacar.com |
| Email | info@destinrentacar.com |

> ⚠️ Fix these placeholders in Settings first, so the wrong ones are never copied anywhere: the **WhatsApp number** is a 555 sample, and the **Facebook and Instagram links** point to example.com. Until they are real, the website leaves them out of its structured data (`sameAs`).

---

## 1. Google Business Profile (most important)

https://business.google.com

- [ ] Claim or verify the listing for the address above. Google usually verifies by video or postcard.
- [ ] **Primary category: "Car rental agency".** Optional extra categories, only if true: "Golf cart dealer" (rentals), "Boat rental service" (pontoon), "Van rental agency", "Truck rental agency" (cargo van).
- [ ] **Service area:** Destin, Miramar Beach, Santa Rosa Beach, 30A, Seaside, Grayton Beach, WaterColor, Fort Walton Beach, Panama City Beach. Use the same list as the website's `areaServed`.
- [ ] **Hours:** the same as *Settings › Business hours*. Add special hours for holidays.
- [ ] **Services:** delivery to your rental, airport pickup (VPS, ECP), office pickup in Miramar Beach. List only the services the website actually offers, as switched on in *Settings › Locations*.
- [ ] **Products:** add all 10 classes. For each one, use the photo from `public/images/fleet/`, the price shown in the admin under *Fleet › Classes*, and a link to its car page:

  | Product | Link |
  |---|---|
  | Toyota Camry (sedan) | /cars/sedan-rental |
  | Ford Mustang (sport car) | /cars/convertible-sports-car-rental |
  | Chrysler Pacifica (minivan) | /cars/minivan-rental |
  | Ford Expedition Max (SUV) | /cars/suv-rental |
  | Jeep Wrangler (SUV) | /cars/suv-rental |
  | Ford Transit Cargo (cargo van) | /cars/cargo-van-rental |
  | Ford Transit Passenger XL (passenger van) | /cars/passenger-van-rental |
  | Titan 6 EV (golf car) | /cars/golf-cart-rental |
  | Mercedes-Benz C-Class | /cars/luxury-car-rental |
  | Bentley Grand Tourer (pontoon boat) | /book |

- [ ] **Booking link** (the "Book" button), tagged with UTM so the visits show up in GA4:
  `https://destinrentacar.com/book?utm_source=google&utm_medium=organic&utm_campaign=gbp`
- [ ] **Website link:** `https://destinrentacar.com/?utm_source=google&utm_medium=organic&utm_campaign=gbp_website`
- [ ] **Photos:** at least 10 to start: the office front, the street sign, every car class, and the key handoff. Add new ones every month; real photos beat stock photos.
- [ ] **Q&A:** post and answer the top questions yourself, word for word from the website FAQ (/faq): minimum age, deposit, debit cards, insurance, airport pickup, after-hours returns.
- [ ] **Posts:** one a week. Ideas: seasonal offers (only approved prices), "golf carts for 30A", "minivans for families arriving at VPS". Each post links to its car or location page.
- [ ] **Review link:** copy it from *Get more reviews › Share review form* and paste it into *Settings › Business details › Google review link*. The trip-complete email then shows "Leave us a Google review" on its own.

## 2. Google Search Console

https://search.google.com/search-console

- [ ] Add the property `https://destinrentacar.com` (Domain property, verified by DNS, is best). If DNS is not possible, use the HTML tag method: paste the code into *Settings › Business details › Google verification*, and the site prints the meta tag.
- [ ] **Submit the sitemap:** `https://destinrentacar.com/sitemap.xml`
- [ ] Use URL Inspection → "Request indexing" for the home page, /cars, /locations and the 8 car and 6 location pages.
- [ ] Check *Pages* for "Not indexed" reasons a week after launch.

## 3. Bing Places and Bing Webmaster Tools

- [ ] https://www.bingplaces.com: import from Google Business Profile, which is the quickest way. Then check that the NAP matches.
- [ ] https://www.bing.com/webmasters: import from Search Console, or verify with *Settings › Bing verification*. Submit the sitemap. Bing also feeds ChatGPT search and Copilot.

## 4. Apple Business Connect (Apple Maps and Siri)

- [ ] https://businessconnect.apple.com: claim the place, then set the same category, hours, photos and website. Add the action link "Book" → `/book?utm_source=apple&utm_medium=organic&utm_campaign=maps`.

## 5. Yelp, TripAdvisor, Facebook and Instagram

- [ ] **Yelp for Business:** claim the listing under the category "Car Rental", using the same NAP and photos.
- [ ] **TripAdvisor:** list the business under *Transportation › Car rentals*, or claim the existing listing.
- [ ] **Facebook page and Instagram business profile:** use the same NAP and the booking link with `utm_source=facebook` or `utm_source=instagram`. Then **paste the real page links into Settings**, so they appear in the footer and in `sameAs`.

## 6. Local citations (Destin and Walton County)

Use the same NAP on every one of these. List only those you can verify:

- [ ] Visit South Walton (visitsouthwalton.com) partner listing
- [ ] Destin–Fort Walton Beach CVB (destinfwb.com) "Getting around" or transportation listing
- [ ] Destin Area Chamber of Commerce member directory
- [ ] Walton Area Chamber of Commerce member directory
- [ ] Visit Panama City Beach transportation listing (the site delivers to PCB and serves ECP)
- [ ] VPS and ECP airport websites: ask about the "ground transportation / off-airport rental" pages
- [ ] Data aggregators: Data Axle, Foursquare and Neustar Localeze feed many smaller directories

## 7. Reviews (ongoing)

- [ ] Paste the Google review link into Settings (see step 1). Every finished trip then asks for a review by email.
- [ ] Reply to every review within 2 days, good or bad. Use the customer's first name and never share booking details.
- [ ] Never offer discounts for reviews and never write fake ones: both break Google's rules.
- [ ] Reviews only go on the website once there are real ones to show, approved by the owner. The site does **not** print star ratings in its structured data today, because there are none to cite.

## 8. Analytics (optional)

- [ ] Create a GA4 property and paste the Measurement ID (`G-…`) into *Settings › Business details › GA4 ID*. GA4 loads only after a visitor taps "Accept" on the cookie banner. These events are already sent: `search`, `select_item`, `begin_checkout`, `purchase` (with value), `click_call` and `click_whatsapp`.
- [ ] In GA4, mark `purchase` and `click_call` as key events.

## 9. Facts the website needs from the owner

The pages leave these facts out until they are set, so nothing is guessed:

- [ ] Drive miles and minutes from VPS and ECP to the office (*Settings › Locations*, one field each)
- [ ] Office latitude and longitude (for `geo` in the structured data and the map pin)
- [ ] Golf cart street rules for Walton County (*Website answers*)
- [ ] The licence needed for the 15-passenger van (*Website answers*). The old site says 12 seats in one place and "up to 15" in another: confirm which is right.
- [ ] Ford Mustang: is it a convertible? The page address says "convertible-sports-car-rental", as on the old site, but no text claims it is one.
- [ ] Insurance and damage texts: the current ones are SAMPLE and need an attorney's review before they are shown as answers.
