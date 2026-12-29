<?php

use App\Models\AdminAction;
use App\Models\Invoice;
use App\Models\Team;
use App\Models\User;
use App\Notifications\AccountCreated;
use App\Notifications\ChangedBySupport;
use App\Notifications\QueuedResetPassword;
use App\Notifications\QueuedVerifyEmail;
use App\Notifications\TrialEnded;
use App\Services\StripeBilling;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as StripeRequest;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;

// The owner's admin area (#201), step 2: managing users and solving support problems.

uses(RefreshDatabase::class);

beforeEach(function () {
    Notification::fake();
    Http::preventStrayRequests();
    config(['admin.emails' => ['owner@example.test'], 'services.stripe.secret' => 'sk_test_fake']);
    $this->admin = User::factory()->onFreePlan()->create(['email' => 'owner@example.test']);
    $this->admin->forceFill(['two_factor_secret' => 'x', 'two_factor_confirmed_at' => now()])->save();
    $this->user = User::factory()->onFreePlan()->create(['name' => 'Casey', 'email' => 'casey@example.test']);
    $this->team = $this->user->ownedTeams()->first();
    $this->url = "/admin/users/{$this->user->id}";
    $this->actingAs($this->admin)->withSession(['auth.password_confirmed_at' => time()]);
});

function subscribed(Team $team, array $extra = []): void
{
    $team->forceFill(['plan' => 'paid', 'stripe_customer_id' => 'cus_1', 'stripe_subscription_id' => 'sub_1', 'subscription_status' => 'active', 'subscription_renews_at' => now()->addDays(20), ...$extra])->save();
}

it('keeps every action away from everyone else, and asks for the password', function () {
    $routes = collect(Route::getRoutes()->getRoutes())->filter(fn ($r) => str_starts_with((string) $r->getName(), 'admin.') && ! in_array('GET', $r->methods(), true));
    expect($routes)->toHaveCount(18);

    foreach ($routes as $route) {
        $url = '/'.strtr($route->uri(), ['{user}' => $this->user->id, '{team}' => $this->team->id]);
        $method = $route->methods()[0];
        expect($route->gatherMiddleware())->toContain('admin')->toContain('password.confirm');

        $this->actingAs($this->user)->call($method, $url)->assertNotFound();
        $this->actingAs($this->admin)->withSession(['auth.password_confirmed_at' => 0])->call($method, $url)->assertRedirect(route('password.confirm'));
    }
    expect(AdminAction::count())->toBe(0);
});

it('creates an account whose owner chooses the password', function () {
    $this->post('/admin/users', ['name' => 'New Person', 'email' => 'new@example.test'])->assertRedirect();
    $new = User::where('email', 'new@example.test')->firstOrFail();
    expect($new->ownedTeams()->count())->toBe(1)->and($new->hasVerifiedEmail())->toBeFalse();

    $token = null;
    Notification::assertSentTo($new, AccountCreated::class, function ($n) use (&$token) {
        $token = $n->token;

        return true;
    });
    auth()->logout();
    $this->post('/reset-password', ['token' => $token, 'email' => $new->email, 'password' => 'a-good-password', 'password_confirmation' => 'a-good-password'])->assertSessionHasNoErrors();
    // The link came to their inbox, so the address is confirmed too
    expect($new->fresh()->hasVerifiedEmail())->toBeTrue();
    $this->post('/login', ['email' => $new->email, 'password' => 'a-good-password'])->assertSessionHasNoErrors();
    $this->assertAuthenticatedAs($new->fresh());
});

it('refuses an email someone already has', function () {
    $this->post('/admin/users', ['name' => 'Twin', 'email' => 'casey@example.test'])->assertSessionHasErrors('email');
    $this->put($this->url, ['name' => 'Casey', 'email' => 'owner@example.test', 'reason' => 'x'])->assertSessionHasErrors('email');
});

