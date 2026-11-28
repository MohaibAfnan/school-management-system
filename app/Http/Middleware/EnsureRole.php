<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureRole
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();

        abort_unless($user && $user->is_active && $user->hasRole(...$roles), 403);

        if ($user->school_id && $user->role !== 'platform_admin') {
            $hasSubscription = $user->school?->subscriptions()
                ->where('status', 'active')
                ->where('starts_at', '<=', now())
                ->where('ends_at', '>', now())
                ->exists();

            abort_unless($hasSubscription, 403, 'This school does not have an active subscription.');
        }

        return $next($request);
    }
}
