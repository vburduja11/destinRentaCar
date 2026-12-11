<?php

namespace App\Domain\Agency\Actions;

use App\Domain\Agency\IndexNow;
use App\Domain\Agency\PageOverrides;
use App\Jobs\PingIndexNow;
use App\Models\SeoOverride;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;

/** Agency › Page SEO: save one page's overrides. All fields empty = the override is removed (defaults again). */
final class SaveSeoOverride
{
    public const FIELDS = ['title', 'description', 'og_image', 'canonical', 'noindex', 'h1', 'intro'];

    /** @param  array<string, mixed>  $values */
    public function handle(User $user, string $pageKey, array $values, ?string $pageUrl = null): ?SeoOverride
    {
        Gate::forUser($user)->authorize('agency.manage');

        $values = collect(self::FIELDS)->mapWithKeys(fn ($f) => [$f => is_string($values[$f] ?? null) ? (trim($values[$f]) ?: null) : ($values[$f] ?? null)])->all();
        $values['noindex'] = (bool) $values['noindex'];
        Validator::make($values, [
            'title' => ['nullable', 'string', 'max:70'],
            'description' => ['nullable', 'string', 'max:200'],
            'og_image' => ['nullable', 'string', 'max:255', 'regex:#^(https://\S+|/?[A-Za-z0-9_./-]+\.(jpe?g|png|webp))$#i'],
            'canonical' => ['nullable', 'url:https,http', 'max:255'],
            'h1' => ['nullable', 'string', 'max:120'],
            'intro' => ['nullable', 'string', 'max:600'],
        ], [
            'title.max' => 'Keep the title to 70 characters at most (Google shows about 60).',
            'description.max' => 'Keep the description to 200 characters at most (Google shows about 155).',
            'og_image.regex' => 'Use an https image URL or a path under public/, like images/og/home.jpg.',
        ])->validate();

        $override = SeoOverride::query()->firstOrNew(['page_key' => $pageKey]);
        $empty = collect($values)->except('noindex')->filter()->isEmpty() && ! $values['noindex'];
        if ($empty) {
            $override->exists && $override->delete();
            $override = null;
        } else {
            $override->fill($values + ['updated_by' => $user->id])->save();
        }
        app(PageOverrides::class)->flush();

        if ($pageUrl && app(IndexNow::class)->enabled()) {
            PingIndexNow::dispatch([$pageUrl]);
        }

        return $override;
    }
}
