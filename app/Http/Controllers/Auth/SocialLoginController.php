<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\SocialAccount;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Socialite\Facades\Socialite;

/** "Sign in with Google / Microsoft". Respects two-factor sign-in. */
class SocialLoginController extends Controller
{
    public const PROVIDERS = ['google' => 'Google', 'microsoft' => 'Microsoft'];

    /** Providers with credentials in .env, for the sign-in buttons. */
    public static function enabledProviders(): array
    {
        return collect(self::PROVIDERS)
            ->filter(fn ($label, $key) => filled(config("services.{$key}.client_id")))
            ->map(fn ($label, $key) => ['key' => $key, 'label' => $label])
            ->values()->all();
    }

    public function redirect(string $provider)
    {
        abort_unless($this->enabled($provider), 404);

        return Socialite::driver($provider)->redirect();
    }

    public function callback(Request $request, string $provider)
    {
        abort_unless($this->enabled($provider), 404);

        try {
            $remote = Socialite::driver($provider)->user();
        } catch (\Throwable) {
            return redirect()->route('login')->withErrors(['email' => 'Sign-in with '.self::PROVIDERS[$provider].' didn’t finish. Please try again.']);
        }

        if (! $remote->getEmail()) {
            return redirect()->route('login')->withErrors(['email' => self::PROVIDERS[$provider].' didn’t share an email address, so we can’t sign you in.']);
        }

        $account = SocialAccount::where('provider', $provider)->where('provider_id', $remote->getId())->first();

        // Signed in already: connect this provider to the current account (from Profile)
        if ($request->user()) {
            if ($account && $account->user_id !== $request->user()->id) {
                $this->toast('That '.self::PROVIDERS[$provider].' account is connected to another InvoLeaf account.', 'error');
            } elseif (! $account) {
                $request->user()->socialAccounts()->create(['provider' => $provider, 'provider_id' => $remote->getId(), 'email' => $remote->getEmail()]);
                $this->toast(self::PROVIDERS[$provider].' connected. You can now sign in with it.');
            }

            return redirect()->to(route('profile.edit').'#security');
        }

        $existing = $account ? null : User::where('email', $remote->getEmail())->first();

        // Only link to an existing account by email when the provider has verified that email
        if ($existing && ! $this->emailIsVerified($provider, $remote)) {
            return redirect()->route('login')->withErrors(['email' => 'You already have an account with this email. Sign in with your password, then connect '.self::PROVIDERS[$provider].' from your profile.']);
        }

        $user = DB::transaction(function () use ($provider, $remote, $account, $existing) {
            if ($account) {
                return $account->user;
            }

            $user = $existing;
            if (! $user) {
                $user = User::create([
                    'name' => $remote->getName() ?: Str::before($remote->getEmail(), '@'),
                    'email' => $remote->getEmail(),
                    'password' => Str::password(32),
                ]);
                // Anyone can put any address on a Microsoft account, so those confirm it by email like everyone else
                $this->emailIsVerified($provider, $remote)
                    ? $user->forceFill(['email_verified_at' => now()])->save()
                    : $user->sendEmailVerificationNotification();
            }

            $user->socialAccounts()->create([
                'provider' => $provider,
                'provider_id' => $remote->getId(),
                'email' => $remote->getEmail(),
            ]);

            return $user;
        });

        // Accounts with two-factor sign-in still need their code
        if ($user->hasEnabledTwoFactorAuthentication()) {
            $request->session()->put(['login.id' => $user->getKey(), 'login.remember' => true]);

            return redirect()->route('two-factor.login');
        }

        Auth::login($user, remember: true);
        $request->session()->regenerate();

        // Brand-new accounts set up their business first
        return $user->wasRecentlyCreated ? redirect()->route('setup') : redirect()->intended(route('dashboard'));
    }

    /** Google says whether it verified the address; Microsoft's multi-tenant sign-in doesn't guarantee it. */
    private function emailIsVerified(string $provider, $remote): bool
    {
        return $provider === 'google' && ($remote->user['email_verified'] ?? $remote->user['verified_email'] ?? false) === true;
    }

    private function enabled(string $provider): bool
    {
        return array_key_exists($provider, self::PROVIDERS) && filled(config("services.{$provider}.client_id"));
    }
}
