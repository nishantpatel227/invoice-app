<?php

use App\Http\Controllers\SendDocumentController;
use App\Models\Activity;
use App\Models\Client;
use App\Models\Invoice;
use App\Models\InvoiceReminder;
use App\Models\RecurringProfile;
use App\Models\User;
use App\Notifications\TeamInvitationNotification;
use App\Support\EmailQuota;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;

// v0.9 #24: bot check on sign-up, a daily email limit per team, limits on the sign-up and password reset forms

function signupPayload(array $overrides = []): array
{
    return array_merge([
        'name' => 'Alex Martin',
        'email' => 'alex@example.com',
        'password' => 'a-Long-unique-Passphrase-2026',
        'password_confirmation' => 'a-Long-unique-Passphrase-2026',
    ], $overrides);
}

function withTurnstile(): void
{
    config(['services.turnstile.site_key' => '1x00000000000000000000AA', 'services.turnstile.secret_key' => 'secret']);
}

function quotaInvoice(User $user, array $attrs = []): Invoice
{
    $client = Client::factory()->create(['user_id' => $user->id, 'team_id' => $user->current_team_id, 'email' => 'client@example.com']);

    return Invoice::factory()->create([
        'user_id' => $user->id, 'team_id' => $user->current_team_id, 'client_id' => $client->id, 'status' => 'sent',
        'date' => today()->subDays(40)->toDateString(), 'due_date' => today()->addDays(14)->toDateString(), 'total' => 100, ...$attrs,
    ]);
}

function sendPayload(array $overrides = []): array
{
    return array_merge(['to' => 'client@example.com', 'subject' => 'Your invoice', 'message' => 'Thanks!', 'attach_pdf' => false], $overrides);
}

beforeEach(function () {
    config(['services.turnstile.site_key' => null, 'services.turnstile.secret_key' => null]);
    // Breached-password lookups stay offline in tests
    Http::preventStrayRequests();
    Http::fake(['api.pwnedpasswords.com/*' => Http::response('')]);
});

// ---- Bot check ----

it('skips the bot check when no keys are set', function () {
    $this->get(route('register'))->assertInertia(fn ($page) => $page->where('turnstileSiteKey', null));
    $this->post(route('register.store'), signupPayload())->assertRedirect(route('setup'));
    expect(User::where('email', 'alex@example.com')->exists())->toBeTrue();
});

it('gives the sign-up page the site key when the check is on', function () {
    withTurnstile();
    $this->get(route('register'))->assertInertia(fn ($page) => $page->where('turnstileSiteKey', '1x00000000000000000000AA'));
});

it('refuses a sign-up without a bot check token', function () {
    withTurnstile();
    $this->post(route('register.store'), signupPayload())->assertSessionHasErrors('cf-turnstile-response');
    expect(User::count())->toBe(0);
});

it('refuses a sign-up when Cloudflare says the token is bad', function () {
    withTurnstile();
    Http::fake(['challenges.cloudflare.com/*' => Http::response(['success' => false, 'error-codes' => ['invalid-input-response']])]);

    $this->post(route('register.store'), signupPayload(['cf-turnstile-response' => 'bad']))->assertSessionHasErrors('cf-turnstile-response');
    expect(User::count())->toBe(0);
});

it('creates the account when Cloudflare passes the token', function () {
    withTurnstile();
    Http::fake(['challenges.cloudflare.com/*' => Http::response(['success' => true])]);

    $this->post(route('register.store'), signupPayload(['cf-turnstile-response' => 'good']))->assertRedirect(route('setup'));

    expect(User::where('email', 'alex@example.com')->exists())->toBeTrue();
    Http::assertSent(fn ($request) => str_contains($request->url(), 'siteverify') && $request['secret'] === 'secret' && $request['response'] === 'good');
});

it('refuses the sign-up when Cloudflare can’t be reached', function () {
    withTurnstile();
    Http::fake(['challenges.cloudflare.com/*' => fn () => throw new ConnectionException('timeout')]);

    $this->post(route('register.store'), signupPayload(['cf-turnstile-response' => 'good']))->assertSessionHasErrors('cf-turnstile-response');
    expect(User::count())->toBe(0);
});

// ---- Sign-up and password reset limits ----

it('limits sign-ups from one network', function () {
    config(['limits.signups_per_hour' => 2]);

    $this->post(route('register.store'), signupPayload(['email' => 'a@example.com']))->assertRedirect();
    auth()->logout();
    $this->post(route('register.store'), signupPayload(['email' => 'b@example.com']))->assertRedirect();
    auth()->logout();
    $this->post(route('register.store'), signupPayload(['email' => 'c@example.com']))->assertSessionHasErrors('email');

    expect(User::count())->toBe(2);
});

