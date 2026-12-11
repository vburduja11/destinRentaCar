<?php

namespace App\Domain\Site\Seo;

/** The SeoPage for this request, worked out once (layout, H1 override and the answer box share it). */
final class CurrentPage
{
    private const KEY = '_drc_seo_page';

    /** Kept on the request itself, so a long-running process never mixes up two requests. */
    public function page(): ?SeoPage
    {
        $request = request();
        if (! $request->attributes->has(self::KEY)) {
            // Resolved inside rescue(): error pages must render even when the database is down.
            $request->attributes->set(self::KEY, rescue(fn () => app(PublicPages::class)->forRequest($request), null, report: false));
        }

        return $request->attributes->get(self::KEY);
    }

    public function h1(): ?string
    {
        return $this->page()?->h1;
    }

    public function intro(): ?string
    {
        return $this->page()?->intro;
    }
}
