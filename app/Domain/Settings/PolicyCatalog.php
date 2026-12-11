<?php

namespace App\Domain\Settings;

use App\Domain\Inspections\InspectionChecklist;
use App\Domain\Settings\SettingGroup as G;
use App\Domain\Settings\SettingType as T;
use InvalidArgumentException;

/**
 * The 27 open client policies (Notion page G, spec section 12) plus business
 * details and system switches.
 *
 * Defaults come only from what is written down: the client's paper form, the
 * spec, and the decisions of Dec 9, 2026 (Notion build hub). Never invent a
 * price, fee, insurance product or legal term here: leave it null, and it
 * shows as "Not configured" until the owner fills it in.
 */
final class PolicyCatalog
{
    /** @var array<int, Rule>|null */
    private static ?array $rules = null;

    /** @return array<int, Rule> keyed by rule number 1–27 */
    public static function rules(): array
    {
        return self::$rules ??= self::build();
    }

    /**
     * Default parking and key spot per airport (spec section 15). Staff can change both on each booking.
     *
     * @return list<RuleField>
     */
    private static function airportHandoffFields(): array
    {
        $fields = [];
        foreach (['vps' => 'VPS', 'ecp' => 'ECP', 'dts' => 'DTS'] as $code => $name) {
            $fields[] = new RuleField("delivery.{$code}_parking", "{$name}: where we park", T::Text, help: 'Default lot, row and spot. Staff confirm the exact spot for each booking.', required: false, awaitingOwner: true);
            $fields[] = new RuleField("delivery.{$code}_key_spot", "{$name}: where the keys are", T::Text, help: 'Default key spot, such as a lockbox or a place in the car. Codes are entered per booking, never here.', required: false, awaitingOwner: true);
            $fields[] = new RuleField("delivery.{$code}_dropoff", "{$name}: drop-off", T::Text, help: 'Where renters park and leave the keys on return. Goes in the drop-off instructions email.', required: false, awaitingOwner: true);
        }

        return $fields;
    }

    public static function rule(int $number): Rule
    {
        return self::rules()[$number] ?? throw new InvalidArgumentException("No rule {$number}.");
    }

    public static function ruleForKey(string $key): ?Rule
    {
        foreach (self::rules() as $rule) {
            if (in_array($key, $rule->keys(), true)) {
                return $rule;
            }
        }

        return null;
    }

    /** @return list<RuleField> every stored value: rule fields, business details, system */
    public static function allFields(): array
    {
        $fields = [];
        foreach (self::rules() as $rule) {
            array_push($fields, ...$rule->fields);
        }

        return [...$fields, ...self::businessFields(), ...self::systemFields(), ...self::operationsFields(), ...self::agencyFields()];
    }

    /** @return list<RuleField> Settings › Operations (QA item 14): pay link timing and the inspection checklist. */
    public static function operationsFields(): array
    {
        return [
            new RuleField('booking.pay_link_hours', 'Pay links last', T::Integer, 72,
                'Emailed pay links and deposit-card links stop working after this. Sample: 72 hours (one Notion note says 24).',
                unit: 'hours', min: 1, max: 168, group: G::Booking, awaitingOwner: true),
            new RuleField('inspections.checks', 'Quick checks on the iPad', T::MultiChoice, array_keys(InspectionChecklist::CHECKS),
                'From the paper form, page 3. Untick what staff should not be asked.', options: InspectionChecklist::CHECKS, group: G::Trip),
            new RuleField('inspections.areas', 'Condition areas on the iPad', T::MultiChoice, array_keys(InspectionChecklist::AREAS),
                'Each area is rated good, fair or poor at pickup and return.', options: InspectionChecklist::AREAS, group: G::Trip),
        ];
    }

    public static function field(string $key): RuleField
    {
        foreach (self::allFields() as $field) {
            if ($field->key === $key) {
                return $field;
            }
        }

        throw new InvalidArgumentException("Unknown setting [{$key}].");
    }

