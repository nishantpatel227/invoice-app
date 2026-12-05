<?php

namespace App\Listeners;

use App\Models\LoginEvent;
use App\Models\User;
use App\Notifications\NewDeviceSignIn;
use App\Support\Devices;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Events\Dispatcher;
use Illuminate\Support\Facades\Auth;
use Laravel\Fortify\Events\TwoFactorAuthenticationFailed;

/** Sign-in history, the list of signed-in devices, and the new-device email. */
class RecordSignIns
{
    public function subscribe(Dispatcher $events): array
    {
        return [
            Login::class => 'signedIn',
            Failed::class => 'failed',
            Lockout::class => 'lockedOut',
            TwoFactorAuthenticationFailed::class => 'twoFactorFailed',
            Logout::class => 'signedOut',
        ];
    }

    public function signedIn(Login $event): void
    {
        $request = request();

        // "Keep me signed in" bringing someone back isn't a new sign-in
        if (Auth::guard($event->guard)->viaRemember()) {
            return;
        }

        $user = $event->user;
        if (! $user instanceof User) {
            return;
        }
        $deviceId = Devices::id($request);
        $device = $user->devices()->firstOrNew(['device_id' => $deviceId]);
        $isNewDevice = ! $device->exists;
        $hasSignedInBefore = $user->loginEvents()->where('event', 'signed_in')->exists();

        $device->fill([
            'user_agent' => $request->userAgent(),
            'ip_address' => $request->ip(),
            'last_active_at' => now(),
            'signed_out_at' => null,
        ])->save();

        $this->record('signed_in', $user, $user->email);

        // No idle timeout for people who asked to stay signed in
        if ($request->hasSession()) {
            $request->session()->put('auth.remembered', (bool) $event->remember);
        }

        if ($isNewDevice && $hasSignedInBefore) {
            $user->notify(new NewDeviceSignIn($request->userAgent(), $request->ip(), $this->method()));
        }
    }

    public function failed(Failed $event): void
    {
        $email = $event->credentials['email'] ?? null;
        $user = $event->user instanceof User ? $event->user : ($email ? User::where('email', $email)->first() : null);

        $this->record('failed', $user, $email);
    }

    public function lockedOut(Lockout $event): void
    {
        $email = $event->request->input('email');

        $this->record('locked_out', $email ? User::where('email', $email)->first() : null, $email);
    }

    public function twoFactorFailed(TwoFactorAuthenticationFailed $event): void
    {
        $this->record('two_factor_failed', $event->user, $event->user->email);
    }

    public function signedOut(Logout $event): void
    {
        if ($event->user instanceof User) {
            $event->user->devices()->where('device_id', Devices::id(request()))->update(['signed_out_at' => now()]);
        }
    }

    private function record(string $event, ?User $user, ?string $email): void
    {
        $request = request();

        LoginEvent::create([
            'user_id' => $user?->id,
            'email' => $email ? mb_substr(strtolower($email), 0, 255) : null,
            'event' => $event,
            'method' => $this->method(),
            'ip_address' => $request->ip(),
            'user_agent' => mb_substr((string) $request->userAgent(), 0, 1000),
            'device_id' => Devices::id($request),
        ]);
    }

    /** How they signed in, from the route that did it. */
    private function method(): ?string
    {
        $route = request()->route();

        return match ($route?->getName()) {
            'passkey.login' => 'passkey',
            'social.callback' => $route->parameter('provider'),
            'login.store', 'two-factor.login.store' => 'password',
            default => null,
        };
    }
}
