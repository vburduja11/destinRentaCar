<?php

use App\Domain\Documents\TermsColumns;

/* Owner, Dec 10: the agreement terms sit on one page in two columns (dompdf has no CSS columns, so we split). */

it('splits the terms into two halves at a section heading, keeping every block once and in order', function () {
    $html = '';
    foreach (range(1, 6) as $n) {
        $html .= "<h2>{$n}. SECTION</h2><p>".str_repeat("Words of section {$n}. ", 20).'</p><ul><li>Item</li></ul>';
    }

    [$left, $right] = TermsColumns::split($html);

    expect($right)->toStartWith('<h2>4. SECTION</h2>')
        ->and($left)->toStartWith('<h2>1. SECTION</h2>')->toContain('3. SECTION')->not->toContain('4. SECTION')
        ->and(strip_tags($left.$right))->toBe(strip_tags($html));
});

it('keeps short or heading-less terms in the left column', function () {
    expect(TermsColumns::split('<p>Only one paragraph.</p>'))->toBe(['<p>Only one paragraph.</p>', ''])
        ->and(TermsColumns::split(''))->toBe(['', '']);
});
