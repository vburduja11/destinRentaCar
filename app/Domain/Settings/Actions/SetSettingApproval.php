<?php

namespace App\Domain\Settings\Actions;

use App\Domain\Settings\SettingStatus;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\Support\CauserResolver;

/** Owner only. The Approve toggle on Settings › Needs approval: approves one value, or sends it back to the owner. */
final class SetSettingApproval
{
    public function handle(User $user, string $key, bool $approved): void
    {
        Gate::forUser($user)->authorize('settings.approve');
        app(CauserResolver::class)->setCauser($user);

        DB::transaction(function () use ($user, $key, $approved) {
            $row = Setting::where('key', $key)->lockForUpdate()->firstOrFail();
            if ($approved && $row->value === null) {
                throw ValidationException::withMessages([$key => 'Fill in a value before approving it.']);
            }
            $row->fill($approved
                ? ['status' => SettingStatus::Approved, 'approved_by' => $user->id, 'approved_at' => now()]
                : ['status' => $row->value === null ? SettingStatus::NotConfigured : SettingStatus::NeedsClientApproval, 'approved_by' => null, 'approved_at' => null]
            )->save();
        });
    }
}
