<?php

namespace App\Domain\Settings;

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final class SettingsValidator
{
    /**
     * @param  list<RuleField>  $fields
     * @param  array<string, mixed>  $values  keyed by setting key
     *
     * @throws ValidationException
     */
    public static function validate(array $fields, array $values): void
    {
        $allowed = array_map(fn (RuleField $f) => $f->key, $fields);
        $unknown = array_diff(array_keys($values), $allowed);
        if ($unknown !== []) {
            throw ValidationException::withMessages([
                reset($unknown) => 'This setting does not belong here.',
            ]);
        }

        // Keys contain dots, so validate each one on its own.
        $errors = [];
        foreach ($fields as $field) {
            if (! array_key_exists($field->key, $values)) {
                continue;
            }
            $rules = ['v' => $field->validationRules()];
            foreach ($field->itemRules() as $suffix => $itemRules) {
                $rules['v.'.$suffix] = $itemRules;
            }
            $validator = Validator::make(['v' => $values[$field->key]], $rules, [], ['v' => strtolower($field->label), 'v.*' => strtolower($field->label)]);
            if ($validator->fails()) {
                $errors[$field->key] = $validator->errors()->first();
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }
}
