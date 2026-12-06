<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Limits sign-ups and password reset emails per IP address. Fortify's own routes have no limit for either,
 * and both can be used to create junk accounts or send email to strangers.
 */
class ThrottleAuthForms
{
    public function handle(Request $request, Closure $next): Response
    {
        $limit = match (true) {
            ! $request->isMethod('post') => null,
            $request->routeIs('register.store') => ['signup', (int) config('limits.signups_per_hour')],
            $request->routeIs('password.email') => ['password-reset', (int) config('limits.password_resets_per_hour')],
            default => null,
        };

        if ($limit) {
            [$name, $max] = $limit;
            $key = "auth-form:{$name}:".$request->ip();

            if (RateLimiter::tooManyAttempts($key, $max)) {
                $minutes = (int) ceil(RateLimiter::availableIn($key) / 60);
                throw ValidationException::withMessages([
                    'email' => 'Too many attempts from your network. Try again in '.$minutes.' '.str('minute')->plural($minutes).'.',
                ])->status(429);
            }
            RateLimiter::hit($key, 3600);
        }

        return $next($request);
    }
}
