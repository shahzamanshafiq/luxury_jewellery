<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Lets an admin or a rate-updater account through (the phone page); everyone else gets a 403. */
class EnsureCanUpdateRates
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user || ! $user->canUpdateRates()) {
            abort(403, 'You are not authorised to update the rates.');
        }

        return $next($request);
    }
}
