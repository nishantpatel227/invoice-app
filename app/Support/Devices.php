<?php

namespace App\Support;

use App\Models\User;
use App\Models\UserDevice;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Recognises a browser across visits with a long-lived, encrypted cookie. */
class Devices
{
    public const COOKIE = 'involeaf_device';

    /** This browser's id, set on first sight. */
    public static function id(Request $request): string
    {
        if ($id = $request->attributes->get(self::COOKIE) ?? $request->cookie(self::COOKIE)) {
            return $id;
        }

        $id = Str::random(40);
        $request->attributes->set(self::COOKIE, $id);
        Cookie::queue(Cookie::make(self::COOKIE, $id, 60 * 24 * 365 * 5, httpOnly: true, sameSite: 'lax'));

        return $id;
    }

    /** End every session on every device, "keep me signed in" too. */
    public static function signOutEverywhere(User $user): void
    {
        $user->forceFill(['remember_token' => Str::random(60)])->saveQuietly();
        $user->devices()->whereNull('signed_out_at')->update(['signed_out_at' => now()]);
        if (config('session.driver') === 'database') {
            DB::table(config('session.table', 'sessions'))->where('user_id', $user->id)->delete();
        }
    }

    public static function current(User $user, Request $request): ?UserDevice
    {
        return $user->devices()->where('device_id', self::id($request))->first();
    }
}
