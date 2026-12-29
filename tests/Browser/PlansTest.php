<?php

use App\Models\User;
use Database\Seeders\DemoSeeder;

// Pricing page, upgrade prompt and trial banner (issue #40).

beforeEach(function () {
    $this->seed(DemoSeeder::class);
    $this->user = User::where('email', 'demo@involeaf.test')->first();
    $this->team = $this->user->currentTeam;
    $this->actingAs($this->user);
});

it('shows the pricing page with monthly and yearly prices', function () {
    auth()->logout();

    visit('/pricing')
        ->assertSee('Simple pricing')
        ->assertSee('$5.99')
        ->assertSee('Start your 30-day free trial')
        ->click('@period-yearly')
        ->assertSee('$59.00')
        ->assertSee('billed yearly')
        ->assertNoJavaScriptErrors();
});

it('marks paid features Pro on the free plan and opens the upgrade prompt from Reports', function () {
    $this->team->update(['plan' => 'free', 'trial_ends_at' => now()->subDay()]);

    visit('/dashboard')
        ->assertSee('Pro')
        ->click('aside nav a:has-text("Reports")')
        ->assertSee('Reports: part of Pro')
        ->assertSee('Also included')
        ->assertPathIs('/dashboard')
        ->click('See plans')
        ->assertPathIs('/pricing')
        ->assertNoJavaScriptErrors();
});

it('starts the free trial from the upgrade prompt, without a card', function () {
    // Like a new sign-up: the free plan, never tried the paid one
    $this->team->forceFill(['plan' => 'free', 'trial_ends_at' => null, 'stripe_subscription_id' => null, 'personal_team' => true])->save();

    $page = visit('/dashboard')
        ->click('aside nav a:has-text("Reports")')
        ->assertSee('Reports: part of Pro')
        ->assertSee('no card needed')
        ->click('@start-trial')
        ->assertSee('Your free trial has started')
        ->assertSee('30 days left');

    expect($this->team->fresh()->onTrial())->toBeTrue();
    $page->navigate('/reports')->assertPathIs('/reports')->assertNoJavaScriptErrors();
});

it('opens the upgrade prompt when the server turns down a paid feature', function () {
    $this->team->update(['plan' => 'free', 'trial_ends_at' => now()->subDay()]);

    visit('/clients')
        ->click('New client')
        ->assertSee('Saved clients: part of Pro')
        ->assertPathIs('/clients')
        ->click('@upgrade-not-now')
        ->assertDontSee('Saved clients: part of Pro')
        ->assertNoJavaScriptErrors();
});

it('shows the days left on the trial and hides the banner until tomorrow', function (string $device) {
    $this->team->update(['plan' => 'free', 'trial_ends_at' => now()->addDays(5)]);

    $page = $device === 'mobile' ? visit('/dashboard')->on()->mobile() : visit('/dashboard');
    $page->assertSee('5 days left')
        ->click('[aria-label="Hide until tomorrow"]')
        ->assertDontSee('5 days left')
        ->navigate('/invoices')
        ->assertDontSee('5 days left')
        ->assertNoJavaScriptErrors();
})->with(['desktop', 'mobile']);

it('tells the team once that the trial has ended', function () {
    $this->team->update(['plan' => 'free', 'trial_ends_at' => now()->subDays(2)]);

    visit('/dashboard')
        ->assertSee('Your trial ended on')
        ->assertSee('everything you made is still here')
        ->click('[data-test="trial-ended"] [aria-label="Dismiss"]')
        ->assertDontSee('Your trial ended on')
        ->navigate('/invoices')
        ->assertDontSee('Your trial ended on')
        ->assertNoJavaScriptErrors();
});

it('shows the billing page with the trial and no checkout until Stripe is set up', function () {
    $this->team->update(['plan' => 'free', 'trial_ends_at' => now()->addDays(10)]);
    config(['services.stripe.secret' => null]);

    visit('/settings/billing')
        ->assertSee('Free trial of Pro')
        ->assertSee('10 days left')
        ->assertSee('Upgrading opens soon')
        ->assertNoJavaScriptErrors();
});

it('shows a subscribed team its renewal and the cancel confirmation', function () {
    $this->team->forceFill([
        'plan' => 'paid', 'stripe_customer_id' => 'cus_1', 'stripe_subscription_id' => 'sub_1',
        'subscription_status' => 'active', 'subscription_interval' => 'month', 'subscription_renews_at' => now()->addDays(20),
    ])->save();

    visit('/settings/billing')
        ->assertSee('Pro · monthly')
        ->assertSee('Renews on')
        ->assertSee('for CA$5.99.') // which dollars: Stripe can charge a US card in US dollars
        ->assertSee('Switch to yearly')
        ->click('Cancel Pro')
        ->assertSee('Cancel Pro?')
        // The way out says what it keeps, not a second "Cancel" (#140)
        ->assertSeeIn('[role=alertdialog]', 'Keep Pro')
        ->assertDontSeeIn('[role=alertdialog]', 'Cancel plan')
        ->assertNoJavaScriptErrors();
});

it('warns every page when a subscription payment failed', function () {
    $this->team->forceFill([
        'plan' => 'paid', 'stripe_customer_id' => 'cus_1', 'stripe_subscription_id' => 'sub_1',
        'subscription_status' => 'past_due', 'subscription_interval' => 'month', 'payment_failed_at' => now(),
    ])->save();

    visit('/invoices')
        ->assertSee('Your last payment for Pro didn’t go through')
        ->click('Update your card')
        ->assertPathIs('/settings/billing')
        ->assertSee('Update card')
        ->assertNoJavaScriptErrors();
});
