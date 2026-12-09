<?php

namespace App\Domain\Payments;

/** Who pays at checkout. Licenses, birth dates and insurance are saved with drivers (Phase 7). */
final readonly class Renter
{
    public string $email;

    public function __construct(
        public string $name,
        string $email,
        public ?string $phone,
    ) {
        $this->email = mb_strtolower(trim($email));
    }
}