it('changes the email, tells the old address and asks to confirm the new one', function () {
    $this->put($this->url, ['name' => 'Casey', 'email' => 'casey@new.test', 'reason' => 'Lost the old inbox'])->assertSessionHasNoErrors();
    expect($this->user->fresh())->email->toBe('casey@new.test')->email_verified_at->toBeNull();
    Notification::assertSentOnDemand(ChangedBySupport::class, fn ($n, $c, AnonymousNotifiable $to) => $to->routes['mail'] === 'casey@example.test');
    Notification::assertSentTo($this->user, QueuedVerifyEmail::class);
    expect(AdminAction::sole())->summary->toBe('Changed the email address')->reason->toBe('Lost the old inbox')
        ->detail->toBe('casey@example.test → casey@new.test')->admin_id->toBe($this->admin->id);
});

it('asks why before changing anything', function () {
    $this->post("{$this->url}/block")->assertSessionHasErrors('reason');
    $this->post("{$this->url}/teams/{$this->team->id}/free-pro")->assertSessionHasErrors('reason');
    $this->delete($this->url, ['typed' => $this->user->email])->assertSessionHasErrors('reason');
    expect($this->user->fresh()->isBlocked())->toBeFalse()->and(AdminAction::count())->toBe(0);
});

it('sends the password reset and confirmation emails', function () {
    $this->post("{$this->url}/password-reset");
    Notification::assertSentTo($this->user, QueuedResetPassword::class);
    $this->post("{$this->url}/verification")->assertNotFound(); // confirmed already
    $this->user->forceFill(['email_verified_at' => null])->save();
    $this->post("{$this->url}/verification")->assertRedirect();
    Notification::assertSentTo($this->user, QueuedVerifyEmail::class);
});

it('blocks someone at once, however they sign in, and unblocks them', function () {
    $this->user->forceFill(['password' => 'password'])->save();
    $this->post("{$this->url}/block", ['reason' => 'Spam'])->assertRedirect();
    expect($this->user->fresh()->isBlocked())->toBeTrue();

    // Someone still signed in is stopped on the next click
    $this->actingAs($this->user->fresh())->get('/dashboard')->assertRedirect('/login')
        ->assertSessionHas('status', fn ($s) => str_contains($s, 'blocked'));
    $this->assertGuest();
    // Signing in again doesn't help
    $this->post('/login', ['email' => 'casey@example.test', 'password' => 'password']);
    $this->get('/invoices')->assertRedirect('/login');
    $this->assertGuest();

    $this->actingAs($this->admin)->withSession(['auth.password_confirmed_at' => time()])->delete("{$this->url}/block", ['reason' => 'Sorted'])->assertRedirect();
    $this->actingAs($this->user->fresh())->get('/dashboard')->assertOk();
    expect(AdminAction::pluck('summary')->all())->toBe(['Blocked the account', 'Unblocked the account']);
});

it('stops automatic invoices and reminders for a blocked owner', function () {
    $this->team->startTrial();
    expect(Team::withPaidFeatures()->whereKey($this->team->id)->exists())->toBeTrue();
    $this->user->forceFill(['blocked_at' => now()])->save();
    expect(Team::withPaidFeatures()->whereKey($this->team->id)->exists())->toBeFalse();
});

it('signs out every device and turns off two-factor', function () {
    $this->user->devices()->create(['device_id' => 'laptop', 'last_active_at' => now()]);
    $this->user->forceFill(['two_factor_secret' => 'x', 'two_factor_confirmed_at' => now(), 'remember_token' => 'old'])->save();

    $this->post("{$this->url}/sign-out", ['reason' => 'Lost phone']);
    expect($this->user->devices()->whereNull('signed_out_at')->count())->toBe(0)->and($this->user->fresh()->remember_token)->not->toBe('old');

    $this->delete("{$this->url}/two-factor", ['reason' => 'Checked by phone']);
    expect($this->user->fresh()->hasEnabledTwoFactorAuthentication())->toBeFalse();
    Notification::assertSentTo($this->user, ChangedBySupport::class);
});

