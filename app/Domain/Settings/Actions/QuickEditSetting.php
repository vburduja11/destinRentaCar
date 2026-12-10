<?php

namespace App\Domain\Settings\Actions;

use App\Domain\Settings\PolicyCatalog;
use App\Domain\Settings\SettingStatus;
use App\Domain\Settings\SettingsValidator;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Spatie\Activitylog\Support\CauserResolver;

/**
 * Settings › Needs approval: change one value (in storage units). It stays "Needs client approval"
 * until the Owner switches Approve on; clearing it makes it "Not configured".
 */
final class QuickEditSetting
{
    public function handle(User $user, string $key, mixed $value): void
    {
        Gate::forUser($user)->authorize('settings.edit');

        $field = PolicyCatalog::field($key);
        SettingsValidator::validate([$field], [$key => $value]);
        app(CauserResolver::class)->setCauser($user);

        DB::transaction(function () use ($key, $value, $user) {
            $row = Setting::where('key', $key)->lockForUpdate()->firstOrFail();
            if ($row->value === $value) {
                return;
            }
            $row->fill([
                'value' => $value,
                'status' => $value === null ? SettingStatus::NotConfigured : SettingStatus::NeedsClientApproval,
                'updated_by' => $user->id,
                'approved_by' => null,
                'approved_at' => null,
            ])->save();
        });
    }
}
