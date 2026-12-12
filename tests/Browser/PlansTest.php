<?php

use App\Models\User;
use Database\Seeders\DemoSeeder;

// Pricing page, upgrade prompt and trial banner (issue #40).

beforeEach(function () {
    $this->seed(DemoSeeder::class);
    $this->user = User::where('email', 'demo@invoflow.test')->first();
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
        ->click('Reports')
        ->assertSee('Reports: part of the paid plan')
        ->assertSee('Also included')
        ->assertPathIs('/dashboard')
        ->click('See plans')
        ->assertPathIs('/pricing')
        ->assertNoJavaScriptErrors();
});

it('opens the upgrade prompt when the server turns down a paid feature', function () {
    $this->team->update(['plan' => 'free', 'trial_ends_at' => now()->subDay()]);

    visit('/clients')
        ->click('New client')
        ->assertSee('Saved clients: part of the paid plan')
        ->assertPathIs('/clients')
        ->click('@upgrade-not-now')
        ->assertDontSee('Saved clients: part of the paid plan')
        ->assertNoJavaScriptErrors();
});

it('shows the days left on the trial and hides the banner until tomorrow', function (string $device) {
    $this->team->update(['plan' => 'free', 'trial_ends_at' => now()->addDays(5)->subHour()]);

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
