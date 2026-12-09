<?php

namespace App\Domain\Site;

/** One homepage question. $pending is true while the answer waits for an owner decision. */
final class Faq
{
    public function __construct(
        public readonly string $question,
        public readonly string $answer,
        public readonly bool $pending = false,
    ) {}
}
