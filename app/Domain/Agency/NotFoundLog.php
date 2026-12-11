<?php

namespace App\Domain\Agency;

use App\Models\NotFoundHit;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Agency › 404 log: public paths that answered 404 (not the admin, assets or obvious attack probes). */
final class NotFoundLog
{
    private const SKIP = '#^/(admin|livewire|filament|build|storage|_vitals|_share|\.well-known)(/|$)|\.(php|env|git|sql|bak|ini|asp|aspx|jsp|cgi|xml\.gz)$|wp-|xmlrpc#i';

    public function record(Request $request): void
    {
        $path = '/'.ltrim(mb_strtolower(mb_substr($request->getPathInfo(), 0, 255)), '/');
        if (! $request->isMethod('GET') || preg_match(self::SKIP, $path)) {
            return;
        }
        $referrer = $request->headers->get('referer');
        $now = now();

        DB::table('not_found_hits')->upsert(
            [['path' => $path, 'hits' => 1, 'referrer' => $referrer ? mb_substr($referrer, 0, 500) : null, 'first_seen_at' => $now, 'last_seen_at' => $now]],
            ['path'],
            ['hits' => DB::raw('hits + 1'), 'last_seen_at' => $now, 'referrer' => DB::raw('COALESCE(VALUES(referrer), referrer)')],
        );
    }

    /** @return Collection<int, NotFoundHit> */
    public function open(): Collection
    {
        return NotFoundHit::query()->whereNull('ignored_at')->orderByDesc('hits')->orderByDesc('last_seen_at')->limit(200)->get();
    }
}
