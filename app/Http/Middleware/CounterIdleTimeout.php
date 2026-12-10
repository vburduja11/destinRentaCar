<?php

namespace App\Http\Middleware;

use App\Enums\StaffRole;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/** Notion I8: the shared counter iPad signs Counter staff out after a quiet spell (DRC_COUNTER_IDLE_MINUTES). */
class CounterIdleTimeout
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = Auth::user();
        $minutes = (int) config('drc.counter_idle_minutes');
        if ($user instanceof User && $minutes > 0 && $user->hasRole(StaffRole::CounterStaff->value)) {
            $last = (int) $request->session()->get('drc.last_seen', 0);
            if ($last > 0 && now()->getTimestamp() - $last > $minutes * 60) {
                Auth::guard()->logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                return redirect()->to(filament()->getLoginUrl());
            }
            $request->session()->put('drc.last_seen', now()->getTimestamp());
        }

        return $next($request);
    }
}
