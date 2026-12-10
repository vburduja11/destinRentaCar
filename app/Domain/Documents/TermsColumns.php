<?php

namespace App\Domain\Documents;

use DOMDocument;
use DOMNode;

/**
 * The agreement terms on one PDF page in two columns (owner, Dec 10). dompdf has no CSS columns, so the terms
 * are cut at the section heading nearest the middle of the text; each block stays whole and in order.
 */
final class TermsColumns
{
    /** @return array{0: string, 1: string} left and right column HTML */
    public static function split(string $html): array
    {
        if (trim($html) === '') {
            return ['', ''];
        }
        $dom = new DOMDocument;
        libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="UTF-8"><div id="t">'.$html.'</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
        libxml_clear_errors();
        $root = $dom->getElementById('t');
        if ($root === null) {
            return [$html, ''];
        }

        /** @var list<array{html: string, length: int, heading: bool}> $blocks */
        $blocks = [];
        foreach ($root->childNodes as $node) {
            $out = (string) $dom->saveHTML($node);
            if (trim($out) === '') {
                continue;
            }
            $blocks[] = ['html' => $out, 'length' => mb_strlen(trim((string) $node->textContent)) + 40, 'heading' => self::isHeading($node)];
        }
        $total = array_sum(array_column($blocks, 'length'));

        // The heading whose start is closest to half the text.
        $cut = null;
        $best = PHP_INT_MAX;
        $seen = 0;
        foreach ($blocks as $i => $block) {
            if ($i > 0 && $block['heading'] && abs($seen - $total / 2) < $best) {
                $best = abs($seen - $total / 2);
                $cut = $i;
            }
            $seen += $block['length'];
        }
        if ($cut === null) {
            return [$html, ''];
        }
        $join = fn (array $part) => implode('', array_column($part, 'html'));

        return [$join(array_slice($blocks, 0, $cut)), $join(array_slice($blocks, $cut))];
    }

    private static function isHeading(DOMNode $node): bool
    {
        return in_array(strtolower($node->nodeName), ['h1', 'h2', 'h3'], true);
    }
}
