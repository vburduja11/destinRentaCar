<?php

namespace App\Domain\Settings\Actions;

use App\Domain\Settings\Policy;
use App\Domain\Settings\PolicyCatalog;
use App\Domain\Settings\SettingStatus;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\Support\CauserResolver;

/** Owner only. Approves every value of one rule. */
final class ApproveRule
{
    public function handle(User $user, int $number): void
    {
        Gate::forUser($user)->authorize('settings.approve');

        $rule = PolicyCatalog::rule($number);
        $policy = app(Policy::class);

        $missing = [];
        foreach ($rule->fields as $field) {
            if ($field->required && $policy->get($field->key) === null) {
                $missing[$field->key] = "Fill in \"{$field->label}\" before approving.";
            }
        }
        if ($missing !== []) {
            throw ValidationException::withMessages($missing);
        }

        app(CauserResolver::class)->setCauser($user);

        DB::transaction(function () use ($rule, $user) {
            Setting::whereIn('key', $rule->keys())->lockForUpdate()->get()->each(fn (Setting $row) => $row->fill([
                'status' => SettingStatus::Approved,
                'approved_by' => $user->id,
                'approved_at' => now(),
            ])->save());
        });
    }
}
