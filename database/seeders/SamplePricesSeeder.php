<?php

namespace Database\Seeders;

use App\Domain\Settings\Policy;
use App\Domain\Settings\SettingStatus;
use App\Models\Addon;
use App\Models\DeliveryZone;
use App\Models\Location;
use App\Models\Setting;
use Illuminate\Database\Seeder;

/**
 * SAMPLE prices and answers for every open setting (owner asked Dec 10: "seed the prices all over the
 * project"), so every screen, quote, PDF and email shows real-looking numbers. Practical, usual values for
 * a small Florida rental office. Every setting stays "Needs client approval" for the owner to confirm.
 * It only fills what is empty (never overwrites a saved answer) and never runs in production.
 * The insurance and damage texts are placeholders: a Florida attorney writes the real ones.
 */
class SamplePricesSeeder extends Seeder
{
    /** @return array<string, mixed> */
    public static function settings(): array
    {
        return [
            // 2 · young drivers
            'drivers.under_25_fee_cents' => 5000,
            // 8 and 9 · fuel and miles
            'trip.fuel_rule' => 'full_to_full',
            'money.refuel_charge_cents' => 6000,
            'money.refuel_charge_per' => 'flat',
            'trip.mileage_allowance_miles' => 600,
            'trip.mileage_allowance_per' => 'day',
            'money.mileage_overage_cents' => 250,
            // 3 · insurance (attorney to write the real wording)
            'insurance.wording' => 'SAMPLE: Under Florida law your own auto insurance is primary for this rental. Bring proof of coverage. You are responsible for damage and loss not covered by your policy.',
            // 5 · deposit timing
            'money.deposit_hours_before' => 24,
            'money.airport_deposit_hours_before' => 24,
            // 10 · cancellation
            'booking.free_cancellation_hours' => 48,
            'booking.late_cancellation_refund_bps' => 5000,
            'booking.no_show_refund_bps' => 0,
            'booking.instant_changes' => true,
            // 11 · late return
            'trip.late_return_grace_minutes' => 60,
            'money.late_return_fee_cents' => 2500,
            'money.late_return_fee_per' => 'hour',
            // 12 · cleaning and damage (attorney to write the real damage wording)
            'money.cleaning_fee_cents' => 15000,
            'trip.damage_wording' => 'SAMPLE: Damage found at return is compared with the pickup photos. Repairs are charged at cost, up to the deposit hold first, with photos and the repair estimate sent to you.',
            // 14 · extras
            'booking.addon_pricing' => 'per_day',
            // 15 · delivery
            'delivery.airport_fee_cents' => 6000,
            'delivery.notice_hours' => 24,
            'delivery.hours' => '8:00 AM – 6:00 PM, every day',
            // 16 · after hours
            'trip.after_hours_returns' => 'allowed_with_fee',
            'money.after_hours_fee_cents' => 5000,
            // 18 · turnaround
            'trip.turnaround_minutes' => 120,
            // 19 · payment methods
            'money.payment_methods' => ['card', 'debit', 'apple_pay', 'google_pay'],
            // 20 · additional drivers
            'drivers.additional_driver_fee_cents' => 1000,
            'drivers.additional_driver_fee_per' => 'day',
            'drivers.max_additional_drivers' => 2,
            // 23 · driver approval
            'drivers.approval_target_hours' => 2,
            'drivers.unapproved_at_pickup' => 'check_at_counter',
            // 24 · driver not approved
            'money.driver_rejected_refund' => 'full',
            // 25 · signing
            'booking.signing' => 'both',
            // 27 · Florida vehicle license fee recovery
            'money.vehicle_license_fee_cents' => 200,
            'money.vehicle_license_fee_per' => 'day',
            // business details we know
            'business.website' => 'https://destinrentacar.com',
        ];
    }

    /** Extras, per day (rule 14). */
    public const ADDONS = ['child-seat' => 1200, 'beach-chairs' => 1000, 'cooler' => 1000, 'umbrella' => 1000];

    /** Airport delivery = collection fee, by distance from the office. */
    public const AIRPORTS = ['dts' => 3500, 'vps' => 6000, 'ecp' => 9500];

    /** Address delivery rings around the office: [name, from miles, to miles, fee each way]. */
    public const ZONES = [['Nearby (under 10 mi)', 0, 10, 3500], ['Area (10–25 mi)', 10, 25, 6000], ['Wider area (25–50 mi)', 25, 50, 9500]];

    public function run(): void
    {
        if (app()->environment('production')) {
            return;
        }

        foreach (self::settings() as $key => $value) {
            $setting = Setting::firstWhere('key', $key);
            if ($setting === null || $setting->value !== null) {
                continue;
            }
            $setting->value = $value;
            $setting->status = SettingStatus::NeedsClientApproval;
            $setting->disableLogging()->save();
        }
        app(Policy::class)->flush();

        foreach (self::ADDONS as $slug => $cents) {
            Addon::query()->where('slug', $slug)->whereNull('price_cents')->update(['price_cents' => $cents]);
        }
        foreach (self::AIRPORTS as $code => $cents) {
            Location::query()->where('code', $code)->whereNull('delivery_fee_cents')->update(['delivery_fee_cents' => $cents, 'collection_fee_cents' => $cents]);
        }
        if (! DeliveryZone::query()->exists()) {
            foreach (self::ZONES as [$name, $from, $to, $cents]) {
                DeliveryZone::query()->create(['name' => $name, 'min_miles' => $from, 'max_miles' => $to, 'delivery_fee_cents' => $cents, 'collection_fee_cents' => $cents, 'is_active' => true]);
            }
        }
    }
}
