# Agency SEO guide

This is for the agency that runs SEO, marketing and the technical side of destinrentacar.com. The owner handles operations (bookings, fleet, prices and rules) and does not see the Agency area.

## 1. Access

The **Agency** role sits above Owner. You can only get it from the command line or the seeder. It is never offered on the owner's Staff screen, and agency accounts are hidden from the owner's staff list.

```bash
php artisan agency:grant someone@agency.example          # the user must exist (invite them first, or use the seeder)
php artisan agency:grant someone@agency.example --revoke
```

You can also set it in `.env` (never committed). `db:seed` then creates the login:

```
AGENCY_NAME="Agency"
AGENCY_EMAIL=...
AGENCY_PASSWORD=...
```

Owner, manager and counter staff get a 403 on every `/admin/agency/*` page. The tests in `tests/Feature/Agency/AgencyAccessTest.php` check this.

## 2. What is in Admin › Agency

| Page | What it does |
|---|---|
| **SEO health** | Checks every public page: title and description lengths, duplicates, one H1, canonical, schema, alt text, internal links. It runs daily at 05:00 (Chicago time), or with **Run check now**. It also includes the **NAP check**, which compares the name, address and phone in the footer, the schema, the contact page and llms.txt. |
| **Page SEO** | Overrides for each page: title (max 70), meta description (max 200), share image, canonical, noindex, H1 and the intro (the direct answer). Every empty field falls back to the generated text. The live Google preview and the character counters update as you type. Saving pings IndexNow. |
| **Redirects** | 301 or 302, with a hit count for each. Loops, self-redirects and moving `/` are refused. The query string is passed on. |
| **404 log** | Public 404s with hits and first and last seen. Admin, asset and probe requests are skipped. **Create redirect** opens Redirects with the path filled in and clears the 404 when you save. |
| **Guides & pages** | Markdown editor, slug, direct answer, FAQ blocks, target keyword, author, published date and "last updated" date. Under the editor you get internal-link suggestions. Guides live at `/guides/{slug}` and pages at `/{slug}`. |
| **Authors** | A real person with a bio, job title, photo and profile links. Each author has a public page at `/authors/{slug}`. A guide cannot be published without an author (E-E-A-T). |
| **Search settings** | GA4 ID, Google and Bing verification codes, IndexNow key (**Generate**), Google review link, Google Business Profile URL, other profiles (sameAs), areas served, price range, map pin, Google rating, the delivery fees row in the facts tables, extra robots.txt lines and extra llms.txt text. |
| **Google Business Profile** | A checklist, plus the exact text to copy from the site (name, address, phone, hours, services, airports, top FAQs). This keeps the profile and the site saying the same thing. |
| **Audit log** | Every change to settings, SEO, redirects, guides and roles: who made it and when. |

## 3. What happens automatically

- **Schema:**
  - AutoRental (LocalBusiness) on every page, with address, geo, hours, areaServed, priceRange, sameAs and hasMap.
  - BreadcrumbList on every page.
  - Car pages and place pages get Product/Offer and Place.
  - Guides get Article, FAQPage and BreadcrumbList.
  - Author pages get Person.
- **Rating:** `aggregateRating` and the rating in the footer show only when **both** the rating value and the review count are set in Search settings. Copy them from the real Google profile. Never invent them.
- **Sitemap:** `/sitemap.xml` lists every indexable page with its own lastmod and car photos (image sitemap). Noindex pages and pages whose canonical points elsewhere are left out.
- **robots.txt:** private areas are blocked and AI crawlers are allowed. Your extra lines are added under "# Added by the agency".
- **llms.txt and llms-full.txt:** built from Settings, so they never go stale. They include published guides and pages, plus your extra text.
- **IndexNow:** a ping goes out when a guide or page is published, changed, unpublished or deleted, and when a Page SEO override is saved. This needs a key in Search settings. The key file is at `/indexnow-key.txt`.
- **AI answers:** every key page opens with a 40–60 word direct answer, a facts table (price from, deposit, minimum age, office pickup, airports) and a "Last updated" date. Section headings are written as questions.
- **Owner's rule:** the site shows only the automatic "from" price. Fees, payment steps and airport key details stay off public pages, so the deposit appears only on the FAQ and How it works pages.
- **Review request:** after a good return (no return charges, nothing kept from the deposit), the renter gets one email asking for a Google review. It is sent only once the Google review link is set.

## 4. Monitoring

**Weekly report, Monday 07:00 (Chicago time).** It covers:

- SEO health issues
- 404s
- new redirects
- pages with no visits in 28 days
- real-visitor Core Web Vitals on phones (75th percentile, against the budget)
- pages not updated for 6 months

It goes to every active Agency account plus the addresses in `AGENCY_REPORT_TO` (in `.env`, comma-separated). It is never sent to the owner unless you list them there.

```bash
php artisan agency:weekly-report     # send it now
```

**Dashboard feed (your own dashboard).** This is a read-only JSON feed with the same numbers as the email. It contains no personal data.

```bash
curl -H "Authorization: Bearer $AGENCY_FEED_TOKEN" https://destinrentacar.com/agency-feed/seo.json
```

- **Turning it on:** set `AGENCY_FEED_TOKEN` (at least 24 characters, e.g. `php -r "echo bin2hex(random_bytes(24));"`) in the production `.env`. Without it the feed returns 404. A wrong token returns 401, and requests are limited to 30 a minute.
- **Calling it:** call it from your server, never from browser JavaScript, or the token is exposed.
- **What it returns:** `site`, `generated_at`, `health_checked_at`, `budget`, `views_28_days`, `health`, `not_found`, `redirects`, `no_traffic` (null until there are 28 days of data), `vitals` and `stale`.

**Core Web Vitals budget.** On phones:

- LCP < 2.0 s
- CLS < 0.05
- INP < 200 ms

How it is checked:

- **Real visitors:** they send LCP, CLS and INP to `/_vitals` using the `web-vitals` library. Nothing personal is sent.
- **CI:** CI runs Lighthouse with `lighthouse-budget.json` and fails the build when mobile LCP, CLS or TBT goes over budget. TBT stands in for INP because a lab run has no real clicks.

**Data kept:** Web Vitals samples for 90 days and page counts for 400 days. The count records the page and day only: no cookies, no IP, and bots and staff are not counted.

## 5. Setting up outside the code

1. **Google Business Profile:** claim and verify it, then work through the checklist page. Paste the profile URL into Search settings.
2. **Google Search Console:** add the property and paste the verification code (content of the `google-site-verification` meta tag) in Search settings. Then submit `/sitemap.xml`.
3. **Bing Webmaster Tools:** paste the `msvalidate.01` code, submit the sitemap, and turn on IndexNow there.
4. **IndexNow:** press **Generate** in Search settings and save.
5. **Review link:** in Google Business Profile, open **Ask for reviews**, copy the link and paste it into Search settings.
6. **GA4:** paste the Measurement ID (`G-…`) in Search settings. The site's content security policy already allows it.
7. **Rating:** once the profile has reviews, enter the real rating and review count. Update them monthly.

## 6. Content

See `docs/SEO-CONTENT-PLAN.md` for the 20 local topics.

- **Drafts:** the first three are drafts in Guides & pages. Every fact marked **Needs client approval** must be confirmed by the owner before you publish.
- **Facts:** never invent prices, fees, drive times, insurance or legal terms.
