<?php

namespace App\Domain\Agency;

use App\Models\SeoOverride;
use Illuminate\Support\Collection;

/** Agency › Page SEO overrides, read once per request. Empty or missing = the generated default. */
final class PageOverrides
{
    private const KEY = '_drc_seo_overrides';

    public function for(string $key): ?SeoOverride
    {
        $attributes = request()->attributes;
        if (! $attributes->has(self::KEY)) {
            $attributes->set(self::KEY, rescue(fn () => SeoOverride::query()->get()->keyBy('page_key'), collect(), report: false));
        }

        /** @var Collection<string, SeoOverride> $all */
        $all = $attributes->get(self::KEY);

        return $all->get($key);
    }

    public function flush(): void
    {
        request()->attributes->remove(self::KEY);
    }
}
