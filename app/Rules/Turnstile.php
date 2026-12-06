<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/** Checks the Cloudflare Turnstile token the sign-up form sends, so bots can't create accounts in bulk. */
class Turnstile implements ValidationRule
{
    public static function enabled(): bool
    {
        return filled(config('services.turnstile.site_key')) && filled(config('services.turnstile.secret_key'));
    }

    public function __construct(private ?string $ip = null) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $message = 'We couldn’t confirm you’re a person. Wait for the check to finish, then try again.';

        if (! is_string($value) || $value === '' || strlen($value) > 2048) {
            $fail($message);

            return;
        }

        try {
            $result = Http::asForm()->timeout(8)->post('https://challenges.cloudflare.com/turnstile/v0/siteverify', [
                'secret' => config('services.turnstile.secret_key'),
                'response' => $value,
                'remoteip' => $this->ip,
            ])->json();
        } catch (\Throwable $e) {
            Log::warning('Turnstile check failed: '.$e->getMessage());
            $fail('We couldn’t reach the bot check. Try again in a moment.');

            return;
        }

        if (! ($result['success'] ?? false)) {
            $fail($message);
        }
    }
}
