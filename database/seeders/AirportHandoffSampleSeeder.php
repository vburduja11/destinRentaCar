<?php

namespace Database\Seeders;

use App\Domain\Settings\Policy;
use App\Domain\Settings\SettingStatus;
use App\Models\Setting;
use Illuminate\Database\Seeder;

/**
 * SAMPLE answers for the airport handoff settings (spec section 15; rules 5, 15 and 16), so the admin
 * and later phases have data to work with. Every value stays "Needs client approval". It only fills
 * empty settings, never overwrites a saved answer, and never runs in production.
 */
class AirportHandoffSampleSeeder extends Seeder
{
    /** @return array<string, string|int> */
    public static function values(): array
    {
        $lockbox = 'Lockbox on the driver-side rear wheel, code set per booking';
        $dropoff = 'Same lot, keys back in the lockbox';

        return [
            'delivery.vps_parking' => 'Short-term lot, row C, spots 10–14',
            'delivery.vps_key_spot' => $lockbox,
            'delivery.vps_dropoff' => $dropoff,
            'delivery.ecp_parking' => 'Short-term lot, row B, spots 20–24',
            'delivery.ecp_key_spot' => $lockbox,
            'delivery.ecp_dropoff' => $dropoff,
            'delivery.dts_parking' => 'Main visitor lot by the terminal entrance',
            'delivery.dts_key_spot' => $lockbox,
            'delivery.dts_dropoff' => $dropoff,
            'delivery.custom_self_service' => 'self_service',
            'delivery.custom_key_spot' => 'Lockbox, code set per booking',
            'money.airport_deposit_timing' => 'before_pickup',
            'money.airport_deposit_hours_before' => 24,
            'trip.airport_after_hours_returns' => 'allowed',
        ];
    }

    public function run(): void
    {
        if (app()->environment('production')) {
            return;
        }

        foreach (self::values() as $key => $value) {
            $setting = Setting::firstWhere('key', $key);

            if ($setting === null || $setting->value !== null) {
                continue;
            }

            $setting->value = $value;
            $setting->status = SettingStatus::NeedsClientApproval;
            $setting->disableLogging()->save();
        }

        app(Policy::class)->flush();
    }
}
