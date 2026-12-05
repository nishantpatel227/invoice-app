<?php

namespace App\Providers;

use App\Listeners\RecordSignIns;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use SocialiteProviders\Manager\SocialiteWasCalled;
use SocialiteProviders\Microsoft\MicrosoftExtendSocialite;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Vite::prefetch(concurrency: 3);

        // Passwords: at least 8 characters, and never one found in a known data breach
        // (checked against Have I Been Pwned with k-anonymity; skipped in tests).
        Password::defaults(fn () => $this->app->runningUnitTests()
            ? Password::min(8)
            : Password::min(8)->uncompromised());

        // "Sign in with Microsoft"
        Event::listen(SocialiteWasCalled::class, [MicrosoftExtendSocialite::class, 'handle']);

        // Sign-in history, signed-in devices and new-device emails
        Event::subscribe(RecordSignIns::class);
    }
}
