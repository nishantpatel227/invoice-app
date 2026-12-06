<?php

namespace Tests\Feature\Auth;

use App\Models\SocialAccount;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Fortify\Contracts\TwoFactorAuthenticationProvider;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;
use Mockery;
use Tests\TestCase;

class AccountSecurityTest extends TestCase
{
    use RefreshDatabase;

    private function withTwoFactor(User $user): User
    {
        $user->forceFill([
            'two_factor_secret' => encrypt('SECRETSECRETSECR'),
            'two_factor_recovery_codes' => encrypt(json_encode(['recovery-code-1', 'recovery-code-2'])),
            'two_factor_confirmed_at' => now(),
        ])->save();

        return $user;
    }

    public function test_users_with_two_factor_must_enter_a_code_after_their_password(): void
    {
        $user = $this->withTwoFactor(User::factory()->create());

        $this->post(route('login'), ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect(route('two-factor.login'));
        $this->assertGuest();

        $this->mock(TwoFactorAuthenticationProvider::class, fn ($m) => $m->shouldReceive('verify')->andReturn(true));
        $this->post(route('two-factor.login.store'), ['code' => '123456'])->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($user);
    }

    public function test_a_recovery_code_works_once(): void
    {
        $user = $this->withTwoFactor(User::factory()->create());

        $this->post(route('login'), ['email' => $user->email, 'password' => 'password']);
        $this->post(route('two-factor.login.store'), ['recovery_code' => 'recovery-code-1'])->assertRedirect(route('dashboard'));

        $this->assertNotContains('recovery-code-1', $user->fresh()->recoveryCodes());
    }

    public function test_two_factor_setup_needs_a_recent_password(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->postJson(route('two-factor.enable'))->assertStatus(423);

        $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()])
            ->postJson(route('two-factor.enable'))->assertOk();
        $this->assertNotNull($user->fresh()->two_factor_secret);
        $this->assertNull($user->fresh()->two_factor_confirmed_at, 'not on until a code is confirmed');
    }

    public function test_profile_shows_security_state(): void
    {
        $user = $this->withTwoFactor(User::factory()->create());

        $this->actingAs($user)->get(route('profile.edit'))
            ->assertInertia(fn ($page) => $page->where('twoFactor.enabled', true)->has('passkeys', 0)->has('socialProviders'));
    }

    public function test_too_many_failed_sign_ins_show_a_clear_message(): void
    {
        $user = User::factory()->create();

        foreach (range(1, 5) as $i) {
            $this->post(route('login'), ['email' => $user->email, 'password' => 'wrong']);
        }

        $this->post(route('login'), ['email' => $user->email, 'password' => 'wrong'])
            ->assertSessionHasErrors('email');
        $this->assertStringStartsWith('Too many sign-in attempts. For your security, try again in', session('errors')->first('email'));
    }

    public function test_social_buttons_only_show_for_configured_providers(): void
    {
        config(['services.google.client_id' => 'abc', 'services.microsoft.client_id' => null]);

        $this->get(route('login'))->assertInertia(fn ($page) => $page->where('socialProviders', [['key' => 'google', 'label' => 'Google']]));
        $this->get(route('social.redirect', 'microsoft'))->assertNotFound();
    }

    private function fakeSocialUser(string $email, bool $verified = true): void
    {
        $remote = (new SocialiteUser)->map(['id' => 'g-123', 'name' => 'Pat Lee', 'email' => $email])->setRaw(['email_verified' => $verified]);
        $driver = Mockery::mock();
        $driver->shouldReceive('user')->andReturn($remote);
        Socialite::shouldReceive('driver')->with('google')->andReturn($driver);
        config(['services.google.client_id' => 'abc']);
    }

    public function test_social_sign_in_creates_a_verified_account(): void
    {
        $this->fakeSocialUser('pat@example.com');

        // New accounts set up their business first
        $this->get(route('social.callback', 'google'))->assertRedirect(route('setup'));

        $user = User::where('email', 'pat@example.com')->firstOrFail();
        $this->assertAuthenticatedAs($user);
        $this->assertTrue($user->hasVerifiedEmail());
        $this->assertSame('g-123', SocialAccount::firstOrFail()->provider_id);
    }

    public function test_social_sign_in_does_not_take_over_an_account_with_an_unverified_email(): void
    {
        User::factory()->create(['email' => 'pat@example.com']);
        $this->fakeSocialUser('pat@example.com', verified: false);

        $this->get(route('social.callback', 'google'))->assertRedirect(route('login'))->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->assertSame(0, SocialAccount::count());
    }

    public function test_social_sign_in_still_asks_for_the_two_factor_code(): void
    {
        $user = $this->withTwoFactor(User::factory()->create(['email' => 'pat@example.com']));
        $this->fakeSocialUser('pat@example.com');

        $this->get(route('social.callback', 'google'))->assertRedirect(route('two-factor.login'));
        $this->assertGuest();
        $this->assertSame($user->id, session('login.id'));
    }
}
