<?php

namespace App\Domain\Settings\Actions;

use App\Domain\Settings\PolicyCatalog;
use App\Domain\Settings\RuleField;
use App\Domain\Settings\SettingStatus;
use App\Domain\Settings\SettingsValidator;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\Support\CauserResolver;

/**
 * Save business details or the Operations settings (not part of the 27 rules). A value that waits for the
 * owner (awaitingOwner) is only Approved when the Owner saves it; a Manager's edit stays "Needs client approval".
 */
final class SaveSettings
{
    /**
     * @param  array<string, mixed>  $values
     * @param  list<RuleField>|null  $fields  default: business details
     */
    public function handle(User $user, array $values, ?array $fields = null, string $permission = 'settings.edit'): void
    {
        Gate::forUser($user)->authorize($permission);

        $fields ??= PolicyCatalog::businessFields();
        SettingsValidator::validate($fields, $values);
        $awaiting = collect($fields)->filter(fn (RuleField $f) => $f->awaitingOwner)->map(fn (RuleField $f) => $f->key)->all();
        $approves = Gate::forUser($user)->allows('settings.approve');

        if (filled($values['business.email'] ?? null) && ! filter_var($values['business.email'], FILTER_VALIDATE_EMAIL)) {
            throw ValidationException::withMessages(['business.email' => 'Enter a valid email address.']);
        }

        app(CauserResolver::class)->setCauser($user);

        DB::transaction(function () use ($values, $user, $awaiting, $approves) {
            foreach ($values as $key => $value) {
                $value = blank($value) ? null : $value;
                $row = Setting::where('key', $key)->lockForUpdate()->firstOrFail();
                $status = match (true) {
                    $value === null => SettingStatus::NotConfigured,
                    in_array($key, $awaiting, true) && ! $approves => SettingStatus::NeedsClientApproval,
                    default => SettingStatus::Approved,
                };
                // Unchanged stays as it is (a sample keeps "Needs client approval"), except the Owner re-saving
                // a value that waits for them, which approves it.
                if ($row->value === $value && ! ($status === SettingStatus::Approved && in_array($key, $awaiting, true) && $row->status !== $status)) {
                    continue;
                }
                $row->fill([
                    'value' => $value,
                    'status' => $status,
                    'updated_by' => $user->id,
                ])->save();
            }
        });
    }
}
