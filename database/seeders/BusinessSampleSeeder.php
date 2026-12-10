<?php

namespace Database\Seeders;

use App\Domain\Settings\Policy;
use App\Domain\Settings\SettingStatus;
use App\Models\Setting;
use Illuminate\Database\Seeder;

/**
 * SAMPLE business details the owner has not given yet (QA item 14, owner Dec 10): legal name, WhatsApp
 * and social links, so the footer and documents can be seen. Fictional (555 number, example.com links),
 * "Needs client approval", only fills empty settings and never runs in production.
 */
class BusinessSampleSeeder extends Seeder
{
    /** @return array<string, string> */
    public static function values(): array
    {
        return [
            'business.legal_name' => 'Destin Rent A Car LLC',
            'business.whatsapp' => '(555) 555-0142',
            'business.facebook_url' => 'https://www.example.com/destinrentacar-facebook',
            'business.instagram_url' => 'https://www.example.com/destinrentacar-instagram',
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