    public static function groupFor(string $key): G
    {
        $field = self::field($key);

        if ($field->group !== null) {
            return $field->group;
        }

        return self::ruleForKey($key)->group ?? G::System;
    }

    /** @return list<RuleField> Business details page (Settings › Business details). */
    public static function businessFields(): array
    {
        $b = fn (string $key, string $label, mixed $default = null, ?string $help = null) => new RuleField($key, $label, T::Text, $default, $help, required: false, group: G::Business);

        return [
            $b('business.name', 'Business name', 'Destin Rent A Car'),
            $b('business.legal_name', 'Legal company name', null, 'Printed on agreements and invoices, with the Miramar Beach address below (as on destinrentacar.com).'),
            $b('business.address_line1', 'Street address', '80 Seascape Dr'),
            $b('business.city', 'City', 'Miramar Beach'),
            $b('business.state', 'State', 'FL'),
            $b('business.zip', 'ZIP code', '32550'),
            $b('business.phone', 'Phone', '(850) 629-9209'),
            $b('business.email', 'Email', 'info@destinrentacar.com'),
            $b('business.website', 'Website'),
            $b('business.whatsapp', 'WhatsApp number'),
            $b('business.facebook_url', 'Facebook page'),
            $b('business.instagram_url', 'Instagram page'),
            // Website answers (SEO): shown on the FAQ and car pages; empty = "call or text us", never guessed.
            $b('site.golf_cart_rules', 'Golf cart street rules', null, 'Where renters may drive the golf cart in Walton County. Shown on the FAQ and the golf cart page.'),
            $b('site.passenger_van_license', 'Passenger van license', null, 'Which license a renter needs for the passenger van. Shown on the FAQ and the van page.'),
            $b('numbering.booking_prefix', 'Booking number prefix', 'DRC-', 'Example: DRC-10458'),
            $b('numbering.agreement_prefix', 'Agreement number prefix', 'RA-', 'Example: RA-10458'),
            $b('numbering.invoice_prefix', 'Invoice number prefix', 'INV-', 'Example: INV-2027-0458'),
        ];
    }

    /** GBP checklist items (Agency › Google Business Profile). */
    public const GBP_CHECKLIST = [
        'claimed' => 'Profile claimed and verified',
        'name' => 'Name exactly as on the website (no extra keywords)',
        'address' => 'Address and service area match the website',
        'phone' => 'Phone matches the website',
        'website' => 'Website link set to the home page',
        'hours' => 'Hours match Settings › Business hours (and holiday hours)',
        'category' => 'Primary category: Car rental agency',
        'categories' => 'Extra categories that are true (e.g. Van rental agency, Golf cart dealer only if you sell)',
        'services' => 'Services listed: each car type, airport delivery, address delivery',
        'description' => 'Business description written (750 characters, no links)',
        'photos' => 'Photos: storefront, every car type, team, the office inside (10+)',
        'logo_cover' => 'Logo and cover photo',
        'posts' => 'A post in the last 7 days (offer, update or event)',
        'qa' => 'Q&A: top FAQ questions asked and answered',
        'reviews' => 'Review link copied into Agency › Search settings',
        'replies' => 'Every review replied to',
        'booking' => 'Booking link set to /book',
    ];

