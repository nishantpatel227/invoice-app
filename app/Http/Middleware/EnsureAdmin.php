<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The admin area (#201) is only for the accounts in ADMIN_EMAILS, with a confirmed email and two-factor sign-in.
 * Everyone else, signed in or not, gets the same 404 as for a page that doesn't exist.
 */
class EnsureAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        abort_unless(
            $user
            && in_array(strtolower($user->email), config('admin.emails'), true)
            && $user->hasVerifiedEmail()
            && $user->hasEnabledTwoFactorAuthentication(),
            404,
        );

        $response = $next($request);
        $response->headers->set('Cache-Control', 'no-store, private');
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');

        return $response;
    }
}