it('gives Pro for free until a day, then ends it', function () {
    $last = now()->addDays(10)->toDateString();
    $this->post("{$this->url}/teams/{$this->team->id}/free-pro", ['until' => $last, 'reason' => 'Beta tester'])->assertSessionHasNoErrors();
    $team = $this->team->fresh();
    expect($team->currentPlan())->toBe('paid')->and($team->hasFreePro())->toBeTrue()->and($team->free_pro_until->toDateString())->toBe($last);

    $this->travelTo($team->free_pro_until->copy()->subMinute());
    $this->artisan('plans:end-free-pro');
    expect($team->fresh()->plan)->toBe('paid');
    $this->travelTo($team->free_pro_until->copy()->addMinute());
    $this->artisan('plans:end-free-pro');
    expect($team->fresh())->plan->toBe('free')->free_pro_until->toBeNull();
    // They hear about it, once
    $this->artisan('plans:end-free-pro');
    Notification::assertSentToTimes($this->user, TrialEnded::class, 1);
    Notification::assertSentTo($this->user, TrialEnded::class, fn ($n) => $n->toMail($this->user)->subject === 'Your free InvoLeaf Pro has ended');
});

it('sends no trial or free Pro emails to a blocked owner', function () {
    $this->user->forceFill(['blocked_at' => now()])->save();
    $this->team->forceFill(['trial_ends_at' => now()->addDay()])->save();
    $this->artisan('plans:send-trial-emails');
    $this->team->forceFill(['trial_ends_at' => now()->subDay()])->save();
    $this->artisan('plans:send-trial-emails');
    $this->team->forceFill(['plan' => 'paid', 'free_pro_until' => now()->subDay()])->save();
    $this->artisan('plans:end-free-pro');
    Notification::assertNothingSent();
});

it('gives Pro with no end date, takes it back, and never touches a paying customer’s plan', function () {
    $free = "{$this->url}/teams/{$this->team->id}/free-pro";
    $this->post($free, ['until' => null, 'reason' => 'Friend'])->assertSessionHasNoErrors();
    expect($this->team->fresh()->hasFreePro())->toBeTrue();
    $this->artisan('plans:end-free-pro');
    expect($this->team->fresh()->plan)->toBe('paid');
    $this->delete($free, ['reason' => 'Done']);
    expect($this->team->fresh()->plan)->toBe('free');

    subscribed($this->team);
    $this->post($free, ['reason' => 'x']);
    $this->delete($free, ['reason' => 'x'])->assertNotFound();
    expect($this->team->fresh())->plan->toBe('paid')->free_pro_until->toBeNull();
});

it('keeps free Pro when Stripe sends late news about an old subscription', function () {
    subscribed($this->team, ['subscription_status' => 'canceled', 'free_pro_until' => now()->addMonth()]);
    app(StripeBilling::class)->sync($this->team, ['id' => 'sub_1', 'status' => 'canceled', 'items' => ['data' => []]]);
    expect($this->team->fresh())->plan->toBe('paid')->free_pro_until->not->toBeNull();
});

it('starts and extends a trial, and refuses a day in the past', function () {
    $url = "{$this->url}/teams/{$this->team->id}/trial";
    $this->put($url, ['until' => now()->subDay()->toDateString(), 'reason' => 'x'])->assertSessionHasErrors('until');
    $this->put($url, ['reason' => 'x'])->assertSessionHasErrors('until');
    $this->put($url, ['until' => now()->addDays(14)->toDateString(), 'reason' => 'Needs more time'])->assertSessionHasNoErrors();
    expect($this->team->fresh())->onTrial()->toBeTrue()->trial_reminder_sent_at->toBeNull();
});

