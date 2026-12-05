<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Auth\SocialLoginController;
use App\Http\Requests\ProfileUpdateRequest;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Redirect;
use Inertia\Inertia;
use Inertia\Response;

class ProfileController extends Controller
{
    /**
     * Display the user's profile form.
     */
    public function edit(Request $request): Response
    {
        $user = $request->user();

        return Inertia::render('Profile/Edit', [
            'mustVerifyEmail' => $user instanceof MustVerifyEmail,
            'status' => session('status'),
            'twoFactor' => [
                'enabled' => $user->hasEnabledTwoFactorAuthentication(),
                'pending' => filled($user->two_factor_secret) && ! $user->two_factor_confirmed_at,
            ],
            'passkeys' => $user->passkeys()->latest()->get(['id', 'name', 'created_at', 'last_used_at']),
            'socialAccounts' => $user->socialAccounts()->get(['id', 'provider', 'email', 'created_at']),
            'socialProviders' => SocialLoginController::enabledProviders(),
        ]);
    }

    /**
     * Update the user's profile information.
     */
    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        $request->user()->fill($request->validated());

        if ($request->user()->isDirty('email')) {
            $request->user()->email_verified_at = null;
        }

        $request->user()->save();
        $this->toast('Profile saved.');

        return Redirect::route('profile.edit');
    }

    /** Disconnect a Google / Microsoft sign-in. Accounts created that way can set a password with "Forgot password". */
    public function disconnectSocial(Request $request, int $account): RedirectResponse
    {
        $request->user()->socialAccounts()->whereKey($account)->delete();
        $this->toast('Disconnected. You can still sign in with your password.');

        return back();
    }

    /**
     * Delete the user's account.
     */
    public function destroy(Request $request): RedirectResponse
    {
        $request->validate([
            'password' => ['required', 'current_password'],
        ]);

        $user = $request->user();

        Auth::logout();

        $user->delete();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return Redirect::to('/');
    }
}
