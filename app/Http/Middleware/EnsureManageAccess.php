<?php

namespace App\Http\Middleware;

use App\Domain\Manage\ManageAccess;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Manage My Booking pages open only in a browser that used the emailed link or code. */
class EnsureManageAccess
{
    public function __construct(private readonly ManageAccess $access) {}

    public function handle(Request $request, Closure $next): Response
    {
        $number = (string) $request->route('number');
        if (! $this->access->granted($number)) {
            return redirect()->route('booking.manage', ['number' => $number])->with('manage.expired', true);
        }

        return $next($request);
    }
}
