<?php

namespace App\Domain\Input;

use Illuminate\Support\Facades\Log;

/**
 * MX record (or A/AAAA as the implicit mail host, RFC 5321). A "null MX" (RFC 7505) means the domain takes no mail.
 * When the DNS lookup itself fails we accept the address rather than block a booking, and log it.
 * Outside production the reserved example domains (RFC 2606: example.com, *.test …) pass, for sample data.
 */
final class DnsMailDomains implements MailDomains
{
    public function accepts(string $domain): bool
    {
        $domain = rtrim(mb_strtolower($domain), '.');
        if (! app()->environment('production') && preg_match('/(^|\.)(example\.(com|net|org)|test|example|localhost)$/', $domain)) {
            return true;
        }
        if (! str_contains($domain, '.')) {
            return false;   // "gmail": no public mail domain is a single label
        }
        $mx = @dns_get_record($domain, DNS_MX);
        if ($mx === false) {
            Log::warning('Email domain check: DNS lookup failed, address accepted', ['domain' => $domain]);

            return true;
        }
        if ($mx !== []) {
            return ! (count($mx) === 1 && in_array(rtrim((string) ($mx[0]['target'] ?? ''), '.'), [''], true));
        }

        return checkdnsrr($domain, 'A') || checkdnsrr($domain, 'AAAA');
    }
}