it('limits password reset emails from one network', function () {
    config(['limits.password_resets_per_hour' => 2]);
    Notification::fake();

    $this->post(route('password.email'), ['email' => 'one@example.com'])->assertSessionHasNoErrors();
    $this->post(route('password.email'), ['email' => 'two@example.com'])->assertSessionHasNoErrors();
    $this->post(route('password.email'), ['email' => 'three@example.com'])->assertSessionHasErrors('email');
});

it('answers the same whether or not the email has an account', function () {
    Notification::fake();
    User::factory()->create(['email' => 'real@example.com']);

    $real = $this->post(route('password.email'), ['email' => 'real@example.com'])->assertSessionHasNoErrors();
    $unknown = $this->post(route('password.email'), ['email' => 'nobody@example.com'])->assertSessionHasNoErrors();

    expect($unknown->getSession()->get('status'))->toBe($real->getSession()->get('status'))->toContain('If an account uses that email');
});

it('doesn’t count page views against the limits', function () {
    config(['limits.signups_per_hour' => 1]);

    $this->get(route('register'))->assertOk();
    $this->get(route('register'))->assertOk();

    expect(RateLimiter::attempts('auth-form:signup:127.0.0.1'))->toBe(0);
});

// ---- Daily email limit ----

it('sends invoices until the daily limit, then explains', function () {
    config(['limits.daily_emails' => 2]);
    Mail::fake();
    $user = User::factory()->create();
    $invoice = quotaInvoice($user);

    $this->actingAs($user)->post(route('invoices.send', $invoice), sendPayload())->assertSessionHasNoErrors();
    $this->actingAs($user)->post(route('invoices.send', $invoice), sendPayload())->assertSessionHasNoErrors();
    $this->actingAs($user)->post(route('invoices.send', $invoice), sendPayload())
        ->assertSessionHasErrors(['to' => 'You’ve reached today’s limit of 2 emails. It resets at midnight.']);

    Mail::assertQueuedCount(2);
});

it('counts a cc as another email', function () {
    config(['limits.daily_emails' => 2]);
    Mail::fake();
    $user = User::factory()->create();
    $invoice = quotaInvoice($user);

    $this->actingAs($user)->post(route('invoices.send', $invoice), sendPayload(['cc' => 'boss@example.com']))->assertSessionHasNoErrors();
    $this->actingAs($user)->post(route('invoices.send', $invoice), sendPayload())->assertSessionHasErrors('to');

    expect(EmailQuota::used($user->currentTeam))->toBe(2);
});

it('doesn’t send documents until the sender confirms their email address', function () {
    Mail::fake();
    $user = User::factory()->unverified()->create();
    $invoice = quotaInvoice($user, ['status' => 'draft']);

    $this->actingAs($user)->post(route('invoices.send', $invoice), sendPayload())
        ->assertSessionHasErrors(['to' => SendDocumentController::UNVERIFIED]);
    $this->actingAs($user)->post(route('invoices.send', $invoice), sendPayload(['reminder' => true]))->assertSessionHasErrors('to');

    Mail::assertNothingQueued();
    expect($invoice->fresh()->status)->toBe('draft')
        ->and(EmailQuota::used($user->currentTeam))->toBe(0);

    $user->markEmailAsVerified();
    $this->actingAs($user)->post(route('invoices.send', $invoice), sendPayload())->assertSessionHasNoErrors();
    Mail::assertQueuedCount(1);
});

it('gives unconfirmed accounts a smaller limit for invitations', function () {
    config(['limits.daily_emails' => 200, 'limits.unverified_daily_emails' => 1]);
    Notification::fake();
    $owner = User::factory()->unverified()->create();

    $this->actingAs($owner)->post(route('team-invitations.store'), ['email' => 'sam@example.com', 'role' => 'viewer'])->assertSessionHasNoErrors();
    $this->actingAs($owner)->post(route('team-invitations.store'), ['email' => 'kim@example.com', 'role' => 'viewer'])->assertSessionHasErrors('email');

    expect(EmailQuota::message($owner->currentTeam))->toContain('Confirm your email address');
});

