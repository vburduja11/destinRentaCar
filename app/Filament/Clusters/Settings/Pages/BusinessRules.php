<?php

namespace App\Filament\Clusters\Settings\Pages;

use App\Domain\Settings\Actions\ApproveRule;
use App\Domain\Settings\Actions\SaveRule;
use App\Domain\Settings\Policy;
use App\Domain\Settings\PolicyCatalog;
use App\Domain\Settings\Rule;
use App\Domain\Settings\RuleField;
use App\Domain\Settings\SettingStatus;
use App\Domain\Settings\SettingType;
use App\Filament\Clusters\Settings\SettingsCluster;
use App\Models\Setting;
use App\Models\User;
use App\Support\LocalTime;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Url;

/**
 * Figma: Admin › "A14 Settings — business rules, one at a time".
 * One rule per screen, a plain question, Save draft (Manager) or Approve (Owner).
 */
class BusinessRules extends Page
{
    protected string $view = 'filament.clusters.settings.pages.business-rules';

    protected static ?string $cluster = SettingsCluster::class;

    protected static ?string $title = 'Business rules';

    protected static ?int $navigationSort = 2;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedScale;

    #[Url(as: 'rule')]
    public int $current = 1;

    /** @var array<int, mixed> form values by field index, in display units */
    public array $values = [];

    public static function canAccess(): bool
    {
        return auth()->user()?->can('settings.view') ?? false;
    }

    public function mount(): void
    {
        if (! isset(PolicyCatalog::rules()[$this->current])) {
            $this->current = 1;
        }
        $this->loadValues();
    }

    public function getHeader(): View
    {
        return view('filament.clusters.settings.pages.business-rules-header', [
            'approved' => app(Policy::class)->approvedRuleCount(),
            'total' => count(PolicyCatalog::rules()),
        ]);
    }

    public function select(int $number): void
    {
        abort_unless(isset(PolicyCatalog::rules()[$number]), 404);

        $this->current = $number;
        $this->resetErrorBag();
        $this->loadValues();
    }

    public function previous(): void
    {
        if ($this->current > 1) {
            $this->select($this->current - 1);
        }
    }

    public function choose(int $index, mixed $value): void
    {
        $this->values[$index] = $value;
    }

    public function toggleOption(int $index, string $option): void
    {
        $selected = (array) ($this->values[$index] ?? []);
        $this->values[$index] = in_array($option, $selected, true)
            ? array_values(array_diff($selected, [$option]))
            : [...$selected, $option];
    }

    public function saveDraft(): void
    {
        if ($this->persist()) {
            Notification::make()->success()->title("Rule {$this->current} saved")->body('Waiting for the Owner.')->send();
        }
    }

    public function approve(): void
    {
        abort_unless($this->user()->can('settings.approve'), 403);

        if (! $this->persist()) {
            return;
        }

        try {
            app(ApproveRule::class)->handle($this->user(), $this->current);
        } catch (ValidationException $e) {
            $this->showErrors($e);

            return;
        }

        Notification::make()->success()->title("Rule {$this->current} approved")->send();

        if ($this->current < count(PolicyCatalog::rules())) {
            $this->select($this->current + 1);
        }
    }

    public function rule(): Rule
    {
        return PolicyCatalog::rule($this->current);
    }

    public function status(int $number): SettingStatus
    {
        return app(Policy::class)->ruleStatus($number);
    }

    public function canApprove(): bool
    {
        return $this->user()->can('settings.approve');
    }

    public function whatChanges(): string
    {
        $text = $this->rule()->whatChanges;
        $first = $this->rule()->fields[0];

        if (! in_array($first->type, [SettingType::Integer, SettingType::Duration], true)) {
            return $text;
        }

        // Use what is typed now, falling back to the default, so the sentence updates live.
        $value = $this->values[0] ?? null;
        $number = is_numeric($value) ? (int) $value : (is_int($first->default) ? $first->default : null);

        return $number === null
            ? $text
            : strtr($text, [':below' => (string) ($number - 1), ':value' => (string) $number]);
    }

    /** "Draft saved by Casey Lin (Manager) · Jun 10. Waiting for the Owner." */
    public function statusLine(): ?string
    {
        $rows = Setting::with(['updatedBy.roles', 'approvedBy'])->whereIn('key', $this->rule()->keys())->get();

        if ($this->status($this->current) === SettingStatus::Approved) {
            $row = $rows->sortByDesc('approved_at')->first();

            return $row?->approvedBy && $row->approved_at
                ? "Approved by {$row->approvedBy->name} · ".LocalTime::format($row->approved_at, 'M j, Y').'.'
                : 'Approved.';
        }

        $row = $rows->whereNotNull('updated_by')->sortByDesc('updated_at')->first();
        if (! $row?->updatedBy) {
            return null;
        }

        $role = $row->updatedBy->getRoleNames()->first();

        return "Draft saved by {$row->updatedBy->name}".($role ? " ({$role})" : '')
            .' · '.LocalTime::format($row->updated_at, 'M j').'. Waiting for the Owner.';
    }

    public function isSelected(int $index, mixed $option): bool
    {
        $value = $this->values[$index] ?? null;

        if (is_array($value)) {
            return in_array($option, $value, true);
        }

        return $value !== null && $value !== '' && (string) $value === (string) (is_bool($option) ? (int) $option : $option)
            || (is_bool($option) && $value === $option);
    }

    private function persist(): bool
    {
        try {
            app(SaveRule::class)->handle($this->user(), $this->current, $this->toStorage());
        } catch (ValidationException $e) {
            $this->showErrors($e);

            return false;
        } catch (AuthorizationException $e) {
            Notification::make()->danger()->title('Not saved')->body($e->getMessage())->send();
            $this->addError('values', $e->getMessage());

            return false;
        }

        $this->loadValues();

        return true;
    }

    private function showErrors(ValidationException $e): void
    {
        $keys = $this->rule()->keys();
        foreach ($e->errors() as $key => $messages) {
            $index = array_search($key, $keys, true);
            $this->addError($index === false ? 'values' : "values.{$index}", $messages[0]);
        }
    }

    private function loadValues(): void
    {
        $policy = app(Policy::class);

        $this->values = array_map(
            fn (RuleField $field) => self::toDisplay($field, $policy->get($field->key)),
            $this->rule()->fields,
        );
    }

    /** @return array<string, mixed> keyed by setting key, in storage units */
    private function toStorage(): array
    {
        $out = [];
        foreach ($this->rule()->fields as $i => $field) {
            $out[$field->key] = self::toStorageValue($field, $this->values[$i] ?? null);
        }

        return $out;
    }

    private static function toDisplay(RuleField $field, mixed $value): mixed
    {
        return match (true) {
            $value === null => $field->type === SettingType::MultiChoice ? [] : null,
            $field->type === SettingType::Money => number_format($value / 100, 2, '.', ''),
            $field->type === SettingType::Percent => rtrim(rtrim(number_format($value / 100, 2, '.', ''), '0'), '.'),
            default => $value,
        };
    }

    private static function toStorageValue(RuleField $field, mixed $value): mixed
    {
        if (is_string($value)) {
            $value = trim($value);
        }
        if ($value === '' || $value === null) {
            return null;
        }

        return match ($field->type) {
            SettingType::Money, SettingType::Percent => is_numeric($value) ? (int) round((float) $value * 100) : $value,
            SettingType::Integer, SettingType::Duration => is_numeric($value) && (float) $value == (int) $value ? (int) $value : $value,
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
