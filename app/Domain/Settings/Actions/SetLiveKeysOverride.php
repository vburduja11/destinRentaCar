<?php

namespace App\Domain\Settings\Actions;

use App\Domain\Settings\SettingStatus;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\Support\CauserResolver;

/** Owner only: allow live Stripe keys while some rules still need approval. */
final class SetLiveKeysOverride
{
    public function handle(User $user, bool $enabled, string $reason): void
    {
        Gate::forUser($user)->authorize('settings.approve');

        if ($enabled && blank($reason)) {
            throw ValidationException::withMessages(['reason' => 'Give a reason for the override.']);
        }

        app(CauserResolver::class)->setCauser($user);

        DB::transaction(function () use ($user, $enabled, $reason) {
            foreach (['system.live_keys_override' => $enabled, 'system.live_keys_override_reason' => $enabled ? $reason : null] as $key => $value) {
                Setting::where('key', $key)->firstOrFail()->fill([
                    'value' => $value,
                    'status' => $value === null ? SettingStatus::NotConfigured : SettingStatus::Approved,
                    'updated_by' => $user->id,
                    'approved_by' => $user->id,
                    'approved_at' => now(),
                ])->save();
            }
        });
    }
}