it('holds automatic reminders until the team owner confirms their email address', function () {
    Mail::fake();
    $user = User::factory()->unverified()->create();
    $user->currentTeam->update(['reminders_enabled' => true, 'reminder_days' => [3]]);
    $invoice = quotaInvoice($user, ['due_date' => today()->subDays(5)->toDateString()]);

    $this->artisan('invoices:send-reminders')->assertSuccessful();
    Mail::assertNothingQueued();
    expect(InvoiceReminder::where('invoice_id', $invoice->id)->exists())->toBeFalse();

    $user->markEmailAsVerified();
    $this->artisan('invoices:send-reminders')->assertSuccessful();
    Mail::assertQueuedCount(1);
});

it('keeps a recurring invoice as a draft until the team owner confirms their email address', function () {
    Mail::fake();
    $user = User::factory()->unverified()->create();
    $invoice = quotaInvoice($user);
    $this->actingAs($user)->post(route('recurring.store', $invoice), [
        'frequency' => 'month', 'next_run_on' => today()->toDateString(), 'auto_send' => true,
    ])->assertSessionHasNoErrors();

    $this->artisan('invoices:run-recurring')->assertSuccessful();

    $made = Invoice::where('recurring_profile_id', RecurringProfile::first()->id)->where('id', '!=', $invoice->id)->firstOrFail();
    expect($made->status)->toBe('draft')
        ->and(Activity::forSubject($made)->where('description', 'like', '%hasn’t confirmed their email address%')->exists())->toBeTrue();
    Mail::assertNothingQueued();
});

it('starts again the next day', function () {
    config(['limits.daily_emails' => 1]);
    Mail::fake();
    $user = User::factory()->create();
    $invoice = quotaInvoice($user);

    $this->actingAs($user)->post(route('invoices.send', $invoice), sendPayload())->assertSessionHasNoErrors();
    $this->travel(1)->days();
    $this->actingAs($user)->post(route('invoices.send', $invoice), sendPayload())->assertSessionHasNoErrors();

    Mail::assertQueuedCount(2);
});

it('keeps each team’s limit separate', function () {
    config(['limits.daily_emails' => 1]);
    Mail::fake();
    $one = User::factory()->create();
    $two = User::factory()->create();

    $this->actingAs($one)->post(route('invoices.send', quotaInvoice($one)), sendPayload())->assertSessionHasNoErrors();
    $this->actingAs($two)->post(route('invoices.send', quotaInvoice($two)), sendPayload())->assertSessionHasNoErrors();
});

it('holds back automatic reminders over the limit and sends them later', function () {
    config(['limits.daily_emails' => 1]);
    Mail::fake();
    $user = User::factory()->create();
    $user->currentTeam->update(['reminders_enabled' => true, 'reminder_days' => [3]]);
    quotaInvoice($user, ['due_date' => today()->subDays(5)->toDateString()]);
    quotaInvoice($user, ['due_date' => today()->subDays(5)->toDateString()]);

    $this->artisan('invoices:send-reminders')->assertSuccessful();
    Mail::assertQueuedCount(1);

    $this->travel(1)->days();
    $this->artisan('invoices:send-reminders')->assertSuccessful();
    Mail::assertQueuedCount(2);
});

it('keeps a recurring invoice as a draft when the limit is reached', function () {
    config(['limits.daily_emails' => 1]);
    Mail::fake();
    $user = User::factory()->create();
    $invoice = quotaInvoice($user);
    $this->actingAs($user)->post(route('recurring.store', $invoice), [
        'frequency' => 'month', 'next_run_on' => today()->toDateString(), 'auto_send' => true,
    ])->assertSessionHasNoErrors();
    EmailQuota::take($user->currentTeam);

    $this->artisan('invoices:run-recurring')->assertSuccessful();

    $made = Invoice::where('recurring_profile_id', RecurringProfile::first()->id)->where('id', '!=', $invoice->id)->firstOrFail();
    expect($made->status)->toBe('draft');
    Mail::assertNothingQueued();
});

it('counts team invitations against the limit', function () {
    config(['limits.daily_emails' => 1]);
    Notification::fake();
    $owner = User::factory()->create();

    $this->actingAs($owner)->post(route('team-invitations.store'), ['email' => 'sam@example.com', 'role' => 'viewer'])->assertSessionHasNoErrors();
    $this->actingAs($owner)->post(route('team-invitations.store'), ['email' => 'kim@example.com', 'role' => 'viewer'])->assertSessionHasErrors('email');

    $invitation = $owner->currentTeam->invitations()->firstOrFail();
    $this->actingAs($owner)->post(route('team-invitations.resend', $invitation))->assertRedirect();

    Notification::assertSentOnDemandTimes(TeamInvitationNotification::class, 1);
    expect($owner->currentTeam->invitations()->count())->toBe(1);
});
