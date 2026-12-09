<?php

namespace App\Domain\Settings;

/** One of the 27 client policies, shown as one plain question. */
final readonly class Rule
{
    /** @param  list<RuleField>  $fields */
    public function __construct(
        public int $number,
        public SettingGroup $group,
        public string $title,
        public string $question,
        public string $help,
        public string $whatChanges,
        public array $fields,
    ) {}

    /** @return list<string> */
    public function keys(): array
    {
        return array_map(fn (RuleField $f) => $f->key, $this->fields);
    }
}