    /** @return list<RuleField> Agency › Search settings (SEO phase 2): Agency only, never shown to the owner. */
    public static function agencyFields(): array
    {
        $t = fn (string $key, string $label, ?string $help = null) => new RuleField($key, $label, T::Text, null, $help, required: false, group: G::Business);

        return [
            $t('seo.ga4_id', 'Google Analytics 4 ID', 'G-XXXXXXX. Analytics load only after a visitor accepts cookies.'),
            $t('seo.google_verification', 'Google Search Console code', 'The content of the google-site-verification meta tag.'),
            $t('seo.bing_verification', 'Bing Webmaster code', 'The content of the msvalidate.01 meta tag.'),
            $t('seo.indexnow_key', 'IndexNow key', '8–128 letters, numbers or dashes. Bing, Yandex and others (and ChatGPT search through Bing) are told about new and changed pages.'),
            $t('business.google_review_url', 'Google review link', 'The "Ask for reviews" link from the Google Business Profile. Used in the review email after a good return.'),
            $t('seo.gbp_url', 'Google Business Profile (Maps) link', 'Shown as "Open in Google Maps" on the contact page and listed in sameAs.'),
            $t('seo.same_as', 'Other profiles', 'One URL per line (Yelp, TripAdvisor, YouTube…). Listed in sameAs.'),
            $t('seo.area_served', 'Areas served', 'One place per line. Empty = the owner\'s list (Destin, Miramar Beach, 30A…).'),
            $t('seo.price_range', 'Price range', 'Empty = worked out from the fleet ("$45–$499 per day").'),
            $t('seo.latitude', 'Office latitude', 'Only if the office place has no coordinates. Example: 30.3790'),
            $t('seo.longitude', 'Office longitude', 'Example: -86.3610'),
            $t('seo.rating_value', 'Google rating', 'Only a real rating, e.g. 4.9. Empty = no rating anywhere on the site.'),
            $t('seo.rating_count', 'Number of Google reviews', 'Only the real number, e.g. 212.'),
            new RuleField('seo.facts_delivery_fees', 'Show delivery fees in the facts tables', T::Boolean, false,
                'Off by default: the owner asked for no fees on the public pages (Dec 10).', required: false, group: G::Business),
            $t('seo.robots_extra', 'Extra robots.txt lines', 'Added at the end of robots.txt.'),
            $t('seo.llms_extra', 'Extra llms.txt notes', 'Markdown added to llms.txt and llms-full.txt (facts only).'),
            new RuleField('seo.gbp_checklist', 'Google Business Profile checklist', T::MultiChoice, [], options: self::GBP_CHECKLIST, required: false, group: G::Business),
        ];
    }

    /** @return list<RuleField> */
    public static function systemFields(): array
    {
        return [
            new RuleField('booking.hold_minutes', 'Checkout hold (minutes)', T::Integer, 15, 'How long a car is held while the customer checks out.', unit: 'minutes', min: 5, max: 60, group: G::Booking),
            new RuleField('system.live_keys_override', 'Allow live Stripe keys before every rule is approved', T::Boolean, false, required: false, ownerOnly: true, group: G::System),
            new RuleField('system.live_keys_override_reason', 'Reason for the override', T::Text, null, required: false, ownerOnly: true, group: G::System),
        ];
    }

