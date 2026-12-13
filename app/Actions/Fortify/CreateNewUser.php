<?php

namespace App\Actions\Fortify;

use App\Models\User;
use App\Rules\Turnstile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\CreatesNewUsers;

class CreateNewUser implements CreatesNewUsers
{
    use PasswordValidationRules;

    /**
     * Validate and create a newly registered user.
     *
     * @param  array<string, string>  $input
     *
     * @throws ValidationException
     */
    public function create(array $input): User
    {
        Validator::make($input, [
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'required',
                'string',
                'email',
                'max:255',
                Rule::unique(User::class),
            ],
            'password' => $this->passwordRules(),
            // The bot check, when keys are set (Cloudflare's test keys locally, real ones in production)
            'cf-turnstile-response' => Turnstile::enabled() ? ['required', new Turnstile(request()->ip())] : [],
        ], [
            'cf-turnstile-response.required' => 'Wait a moment for the bot check to finish, then try again.',
        ])->validate();

        $user = User::create([
            'name' => $input['name'],
            'email' => $input['email'],
            'password' => Hash::make($input['password']),
        ]);

        // Signed up from the paid plan's "Start your free trial" (pricing page, /register?trial=1)
        if (filter_var($input['trial'] ?? false, FILTER_VALIDATE_BOOL) && $user->currentTeam()->first()?->canStartTrial()) {
            $user->currentTeam()->first()->startTrial();
        }

        return $user;
    }
}