it('cancels and resumes a subscription through Stripe, and changes nothing when Stripe is down', function () {
    subscribed($this->team);
    $answer = fn (bool $cancels) => ['id' => 'sub_1', 'status' => 'active', 'cancel_at_period_end' => $cancels, 'items' => ['data' => [['current_period_end' => now()->addDays(20)->timestamp]]]];
    Http::fakeSequence('api.stripe.com/*')->push([], 500)->push($answer(true))->push($answer(false));
    $url = "{$this->url}/teams/{$this->team->id}";

    $this->post("{$url}/cancel", ['reason' => 'x'])->assertRedirect();
    expect($this->team->fresh()->subscription_cancels)->toBeFalse()->and(AdminAction::count())->toBe(0);
    $this->post("{$url}/cancel", ['reason' => 'Asked by email']);
    expect($this->team->fresh())->subscription_cancels->toBeTrue()->plan->toBe('paid');
    $this->post("{$url}/resume", ['reason' => 'Changed their mind']);
    expect($this->team->fresh()->subscription_cancels)->toBeFalse()->and(AdminAction::count())->toBe(2);
});

it('changes a role, only in a business they belong to and don’t own', function () {
    $boss = User::factory()->create();
    $team = $boss->ownedTeams()->first();
    $this->put("{$this->url}/teams/{$team->id}/role", ['role' => 'viewer', 'reason' => 'x'])->assertNotFound();
    $team->users()->attach($this->user, ['role' => 'viewer']);
    $this->put("{$this->url}/teams/{$team->id}/role", ['role' => 'owner', 'reason' => 'x'])->assertSessionHasErrors('role');
    $this->put("{$this->url}/teams/{$team->id}/role", ['role' => 'accountant', 'reason' => 'x'])->assertSessionHasNoErrors();
    expect($team->users()->find($this->user->id)->pivot->role)->toBe('accountant');
    // Someone else's plan can't be changed through this user's page
    $this->post("{$this->url}/teams/{$team->id}/free-pro", ['reason' => 'x'])->assertNotFound();
});

it('deletes an account only with its email typed, stopping the subscription first', function () {
    subscribed($this->team);
    Invoice::factory()->create(['user_id' => $this->user->id, 'team_id' => $this->team->id]);
    Http::fakeSequence('api.stripe.com/*')->push([], 500)->push(['id' => 'sub_1', 'status' => 'canceled']);
    $this->put($this->url, ['name' => 'Casey B', 'email' => $this->user->email, 'reason' => 'Typo']);

    $this->delete($this->url, ['typed' => 'casey', 'reason' => 'Asked'])->assertSessionHasErrors('typed');
    Http::assertNothingSent();
    // Stripe down: nothing deleted, or they'd keep paying
    $this->delete($this->url, ['typed' => $this->user->email, 'reason' => 'Asked'])->assertRedirect();
    expect(User::find($this->user->id))->not->toBeNull()->and($this->team->fresh()->plan)->toBe('paid');

    $this->delete($this->url, ['typed' => $this->user->email, 'reason' => 'Asked'])->assertRedirect('/admin/users');
    Http::assertSentCount(2);
    Http::assertSent(fn (StripeRequest $r) => $r->method() === 'DELETE' && str_ends_with($r->url(), '/subscriptions/sub_1'));
    expect(User::find($this->user->id))->toBeNull()->and(Team::find($this->team->id))->toBeNull()->and(Invoice::count())->toBe(0);

    // The record stays, without the person's details
    expect(AdminAction::pluck('summary')->all())->toBe(['Changed the name', 'Deleted the account'])
        ->and(AdminAction::whereNotNull('user_email')->orWhereNotNull('detail')->count())->toBe(0);
    $this->get('/admin/changes')->assertOk()->assertDontSee('casey@example.test');
});

it('never blocks, deletes or edits an admin account from here', function () {
    $me = "/admin/users/{$this->admin->id}";
    $this->post("{$me}/block", ['reason' => 'x']);
    $this->delete($me, ['typed' => $this->admin->email, 'reason' => 'x']);
    $this->put($me, ['name' => 'x', 'email' => 'x@example.test', 'reason' => 'x']);
    $this->delete("{$me}/two-factor", ['reason' => 'x']);
    expect($this->admin->fresh())->not->toBeNull()->isBlocked()->toBeFalse()->email->toBe('owner@example.test')
        ->hasEnabledTwoFactorAuthentication()->toBeTrue()
        ->and(AdminAction::count())->toBe(0);
});
