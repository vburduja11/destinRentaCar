# SEO content plan: local topic clusters

Twenty local searches people make before renting a car on the Emerald Coast. Each one has a target page, the search intent and the internal links that tie it into its cluster.

**Before you publish:**

- **Facts:** use only the facts in Settings. Anything not set stays marked **Needs client approval**, and that includes drive times, prices, fees, rules and insurance.
- **Author:** a guide needs a real author (Agency › Authors) before it can be published.
- **Drafts:** the first three guides are drafts in Agency › Guides & pages (`php artisan db:seed --class=GuideDraftsSeeder`).

## Clusters

| Cluster | Hub page | Spokes |
|---|---|---|
| A. Airports | `/locations` | VPS, ECP, DTS place pages, airport guides |
| B. Car types | `/cars` | the 8 car type pages and the car guides |
| C. Beach towns | `/delivery` | Destin, Miramar Beach and 30A pages, town guides |
| D. Rules and money | `/faq` | cancellation, deposit, age and license guides |

## The 20 topics

| # | Search (target keyword) | Intent | Target page | Type | Internal links | Status |
|---|---|---|---|---|---|---|
| 1 | car rental Destin airport VPS | Transactional | `/guides/car-rental-destin-airport-vps` → `/locations/destin-fort-walton-beach-airport-vps` | Guide | VPS page, `/delivery`, `/how-it-works`, `/book` | **Draft** |
| 2 | rent a convertible Destin | Transactional | `/guides/rent-a-convertible-in-destin` → `/cars/convertible-sports-car-rental` | Guide | sports car page, `/locations/30a`, `/faq`, `/book` | **Draft** |
| 3 | Destin to 30A | Informational | `/guides/destin-to-30a-by-car` → `/locations/30a` | Guide | 30A page, `/locations/destin`, `/delivery`, `/cars/golf-cart-rental` | **Draft** |
| 4 | golf cart rental rules Walton County | Informational | `/guides/golf-cart-rules-walton-county` → `/cars/golf-cart-rental` | Guide | golf cart page, `/faq`, `/locations/30a` | Needs the owner's street rules first (Business details › Golf cart street rules) |
| 5 | 15-passenger van rental Florida | Transactional | `/cars/passenger-van-rental` (+ guide) | Guide | van page, `/faq` (license), `/delivery` | Seats question open (12 vs 15) in OWNER-QUESTIONS §4 |
| 6 | car rental Panama City Beach airport ECP | Transactional | `/locations/northwest-florida-beaches-airport-ecp` | Page tune-up | ECP page, `/delivery`, `/book` | Page exists |
| 7 | Destin Executive Airport car rental DTS | Transactional | `/locations/destin-executive-airport-dts` | Page tune-up | DTS page, `/how-it-works` | Page exists |
| 8 | car rental Miramar Beach FL | Transactional | `/locations/miramar-beach` | Page tune-up | office page, `/contact`, `/book` | Page exists |
| 9 | minivan rental Destin | Transactional | `/cars/minivan-rental` | Page tune-up | minivan page, `/delivery`, `/faq` | Page exists |
| 10 | SUV rental Destin FL | Transactional | `/cars/suv-rental` | Page tune-up | SUV page, `/locations/30a` | Page exists |
| 11 | rental car delivery to hotel Destin | Transactional | `/delivery` | Guide | `/delivery`, town pages, `/book` | |
| 12 | car rental Santa Rosa Beach | Transactional | `/locations/30a` | Guide | 30A page, `/delivery` | |
| 13 | do I need a rental car in Destin | Informational | `/guides/do-i-need-a-car-in-destin` | Guide | `/cars`, `/delivery`, `/locations` | |
| 14 | car rental deposit Destin debit card | Informational | `/faq` | Guide | `/faq`, `/legal/cancellation` | Deposit and payment methods from Settings only |
| 15 | under 25 car rental Destin | Informational | `/faq` | Guide | `/faq`, `/legal/terms` | Age rule from Settings (rule 7) |
| 16 | cargo van rental Destin moving | Transactional | `/cars/cargo-van-rental` | Guide | cargo van page, `/book` | |
| 17 | luxury car rental Destin wedding | Transactional | `/cars/luxury-car-rental` | Guide | luxury page, `/delivery` | |
| 18 | Destin spring break car rental | Seasonal | `/guides/spring-break-car-rental-destin` | Guide | `/cars`, `/faq` (age), `/book` | Publish by Jan 31 |
| 19 | VPS to Destin how far | Informational | `/guides/vps-to-destin` → VPS page | Guide | VPS page, `/locations/destin` | Drive times from Settings › Places only |
| 20 | Seaside FL parking and getting around | Informational | `/guides/seaside-fl-getting-around` → `/locations/30a` | Guide | 30A page, golf cart page | |

## Writing rules (AI answer optimization)

1. **The opening:** start with a 40–60 word direct answer in the **Direct answer** field. It shows first on the page, and Google and AI assistants quote it.
2. **Headings:** write them as the questions people ask, for example `## How far is VPS from Destin?`.
3. **Facts:** use only facts from Settings and link to the page that owns each fact. Prices change, so link to the car page instead of writing a price.
4. **FAQ:** add 3–5 FAQ blocks per guide. They become FAQPage schema.
5. **Links:** accept the internal-link suggestions under the editor, and link back to the hub page.
6. **Dates:** set **Last updated** whenever a fact changes. Pages older than 6 months show in the weekly report.
