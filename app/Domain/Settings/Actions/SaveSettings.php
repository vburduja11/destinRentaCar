<?php

namespace App\Domain\Settings\Actions;

use App\Domain\Settings\PolicyCatalog;
use App\Domain\Settings\SettingStatus;
use App\Domain\Settings\SettingsValidator;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\Support\CauserResolver;

/** Save business details (not part of the 27 rules, no approval step). */
final class SaveSettings
{
    /** @param  array<string, mixed>  $values */
    public function handle(User $user, array $values): void
    {
        Gate::forUser($user)->authorize('settings.edit');

        $fields = PolicyCatalog::businessFields();
        SettingsValidator::validate($fields, $values);

        if (filled($values['business.email'] ?? null) && ! filter_var($values['business.email'], FILTER_VALIDATE_EMAIL)) {
            throw ValidationException::withMessages(['business.email' => 'Enter a valid email address.']);
        }

        app(CauserResolver::class)->setCauser($user);

        DB::transaction(function () use ($values, $user) {
            foreach ($values as $key => $value) {
                $value = blank($value) ? null : $value;
                $row = Setting::where('key', $key)->lockForUpdate()->firstOrFail();
                if ($row->value === $value) {
                    continue;
                }
                $row->fill([
                    'value' => $value,
                    'status' => $value === null ? SettingStatus::NotConfigured : SettingStatus::Approved,
                    'updated_by' => $user->id,
                ])->save();
            }
        });
    }
}
