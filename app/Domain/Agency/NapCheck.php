<?php

namespace App\Domain\Agency;

use App\Domain\Settings\BusinessIdentity;
use App\Domain\Settings\Policy;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;

/**
 * Local SEO: the business Name, Address and Phone must read the same in the footer, the structured data, the
 * contact page and llms.txt. Each source is fetched through the app (like SEO health) and compared with
 * Settings › Business details.
 */
final class NapCheck
{
    public function __construct(private readonly BusinessIdentity $business, private readonly Policy $policy) {}

    /** @return list<array{source: string, url: string, name: bool, address: bool, phone: bool}> */
    public function run(): array
    {
        $kernel = app(Kernel::class);
        $get = fn (string $url) => (string) rescue(fn () => $kernel->handle(Request::create($url))->getContent(), '', report: false);
        $home = $get(url('/'));

        $sources = [
            ['Footer', url('/'), preg_match_all('#<footer\b.*?</footer>#s', $home, $m) ? $this->text((string) end($m[0])) : ''],   // the site footer is the last one
            ['Structured data', url('/'), $this->schemaText($home)],
            ['Contact page', route('contact'), preg_match('#<main\b.*?</main>#s', $get(route('contact')), $m) ? $this->text($m[0]) : ''],
            ['llms.txt', url('/llms.txt'), $get(url('/llms.txt'))],
        ];

        return array_map(fn (array $s) => ['source' => $s[0], 'url' => $s[1]] + $this->compare($s[2]), $sources);
    }

    /** @return array{name: bool, address: bool, phone: bool} */
    public function compare(string $text): array
    {
        $flat = mb_strtolower(preg_replace('/\s+/', ' ', html_entity_decode($text, ENT_QUOTES)) ?? '');
        $digits = preg_replace('/\D/', '', $text) ?? '';
        $phone = substr(preg_replace('/\D/', '', (string) $this->business->phone()) ?? '', -10);
        $address = array_filter(array_map(fn ($p) => mb_strtolower(trim((string) $p)), [
            $this->policy->get('business.address_line1'), $this->policy->get('business.city'), $this->policy->get('business.zip'),
        ]));

        return [
            'name' => $flat !== '' && str_contains($flat, mb_strtolower($this->business->name())),
            'address' => $address !== [] && collect($address)->every(fn ($part) => str_contains($flat, $part)),
            'phone' => $phone !== '' && str_contains($digits, $phone),
        ];
    }

    /**
     * @param  list<array{source: string, url: string, name: bool, address: bool, phone: bool}>  $rows
     * @return list<string>
     */
    public static function issues(array $rows): array
    {
        $issues = [];
        foreach ($rows as $r) {
            foreach (['name' => 'Name', 'address' => 'Address', 'phone' => 'Phone'] as $k => $label) {
                if (! $r[$k]) {
                    $issues[] = "{$label} missing or different in: {$r['source']}";
                }
            }
        }

        return $issues;
    }

    private function text(string $html): string
    {
        return strip_tags(preg_replace('#<(script|style)\b.*?</\1>#s', ' ', $html) ?? '');
    }

    private function schemaText(string $html): string
    {
        preg_match_all('#<script type="application/ld\+json">(.*?)</script>#s', $html, $m);
        foreach ($m[1] as $json) {
            $node = json_decode($json, true);
            if (is_array($node) && ($node['@type'] ?? null) === 'AutoRental') {
                $a = $node['address'] ?? [];

                return implode(' ', [$node['name'] ?? '', $a['streetAddress'] ?? '', $a['addressLocality'] ?? '', $a['addressRegion'] ?? '', $a['postalCode'] ?? '', $node['telephone'] ?? '']);
            }
        }

        return '';
    }
}
