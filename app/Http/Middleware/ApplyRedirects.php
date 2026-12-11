<?php

namespace App\Http\Middleware;

use App\Domain\Agency\Redirects;
use App\Models\Redirect;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Agency › Redirects: an old public path is sent on (301/302) before routing, and the hit is counted. */
class ApplyRedirects
{
    public function __construct(private readonly Redirects $redirects) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! in_array($request->method(), ['GET', 'HEAD'], true) || str_starts_with($request->getPathInfo(), '/admin') || str_starts_with($request->getPathInfo(), '/livewire')) {
            return $next($request);
        }
        $match = rescue(fn () => $this->redirects->match($request->getPathInfo()), null, report: false);
        if ($match === null) {
            return $next($request);
        }
        [$id, $to, $status] = $match;
        rescue(fn () => Redirect::query()->whereKey($id)->update(['hits' => \DB::raw('hits + 1'), 'last_hit_at' => now()]), report: false);
        $query = $request->getQueryString();

        return redirect()->to(str_starts_with($to, '/') ? url($to).($query ? '?'.$query : '') : $to, $status);
    }
}
