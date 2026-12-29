<?php

namespace App\Http\Middleware;

use App\Support\Devices;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Keeps "last active" on the devices list fresh, and signs this browser out
 * if it was signed out from another device or the account is blocked, however they signed in.
 */
class TrackDevice
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user) {
            return $next($request);
        }

        $device = Devices::current($user, $request);

        if ($user->isBlocked() || $device?->signed_out_at) {
            Auth::guard('web')->logoutCurrentDevice();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            if ($request->expectsJson() && ! $request->header('X-Inertia')) {
                abort(401);
            }

            return redirect()->route('login')->with('status', $user->isBlocked()
                ? 'This account is blocked. Write to '.config('app.contact_email').' if you think that’s a mistake.'
                : 'You were signed out of this device. Sign in again to carry on.');
        }

        if (! $device) {
            // Signed in before devices were tracked, or the cookie was cleared
            $user->devices()->create([
                'device_id' => Devices::id($request),
                'user_agent' => $request->userAgent(),
                'ip_address' => $request->ip(),
                'last_active_at' => now(),
            ]);
        } elseif (! $device->last_active_at || $device->last_active_at->lt(now()->subMinute())) {
            $device->forceFill(['last_active_at' => now(), 'ip_address' => $request->ip(), 'user_agent' => $request->userAgent()])->saveQuietly();
        }

        return $next($request);
    }
}
