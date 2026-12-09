<?php

namespace App\Domain\Settings;

/**
 * Who we are on agreements, invoices and receipts. The address is the office on destinrentacar.com
 * (80 Seascape Dr, Miramar Beach), never the old paper-form address (owner decision, Dec 9).
 */
class BusinessIdentity
{
    public function __construct(private Policy $policy) {}

    /** Legal company name, or null while the owner has not given it. */
    public function legalName(): ?string
    {
        $name = $this->policy->get('business.legal_name');

        return is_string($name) && $name !== '' ? $name : null;
    }

    /** @return list<string> */
    public function addressLines(): array
    {
        $street = (string) $this->policy->get('business.address_line1');
        $city = trim(sprintf('%s, %s %s', $this->policy->get('business.city'), $this->policy->get('business.state'), $this->policy->get('business.zip')), ', ');

        return array_values(array_filter([$street, $city]));
    }

    public function name(): string
    {
        return (string) ($this->policy->get('business.name') ?: 'Destin Rent A Car');
    }

    /** "80 Seascape Dr, Miramar Beach, FL 32550" */
    public function addressOneLine(): string
    {
        return implode(', ', $this->addressLines());
    }

    public function phone(): ?string
    {
        return $this->text('business.phone');
    }

    /** tel: / sms: target in E.164, e.g. +18506299209. */
    public function phoneE164(): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $this->phone());

        if ($digits === '' || $digits === null) {
            return null;
        }

        return '+'.(strlen($digits) === 10 ? '1'.$digits : $digits);
    }

    public function email(): ?string
    {
        return $this->text('business.email');
    }

    /** wa.me link, or null when no WhatsApp number is set. */
    public function whatsappUrl(): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $this->text('business.whatsapp'));

        return $digits ? 'https://wa.me/'.(strlen($digits) === 10 ? '1'.$digits : $digits) : null;
    }

    public function facebookUrl(): ?string
    {
        return $this->text('business.facebook_url');
    }

    public function instagramUrl(): ?string
    {
        return $this->text('business.instagram_url');
    }

    /** Google Maps directions to the office. */
    public function directionsUrl(): string
    {
        return 'https://www.google.com/maps/dir/?api=1&destination='.rawurlencode($this->addressOneLine());
    }

    private function text(string $key): ?string
    {
        $value = $this->policy->get($key);

        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }
}
