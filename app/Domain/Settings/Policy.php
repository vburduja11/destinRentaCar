<?php

namespace App\Domain\Settings;

use App\Models\Setting;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * The one way code reads settings and policy values. Cached; the cache is
 * cleared whenever a setting is saved.
 *
 * Unapproved values are still used (so the app works during setup), but every
 * screen that shows one also shows the violet label.
 */
final class Policy
{
    private const CACHE_KEY = 'drc.settings.v1';

    /** @var Collection<string, array{value: mixed, status: SettingStatus}>|null */
    private ?Collection $memo = null;

    public function get(string $key, mixed $default = null): mixed
    {
        return $this->all()->get($key)['value'] ?? $default;
    }

    public function status(string $key): SettingStatus
    {
        return $this->all()->get($key)['status'] ?? SettingStatus::NotConfigured;
    }

    public function isApproved(string $key): bool
    {
        return $this->status($key) === SettingStatus::Approved;
    }

    /** Status of a whole rule: approved only when every field is approved. */
    public function ruleStatus(int $number): SettingStatus
    {
        $rule = PolicyCatalog::rule($number);

        $allApproved = collect($rule->fields)->every(fn (RuleField $f) => $this->status($f->key) === SettingStatus::Approved);
        if ($allApproved) {
            return SettingStatus::Approved;
        }

        $missing = collect($rule->fields)->contains(fn (RuleField $f) => $f->required && $this->get($f->key) === null);

        return $missing ? SettingStatus::NotConfigured : SettingStatus::NeedsClientApproval;
    }

    public function approvedRuleCount(): int
    {
        return collect(PolicyCatalog::rules())
            ->filter(fn (Rule $rule) => $this->ruleStatus($rule->number) === SettingStatus::Approved)
            ->count();
    }

    public function allRulesApproved(): bool
    {
        return $this->approvedRuleCount() === count(PolicyCatalog::rules());
    }

    public function flush(): void
    {
        $this->memo = null;
        Cache::forget(self::CACHE_KEY);
    }

    /** @return Collection<string, array{value: mixed, status: SettingStatus}> */
    private function all(): Collection
    {
        return $this->memo ??= collect(Cache::rememberForever(self::CACHE_KEY, fn () => Setting::query()
            ->get(['key', 'value', 'status'])
            ->mapWithKeys(fn (Setting $s) => [$s->key => ['value' => $s->value, 'status' => $s->status->value]])
            ->all()))
            ->map(fn (array $row) => ['value' => $row['value'], 'status' => SettingStatus::from($row['status'])]);
    }
}
