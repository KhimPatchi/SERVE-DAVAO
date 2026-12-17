<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureOnboardingCompleted
{
    /**
     * Redirect authenticated users who have not completed onboarding to the setup page.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && $user->needsOnboarding() && ! $request->routeIs('onboarding.*', 'logout')) {
            return redirect()->route('onboarding.preferences');
        }

        return $next($request);
    }
}
