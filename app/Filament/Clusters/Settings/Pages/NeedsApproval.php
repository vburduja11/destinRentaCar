<?php

namespace App\Filament\Clusters\Settings\Pages;

use App\Domain\Settings\Actions\QuickEditSetting;
use App\Domain\Settings\Actions\SetSettingApproval;
use App\Domain\Settings\Policy;
use App\Domain\Settings\PolicyCatalog;
use App\Domain\Settings\RuleField;
use App\Domain\Settings\SettingStatus;
use App\Domain\Settings\SettingType;
use App\Filament\Clusters\Settings\SettingsCluster;
use App\Models\User;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Url;

/**
 * Settings › Needs approval (docs/OWNER-QUESTIONS.md): every rule value, business detail and operations
 * setting in one list. The "Needs client approval" filter shows only what the owner hasn't confirmed;
 * each row has a quick edit, and the Owner's Approve toggle confirms it (Managers edit, never approve).
 */
class NeedsApproval extends Page
{
    protected string $view = 'filament.clusters.settings.pages.needs-approval';

    protected static ?string $cluster = SettingsCluster::class;

    protected static ?string $title = 'Needs approval';

    protected static ?int $navigationSort = 0;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCheckBadge;

    #[Url(as: 'pending')]
    public bool $onlyPending = true;

    /** @var array<string, mixed> quick-edit values in display units, keyed by draftKey() */
    public array $drafts = [];

    public static function canAccess(): bool
    {
        return auth()->user()?->can('settings.view') ?? false;
    }

    public function mount(): void
    {
        foreach (self::fields() as $field) {
            $this->drafts[self::draftKey($field->key)] = self::toDisplay($field, app(Policy::class)->get($field->key));
        }
    }

    /** @return list<array{field: RuleField, where: string, status: SettingStatus}> */
    public function rows(): array
    {
        $policy = app(Policy::class);
        $rows = [];
        foreach (self::fields() as $field) {
            $status = $policy->status($field->key);
            if ($this->onlyPending && $status === SettingStatus::Approved) {
                continue;
            }
            $rows[] = ['field' => $field, 'where' => self::where($field->key), 'status' => $status];
        }

        return $rows;
    }

    public function pendingCount(): int
    {
        $policy = app(Policy::class);

        return count(array_filter(self::fields(), fn (RuleField $f) => $policy->status($f->key) !== SettingStatus::Approved));
    }

    public function canApprove(): bool
    {
        return $this->user()->can('settings.approve');
    }

    public function save(string $key): void
    {
        $field = PolicyCatalog::field($key);
        $this->resetErrorBag($key);

        try {
            app(QuickEditSetting::class)->handle($this->user(), $key, self::toStorage($field, $this->drafts[self::draftKey($key)] ?? null));
        } catch (ValidationException $e) {
            $this->addError($key, collect($e->errors())->flatten()->first() ?? 'Check this value.');

            return;
        }

        $this->drafts[self::draftKey($key)] = self::toDisplay($field, app(Policy::class)->get($key));
        Notification::make()->success()->title("{$field->label} saved")->body($this->canApprove() ? 'Switch on Approve to confirm it.' : 'Waiting for the Owner.')->send();
    }

    public function toggleApproval(string $key): void
    {
        abort_unless($this->canApprove(), 403);
        $field = PolicyCatalog::field($key);
        $this->resetErrorBag($key);
        $approve = app(Policy::class)->status($key) !== SettingStatus::Approved;

        try {
            app(SetSettingApproval::class)->handle($this->user(), $key, $approve);
        } catch (ValidationException $e) {
            $this->addError($key, collect($e->errors())->flatten()->first() ?? 'Fill in a value first.');

            return;
        }

        Notification::make()->success()->title($approve ? "{$field->label} approved" : "{$field->label} back to the owner")->send();
    }

    public static function draftKey(string $key): string
    {
        return str_replace('.', '__', $key);
    }

    /** @return list<RuleField> rules, business details and operations; not the system switches */
    private static function fields(): array
    {
        $fields = [];
        foreach (PolicyCatalog::rules() as $rule) {
            array_push($fields, ...$rule->fields);
        }

        return [...$fields, ...PolicyCatalog::businessFields(), ...PolicyCatalog::operationsFields()];
    }

    private static function where(string $key): string
    {
        $rule = PolicyCatalog::ruleForKey($key);
        if ($rule) {
            return "Rule {$rule->number} · {$rule->title}";
        }

        return in_array($key, array_map(fn (RuleField $f) => $f->key, PolicyCatalog::operationsFields()), true) ? 'Operations' : 'Business details';
    }

    private static function toDisplay(RuleField $field, mixed $value): mixed
    {
        return match (true) {
            $value === null => $field->type === SettingType::MultiChoice ? [] : null,
            $field->type === SettingType::Money => number_format($value / 100, 2, '.', ''),
            $field->type === SettingType::Percent => rtrim(rtrim(number_format($value / 100, 2, '.', ''), '0'), '.'),
            $field->type === SettingType::Boolean => $value ? '1' : '0',
            default => $value,
        };
    }

    private static function toStorage(RuleField $field, mixed $value): mixed
    {
        if (is_string($value)) {
            $value = trim($value);
        }
        if ($value === '' || $value === null || $value === []) {
            return null;
        }

        return match ($field->type) {
            SettingType::Money, SettingType::Percent => is_numeric($value) ? (int) round((float) $value * 100) : $value,
            SettingType::Integer, SettingType::Duration => is_numeric($value) && (float) $value == (int) $value ? (int) $value : $value,
            SettingType::Boolean => in_array($value, ['1', 1, true, 'true'], true),
            SettingType::MultiChoice => array_values((array) $value),
            default => $value,
        };
    }

    private function user(): User
    {
        /** @var User */
        return auth()->user();
    }
}
