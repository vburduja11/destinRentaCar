<?php

namespace App\Domain\Agency;

use App\Models\NotFoundHit;
use App\Models\Redirect;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;

/** Agency › Redirects, cached as one path → [id, to, status] map (cleared on every change). */
final class Redirects
{
    private const CACHE = 'agency.redirects';

    /** @return array{0: int, 1: string, 2: int}|null */
    public function match(string $path): ?array
    {
        $map = Cache::rememberForever(self::CACHE, fn () => Redirect::query()->get(['id', 'from_path', 'to_url', 'status'])
            ->mapWithKeys(fn (Redirect $r) => [$r->from_path => [$r->id, $r->to_url, $r->status]])->all());

        return $map[Redirect::normalise($path)] ?? null;
    }

    public static function flush(): void
    {
        Cache::forget(self::CACHE);
    }

    /** Saves (or updates) a redirect after checking it does not loop. */
    public function save(string $from, string $to, int $status, ?int $by = null, ?Redirect $existing = null): Redirect
    {
        $from = Redirect::normalise($from);
        $toPath = str_starts_with($to, '/') ? Redirect::normalise($to) : (parse_url($to, PHP_URL_HOST) === parse_url(url('/'), PHP_URL_HOST) ? Redirect::normalise($to) : null);
        if ($from === '/' || $toPath === $from) {
            throw ValidationException::withMessages(['from_path' => 'A redirect cannot send a page to itself or move the home page.']);
        }
        if (! in_array($status, [301, 302], true)) {
            throw ValidationException::withMessages(['status' => 'Use 301 (moved for good) or 302 (for now).']);
        }
        if ($toPath !== null && ($next = Redirect::query()->where('from_path', $toPath)->first()) && Redirect::normalise($next->to_url) === $from) {
            throw ValidationException::withMessages(['to_url' => 'That would make a loop with the redirect from '.$toPath.'.']);
        }

        $redirect = $existing ?? new Redirect;
        $redirect->fill(['from_path' => $from, 'to_url' => $to, 'status' => $status, 'created_by' => $redirect->created_by ?? $by])->save();
        NotFoundHit::query()->where('path', $from)->delete();
        self::flush();

        return $redirect;
    }
}
