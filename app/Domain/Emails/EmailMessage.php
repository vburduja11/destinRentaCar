<?php

namespace App\Domain\Emails;

use App\Domain\Documents\DocumentKind;
use Illuminate\Database\Eloquent\Model;

/**
 * One email in the shared Figma layout: logo + status pill, eyebrow, heading, intro,
 * a details table, one button and a footnote. Attachments are document kinds (with their source)
 * plus the optional calendar file.
 */
final class EmailMessage
{
    /**
     * @param  list<array{0: string, 1: string}>  $rows
     * @param  list<array{kind: DocumentKind, source: ?Model}>  $documents
     * @param  list<array{0: string, 1: list<array{0: string, 1: string}>}>  $sections  titled detail tables (airport emails)
     * @param  list<string>  $steps  numbered steps under the details
     */
    public function __construct(
        public readonly string $subject,
        public readonly string $eyebrow,
        public readonly string $heading,
        public readonly string $intro,
        public readonly array $rows = [],
        public readonly ?string $buttonLabel = null,
        public readonly ?string $buttonUrl = null,
        public readonly ?string $note = null,
        public readonly ?string $pill = null,
        public readonly string $tone = 'ok',          // ok | info | warn | danger | brand
        public readonly array $documents = [],
        public readonly bool $calendar = false,
        public readonly array $sections = [],
        public readonly array $steps = [],
        public readonly ?string $secondaryLabel = null,
        public readonly ?string $secondaryUrl = null,
    ) {}
}
