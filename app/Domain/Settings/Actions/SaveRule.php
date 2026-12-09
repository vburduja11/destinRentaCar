<?php

namespace App\Domain\Settings\Actions;

use App\Domain\Settings\PolicyCatalog;
use App\Domain\Settings\RuleField;
use App\Domain\Settings\SettingStatus;
use App\Domain\Settings\SettingsValidator;
use App\Enums\StaffRole;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Spatie\Activitylog\Support\CauserResolver;

/**
 * Save the values of one rule (a "draft" until the Owner approves).
 * Any change sends the whole rule back to "Needs client approval".
 */
final class SaveRule
{
    /** @param  array<string, mixed>  $values  keyed by setting key */
    public function handle(User $user, int $number, array $values): void
    {
        Gate::forUser($user)->authorize('settings.edit');

        $rule = PolicyCatalog::rule($number);
        SettingsValidator::validate($rule->fields, $values);

        DB::transaction(function () use ($user, $rule, $values) {
            $rows = Setting::whereIn('key', $rule->keys())->lockForUpdate()->get()->keyBy('key');

            $changed = collect($rule->fields)->filter(
                fn (RuleField $f) => array_key_exists($f->key, $values) && $rows[$f->key]->value !== $values[$f->key]
            );

            if ($changed->isEmpty()) {
                return;
            }

            foreach ($changed as $field) {
                if ($field->ownerOnly && ! $user->hasRole(StaffRole::Owner->value)) {
                    throw new AuthorizationException("Only the Owner can change \"{$field->label}\".");
                }
            }

            app(CauserResolver::class)->setCauser($user);

            foreach ($rule->fields as $field) {
                $row = $rows[$field->key];
                $value = array_key_exists($field->key, $values) ? $values[$field->key] : $row->value;

                $row->fill([
                    'value' => $value,
                    'status' => $value === null ? SettingStatus::NotConfigured : SettingStatus::NeedsClientApproval,
                    'approved_by' => null,
                    'approved_at' => null,
                    'updated_by' => $user->id,
                ])->save();
            }
        });
    }
}
