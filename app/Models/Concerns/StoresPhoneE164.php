<?php

namespace App\Models\Concerns;

use App\Domain\Input\Phone;
use Illuminate\Database\Eloquent\Casts\Attribute;

/**
 * fix/input-validation: "phone" is saved in E.164 whenever it parses (forms already validate it; this is the safety
 * net for imports and the admin). phoneDisplay() is what people read; phoneTel() is the tel: link.
 */
trait StoresPhoneE164
{
    /** @return Attribute<string|null, string|null> */
    protected function phone(): Attribute
    {
        return Attribute::make(set: function (?string $value) {
            $value = trim((string) $value);

            return $value === '' ? null : (Phone::toE164($value) ?? $value);
        });
    }

    public function phoneDisplay(): string
    {
        return Phone::display($this->phone);
    }

    public function phoneTel(): string
    {
        return Phone::tel($this->phone);
    }
}
