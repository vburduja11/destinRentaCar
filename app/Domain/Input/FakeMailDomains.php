<?php

namespace App\Domain\Input;

/** Tests: every domain takes mail except *.invalid, names starting with "no-dns", and single labels like "gmail" (no network). */
final class FakeMailDomains implements MailDomains
{
    public function accepts(string $domain): bool
    {
        $domain = mb_strtolower($domain);

        return str_contains($domain, '.') && ! str_ends_with($domain, '.invalid') && ! str_starts_with($domain, 'no-dns');
    }
}
