<?php

namespace App\Domain\Settings;

use Illuminate\Validation\Rule as ValidationRule;

/** One stored value: a row in the `settings` table. */
final readonly class RuleField
{
    /**
     * @param  array<string, string>  $options  choice / multichoice: key => label
     * @param  list<int>  $presets  quick-pick tiles for numbers (Figma: 21 · 23 · 25 · Other)
     * @param  bool  $awaitingOwner  seeded as "Needs client approval" even with no value: the question is put to the owner
     */
    public function __construct(
        public string $key,
        public string $label,
        public SettingType $type,
        public mixed $default = null,
        public ?string $help = null,
        public array $options = [],
        public array $presets = [],
        public ?string $unit = null,
        public bool $required = true,
        public ?int $min = null,
        public ?int $max = null,
        public bool $ownerOnly = false,
        public ?SettingGroup $group = null,
        public bool $awaitingOwner = false,
    ) {}

    /** @return list<mixed> Laravel validation rules for this value. */
    public function validationRules(): array
    {
        $rules = ['nullable'];

        return match ($this->type) {
            SettingType::Money => [...$rules, 'integer', 'min:0', 'max:100000000'],
            SettingType::Percent => [...$rules, 'integer', 'min:0', 'max:10000'],
            SettingType::Integer, SettingType::Duration => [
                ...$rules, 'integer', 'min:'.($this->min ?? 0),
                ...($this->max !== null ? ['max:'.$this->max] : []),
            ],
            SettingType::Boolean => [...$rules, 'boolean:strict'],
            SettingType::Choice => [...$rules, 'string', ValidationRule::in(array_keys($this->options))],
            SettingType::MultiChoice => [...$rules, 'array'],
            SettingType::Text => [...$rules, 'string', 'max:5000'],
        };
    }

    /** @return array<string, list<mixed>> extra rules for list items */
    public function itemRules(): array
    {
        return $this->type === SettingType::MultiChoice
            ? ['*' => ['string', ValidationRule::in(array_keys($this->options))]]
            : [];
    }
}
