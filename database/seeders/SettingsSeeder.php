<?php

namespace Database\Seeders;

use App\Domain\Settings\PolicyCatalog;
use App\Domain\Settings\SettingStatus;
use App\Models\Setting;
use Illuminate\Database\Seeder;

/**
 * Syncs the catalogue into the settings table. Adds missing keys and refreshes
 * labels; never overwrites a value or a status that is already stored.
 */
class SettingsSeeder extends Seeder
{
    public function run(): void
    {
        foreach (PolicyCatalog::allFields() as $field) {
            $rule = PolicyCatalog::ruleForKey($field->key);

            $setting = Setting::firstOrNew(['key' => $field->key]);
            $setting->fill([
                'group' => PolicyCatalog::groupFor($field->key)->value,
                'policy_number' => $rule?->number,
                'label' => $field->label,
                'help' => $field->help,
                'type' => $field->type->value,
            ]);

            if (! $setting->exists) {
                $setting->value = $field->default;
                $setting->status = match (true) {
                    $field->default === null && ! $field->awaitingOwner => SettingStatus::NotConfigured,
                    $rule !== null || $field->awaitingOwner => SettingStatus::NeedsClientApproval,
                    default => SettingStatus::Approved,
                };
            }

            if ($setting->isDirty()) {
                $setting->disableLogging()->save();
            }
        }

        (new AgreementTemplateSeeder)->run();
    }
}