    /** @return array<int, Rule> */
    private static function build(): array
    {
        $day = ['day' => 'Per day', 'trip' => 'Per trip'];

        $rules = [
            new Rule(1, G::Drivers, 'Minimum driver age',
                'How old must the main driver be?',
                'The paper form says 21. Younger drivers are blocked at booking and at the counter.',
                'A :below-year-old sees "Main driver must be :value or older" on the Drivers step. Tested automatically.',
                [new RuleField('drivers.min_age', 'Minimum age', T::Integer, 21, presets: [21, 23, 25], unit: 'years', min: 16, max: 99)]),

            new Rule(2, G::Drivers, 'Under-25 rules',
                'Do drivers under 25 pay extra or have limits?',
                'For now there is no young-driver fee. Pick a fee or class limits only if the owner wants them.',
                'A young-driver fee or class limit shows on the Vehicle and Drivers steps and in the price summary.',
                [
                    new RuleField('drivers.under_25_rule', 'Drivers under 25', T::Choice, 'not_offered', options: [
                        'not_offered' => 'Same rules as everyone',
                        'surcharge' => 'Add a young-driver fee',
                        'limit_classes' => 'Only some vehicle classes',
                    ]),
                    new RuleField('drivers.under_25_fee_cents', 'Young-driver fee per day', T::Money, required: false),
                    new RuleField('drivers.young_driver_age', 'Show the young-driver notice below', T::Integer, 25, presets: [21, 25],
                        help: 'Drivers younger than this see what this rule says on the Drivers step (input checks, Dec 10).', unit: 'years', min: 16, max: 99),
                ]),

            new Rule(3, G::Drivers, 'Insurance wording',
                'What do we tell renters about insurance?',
                "Under Florida law the renter's own insurance is primary. The exact wording needs the owner and a Florida attorney.",
                'The wording shows on the Review step, the agreement and the confirmation email. Every renter must have their own active auto insurance: insurer, policy number, end date and a photo of the card before checkout (owner, Dec 10). We do not sell or provide coverage.',
                [
                    new RuleField('insurance.wording', 'Insurance wording', T::Text),
                ]),

            new Rule(4, G::Money, 'Deposit per class',
                'How much is the security deposit hold?',
                'One amount for every car for now. Each vehicle class can set its own amount once the fleet is set up.',
                'The hold amount on the Payment step, the deposit hold receipt and the counter screen.',
                [new RuleField('money.deposit_default_cents', 'Deposit hold', T::Money, 25000,
                    help: '$250 for every car, the usual amount for local rentals (owner, Dec 9). A class can set its own.')]),

            new Rule(5, G::Money, 'When the hold is placed',
                'When do we place the deposit hold on the card?',
                'The design places it at pickup. Card holds last about 7 days, so pickup keeps it valid for most trips.',
                'When staff are asked to place the hold, and what the Payment step tells the customer.',
                [
                    new RuleField('money.deposit_timing', 'Place the hold', T::Choice, 'at_pickup', options: [
                        'at_pickup' => 'At pickup',
                        'before_pickup' => 'A set number of hours before pickup',
                        'at_booking' => 'At booking',
                    ]),
                    new RuleField('money.deposit_hours_before', 'Hours before pickup', T::Integer, unit: 'hours', required: false, min: 1, max: 168),
                    new RuleField('money.airport_deposit_timing', 'Airport pickups: place the hold', T::Choice, options: [
                        'before_pickup' => 'A set number of hours before pickup',
                        'at_booking' => 'At booking',
                    ], help: 'Airport pickups are self-service, so nobody is at a counter to place the hold.', required: false, awaitingOwner: true),
                    new RuleField('money.airport_deposit_hours_before', 'Airport pickups: hours before pickup', T::Integer, unit: 'hours', required: false, min: 1, max: 168, awaitingOwner: true),
                ]),

            new Rule(6, G::Money, 'Long rentals and the hold',
                'What happens to the hold on trips longer than about 7 days?',
                'A card hold expires after about 7 days. Longer trips need a plan.',
                'What staff are asked to do before a long trip\'s hold expires, and what long-trip customers are told.',
                [new RuleField('money.long_rental_deposit', 'Plan for long trips', T::Choice, 'reauthorize', help: 'Renewed by itself about a day before the hold expires (owner, Dec 9).', options: [
                    'reauthorize' => 'Place a new hold before the old one expires',
                    'charge_and_refund' => 'Charge the deposit, refund it after return',
                    'no_deposit' => 'No deposit on long trips',
                    'limit_online' => 'Limit how long online bookings can be',
                ])]),

            new Rule(7, G::Money, 'Deposit release timing',
                'How soon after a clean return is the hold released?',
                'The planning placeholder is 48 hours after a clear inspection.',
                'The release date on the deposit release notice and the "Trip complete" email.',
                [new RuleField('money.deposit_release_hours', 'Release after', T::Integer, 48, presets: [24, 48, 72], unit: 'hours', min: 0, max: 720)]),

            new Rule(8, G::Trip, 'Mileage allowance',
                'How many miles are included, and what does each extra mile cost?',
                'The paper form shows an example of 3,000 miles. Miles over the allowance are charged on return.',
                'Miles allowed on the agreement, and the extra-miles charge on the return compare screen.',
                [
                    new RuleField('trip.mileage_allowance_miles', 'Miles included', T::Integer, unit: 'miles', min: 0, max: 100000),
                    new RuleField('trip.mileage_allowance_per', 'Allowance is', T::Choice, options: $day),
                    new RuleField('money.mileage_overage_cents', 'Each extra mile', T::Money),
                ]),

            new Rule(9, G::Money, 'Fuel and refuel charge',
                'How is fuel handled, and what is the refuel charge?',
                'Rates do not include fuel. Fuel is always recorded as E, 1/4, 1/2, 3/4 or F.',
                'The refuel line on the return compare screen and the additional charges invoice.',
                [
                    new RuleField('trip.fuel_rule', 'Fuel rule', T::Choice, options: [
                        'same_level' => 'Return at the same level',
                        'full_to_full' => 'Pick up full, return full',
                    ]),
                    new RuleField('money.refuel_charge_cents', 'Refuel charge', T::Money),
                    new RuleField('money.refuel_charge_per', 'Charged', T::Choice, options: [
                        'gallon' => 'Per gallon',
                        'eighth' => 'Per 1/8 of a tank',
                        'flat' => 'Flat fee',
                    ]),
                ]),

            new Rule(10, G::Booking, 'Cancellation and refunds',
                'What does a customer get back when they cancel?',
                'Customers see the refund amount before they confirm a cancellation.',
                'The refund shown and sent on Manage My Booking and in the admin Cancel dialog.',
                [
                    new RuleField('booking.free_cancellation_hours', 'Free cancellation up to', T::Integer, unit: 'hours before pickup', min: 0, max: 720),
                    new RuleField('booking.late_cancellation_refund_bps', 'Refund after that', T::Percent),
                    new RuleField('booking.no_show_refund_bps', 'Refund for a no-show', T::Percent),
                    new RuleField('booking.instant_changes', 'Date and extra changes confirm instantly', T::Boolean, true,
                        help: 'As designed in Figma (Manage My Booking 03). Off: the button becomes "Send request" and staff confirm.'),
                ]),

            new Rule(11, G::Trip, 'Late return',
                'How late can a car come back before a fee applies?',
                'Set a grace period and the late fee.',
                'The late-return line on the return compare screen and the additional charges invoice.',
                [
                    new RuleField('trip.late_return_grace_minutes', 'Grace period', T::Duration, presets: [30, 60, 120], unit: 'minutes', min: 0, max: 1440),
                    new RuleField('money.late_return_fee_cents', 'Late fee', T::Money),
                    new RuleField('money.late_return_fee_per', 'Charged', T::Choice, options: ['hour' => 'Per hour', 'day' => 'Per day']),
                ]),

            new Rule(12, G::Money, 'Damage and cleaning',
                'What do we charge for cleaning, and how do we word damage charges?',
                'Damage is charged from the inspection photos. The wording needs the owner and a Florida attorney.',
                'The cleaning line on return, and the damage wording on the agreement and the deposit release notice.',
                [
                    new RuleField('money.cleaning_fee_cents', 'Cleaning fee', T::Money),
                    new RuleField('trip.damage_wording', 'Damage wording', T::Text),
                ]),

            new Rule(13, G::Trip, 'Prohibited uses',
                'What are renters not allowed to do with the car?',
                'From the planning list: smoking, pets, off-road driving and leaving Florida.',
                'The list prints on the Review step and the agreement.',
                [new RuleField('trip.prohibited_uses', 'Not allowed', T::MultiChoice, ['smoking', 'pets', 'off_road', 'leaving_florida'], options: [
                    'smoking' => 'Smoking',
                    'pets' => 'Pets',
                    'off_road' => 'Off-road driving',
                    'leaving_florida' => 'Leaving Florida',
                ])]),

            new Rule(14, G::Booking, 'Add-on prices',
                'How are extras priced?',
                'Each extra\'s price is set on the Extras page and shows "Price to be confirmed" until approved.',
                'How extras add up in the price summary, the agreement and the invoice.',
                [new RuleField('booking.addon_pricing', 'Extras are priced', T::Choice, options: [
                    'per_day' => 'Per day',
                    'per_trip' => 'Per trip',
                    'per_day_capped' => 'Per day, with a maximum per trip',
                ])]),

            new Rule(15, G::Delivery, 'Delivery and collection',
                'Where can we meet customers, and on what terms?',
                'Decided Dec 9: our office (free, in person), VPS, ECP and DTS airports, and a custom location, each with a fee to deliver and one to collect. No hotels. Airports are self-service (spec section 15): staff park the car and hide the keys, then the renter gets a "Good to go" email. Zone fees are set on the Delivery & collection page.',
                'The places offered on the Trip details step and the delivery lines in the price.',
                [
                    new RuleField('delivery.places', 'Places offered', T::MultiChoice, ['office', 'vps', 'ecp', 'dts', 'custom'], options: [
                        'office' => 'Our office (free)',
                        'vps' => 'VPS airport',
                        'ecp' => 'ECP airport',
                        'dts' => 'DTS airport',
                        'custom' => 'Custom location',
                    ]),
                    new RuleField('delivery.airport_fee_cents', 'Airport fee, each way', T::Money),
                    new RuleField('delivery.notice_hours', 'Notice needed', T::Integer, unit: 'hours', min: 0, max: 168),
                    new RuleField('delivery.hours', 'Delivery hours', T::Text),
                    ...self::airportHandoffFields(),
                    new RuleField('delivery.custom_self_service', 'Custom address handoff', T::Choice, options: [
                        'meet' => 'Someone meets the renter',
                        'self_service' => 'Self-service, like the airports',
                    ], required: false, awaitingOwner: true),
                    new RuleField('delivery.custom_key_spot', 'Custom address: where the keys are', T::Text, help: 'Only used when a custom address is self-service. Codes are entered per booking.', required: false, awaitingOwner: true),
                ]),

            new Rule(16, G::Trip, 'Pickup and return hours',
                'When can customers pick up and return cars?',
                'Office hours and closures are set on the Business hours page. Decide here what happens after hours.',
                'Times offered on the Trip details step and the after-hours note.',
                [
                    new RuleField('trip.after_hours_returns', 'After-hours returns', T::Choice, options: [
                        'not_allowed' => 'Not allowed',
                        'allowed' => 'Allowed',
                        'allowed_with_fee' => 'Allowed, with a fee',
                    ]),
                    new RuleField('money.after_hours_fee_cents', 'After-hours fee', T::Money, required: false),
                    new RuleField('trip.airport_after_hours_returns', 'After-hours airport returns', T::Choice, options: [
                        'not_allowed' => 'Not allowed',
                        'allowed' => 'Allowed',
                    ], help: 'Nobody needs to be at the airport for a self-service drop-off.', required: false, awaitingOwner: true),
                ]),

            new Rule(17, G::Trip, 'Rental length',
                'What is the shortest and longest rental?',
                'The paper form allows 1 to 30 days. The Florida agreement also caps rentals at 30 days.',
                'Dates outside these limits are refused on the Trip details step and in the admin.',
                [
                    new RuleField('trip.min_days', 'Shortest rental', T::Integer, 1, presets: [1, 2, 3], unit: 'days', min: 1, max: 30),
                    new RuleField('trip.max_days', 'Longest rental', T::Integer, 30, presets: [7, 14, 30], unit: 'days', min: 1, max: 30),
                ]),

            new Rule(18, G::Trip, 'Turnaround buffer',
                'How much time do we need between two rentals of the same car?',
                'Time to clean, refuel and inspect the car.',
                'A car stays unavailable for this long after each return.',
                [new RuleField('trip.turnaround_minutes', 'Buffer', T::Duration, presets: [60, 120, 240], unit: 'minutes', min: 0, max: 2880)]),

            new Rule(19, G::Money, 'Payment options',
                'How can customers pay?',
                'Decided Dec 9: the full rental total is paid at booking, plus a separate deposit hold at pickup. No partial payments. Only the Owner can turn on cash.',
                'Apple Pay and Google Pay on the Payment step, the "We accept" line, and the "Record cash" button for staff.',
                [
                    new RuleField('money.payment_methods', 'Accepted', T::MultiChoice, options: [
                        'card' => 'Credit cards',
                        'debit' => 'Debit cards',
                        'apple_pay' => 'Apple Pay',
                        'google_pay' => 'Google Pay',
                    ]),
                    new RuleField('money.cash_enabled', 'Cash at the counter (full amount only)', T::Boolean, false, ownerOnly: true),
                ]),

            new Rule(20, G::Drivers, 'Additional drivers',
                'What does an extra driver cost, and how many are allowed?',
                'Every extra driver uploads a license and is checked by staff.',
                'The additional-driver line in the price and the "Add a driver" limit.',
                [
                    new RuleField('drivers.additional_driver_fee_cents', 'Fee per driver', T::Money),
                    new RuleField('drivers.additional_driver_fee_per', 'Charged', T::Choice, options: $day),
                    new RuleField('drivers.max_additional_drivers', 'Most extra drivers', T::Integer, unit: 'drivers', min: 0, max: 10),
                ]),

            new Rule(21, G::Drivers, 'License photo retention',
                'How long do we keep license photos after a trip?',
                'The spec\'s example is 30 days after the trip closes. A daily job deletes them.',
                'License photos are deleted this many days after the trip closes.',
                [new RuleField('drivers.license_retention_days', 'Keep for', T::Integer, 30, presets: [30, 60, 90], unit: 'days', min: 1, max: 3650)]),

            new Rule(22, G::Drivers, 'License check',
                'What do staff check on each license, and who can approve a driver?',
                'Decided: our staff check every license by hand. No outside ID service.',
                'The checklist and Approve button on the Driver approval screen.',
                [
                    new RuleField('drivers.license_checklist', 'Checklist', T::MultiChoice, ['photo_clear', 'name_matches', 'not_expired', 'age_ok'], options: [
                        'photo_clear' => 'Photo is clear',
                        'name_matches' => 'Name matches the booking',
                        'not_expired' => 'Not expired',
                        'age_ok' => 'Driver is old enough',
                    ]),
                    new RuleField('drivers.license_approver_roles', 'Who can approve', T::MultiChoice, ['Owner', 'Manager', 'Counter staff'], options: [
                        'Owner' => 'Owner',
                        'Manager' => 'Manager',
                        'Counter staff' => 'Counter staff',
                    ]),
                    // Input checks (Dec 10): defaults chosen by us, each waits for the owner.
                    new RuleField('drivers.document_buffer_days', 'License and insurance must stay valid after the return for', T::Integer, 1,
                        help: 'A license or policy ending sooner is refused at booking, and the nightly check marks it expired.', unit: 'days', min: 0, max: 30),
                    new RuleField('drivers.license_number_min', 'Shortest license number', T::Integer, 4, unit: 'characters', min: 1, max: 20),
                    new RuleField('drivers.license_number_max', 'Longest license number', T::Integer, 20, unit: 'characters', min: 4, max: 40),
                    new RuleField('uploads.max_mb', 'Largest photo or PDF', T::Integer, 16, unit: 'MB', min: 2, max: 16),
                    new RuleField('uploads.min_short_side_px', 'Smallest photo (short side)', T::Integer, 800,
                        help: 'Smaller photos are usually too blurry to read.', unit: 'pixels', min: 300, max: 2000),
                ]),

            new Rule(23, G::Drivers, 'Driver approval timing',
                'How fast do we check licenses, and what if a driver is not approved by pickup?',
                'Customers are told "Our team checks your license by hand, usually within a few hours".',
                'The waiting message customers see, a staff reminder once a license waits longer, and whether pickup is blocked.',
                [
                    new RuleField('drivers.approval_target_hours', 'We aim to check within', T::Integer, unit: 'hours', min: 1, max: 168),
                    new RuleField('drivers.unapproved_at_pickup', 'Not approved by pickup', T::Choice, options: [
                        'check_at_counter' => 'Staff check the license at the counter',
                        'block_pickup' => 'No pickup until approved',
                    ]),
                ]),

            new Rule(24, G::Money, 'Refund if a driver is rejected',
                'What is refunded when we reject a driver?',
                'Staff can still offer a different driver before refunding.',
                'The "Refund · driver not approved" button in the booking workspace, once no driver on the booking may drive.',
                [new RuleField('money.driver_rejected_refund', 'Refund', T::Choice, 'full', help: 'Sample: a full refund and the deposit hold released (QA fix, Dec 10). Needs the owner\'s approval.', options: [
                    'full' => 'Full refund',
                    'cancellation_policy' => 'Same as the cancellation rules',
                    'none' => 'No refund',
                ])]),

            new Rule(25, G::Booking, 'Signing the agreement',
                'Where do renters sign the agreement?',
                'Either way, the agreement is finalized at pickup with mileage and fuel. Airport bookings always sign online (decided Dec 9, nobody meets the renter).',
                'Whether the Agreement step appears online, or the customer sees "You\'ll sign at pickup".',
                [new RuleField('booking.signing', 'Renters sign', T::Choice, options: [
                    'online' => 'Online before pickup',
                    'at_pickup' => 'At pickup on the iPad',
                    'both' => 'Either',
                ])]),

            new Rule(26, G::Messages, 'Text messages (SMS)',
                'Do we send text messages?',
                'Not at launch. A paid SMS service would be the only exception to "Stripe is the only paid service".',
                'Whether reminders also go out by text. Email always goes out.',
                [new RuleField('messages.sms_enabled', 'Send text messages', T::Boolean, false)]),

            new Rule(27, G::Money, 'Taxes and surcharges',
                'Which taxes and surcharges do we add?',
                'The paper form shows the Florida rental car surcharge at $2.00 a day. Confirm every amount with the accountant.',
                'The tax and surcharge lines in every quote, receipt and invoice.',
                [
                    new RuleField('money.sales_tax_bps', 'Sales tax (state + county)', T::Percent, 700,
                        help: 'Florida 6% plus the 1% Walton County surtax for Miramar Beach: 7% (owner, Dec 9).'),
                    new RuleField('money.fl_rental_surcharge_cents_per_day', 'Florida rental car surcharge per day', T::Money, 200),
                    new RuleField('money.vehicle_license_fee_cents', 'Vehicle License Recovery Fee', T::Money, required: false),
                    new RuleField('money.vehicle_license_fee_per', 'Recovery fee is charged', T::Choice, options: $day, required: false),
                    new RuleField('money.return_charges_taxed', 'Return charges with sales tax', T::MultiChoice, ['fuel', 'mileage', 'cleaning', 'late_return'], options: [
                        'fuel' => 'Refuel',
                        'mileage' => 'Extra miles',
                        'cleaning' => 'Cleaning',
                        'late_return' => 'Late return',
                        'damage' => 'Damage repair',
                    ], help: 'Refuel, extra miles, cleaning and late fees are part of the rental. Damage repair is a reimbursement, so no tax (owner, Dec 9; confirm with the accountant).', required: false),
                ]),
        ];

        $keyed = [];
        foreach ($rules as $rule) {
            $keyed[$rule->number] = $rule;
        }

        return $keyed;
    }
}
