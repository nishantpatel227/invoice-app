<?php

use App\Models\User;
use Database\Seeders\DemoSeeder;

// The owner's admin area (#201) as they'd use it.

beforeEach(function () {
    $this->seed(DemoSeeder::class);
    config(['admin.emails' => ['demo@involeaf.test']]);
    $this->admin = User::where('email', 'demo@involeaf.test')->first();
    $this->admin->forceFill(['two_factor_secret' => encrypt('x'), 'two_factor_confirmed_at' => now()])->save();
    User::factory()->create(['name' => 'Bartholomew Featherstonehaugh-Montgomery', 'email' => 'a.very.long.address.for.testing@some-long-company-name.test'])
        ->currentTeam->forceFill(['name' => 'Featherstonehaugh Landscaping and Snow Removal Services Ltd.', 'plan' => 'paid', 'stripe_subscription_id' => 'sub_x', 'subscription_status' => 'past_due', 'subscription_interval' => 'month', 'subscription_renews_at' => now()->addDays(20), 'payment_failed_at' => now()->subDay()])->save();
    User::factory()->count(2)->onFreePlan()->create();
    User::factory()->onFreePlan()->create(['name' => 'Freya Free']);
    $this->actingAs($this->admin);
});

it('finds a paying customer and opens their page', function () {
    visit('/admin/users')
        ->assertSee('Users')
        ->click('button[role="tab"]:text-matches("^Pro *[0-9]+$")')
        ->assertSee('Featherstonehaugh Landscaping')
        ->assertDontSee('Freya Free')
        ->click('table a:has-text("Bartholomew")')
        ->assertSee('Payment failed on')
        ->assertSee('Renews')
        ->assertSee('Everything, including people and team settings.')
        ->assertSee('Hasn’t paid for InvoLeaf yet.')
        ->assertNoJavaScriptErrors();
});

it('fits every width, in light and dark', function (int $width, string $theme) {
    $user = User::where('name', 'like', 'Bartholomew%')->first();
    foreach (['users' => '/admin/users', 'user' => "/admin/users/{$user->id}"] as $name => $url) {
        $page = visit($url)->resize($width, 900);
        $page->script("document.documentElement.dataset.theme = '{$theme}'");
        expect($page->script('document.documentElement.scrollWidth <= window.innerWidth'))->toBeTrue();
        $page->assertNoJavaScriptErrors()->screenshot(true, "admin-{$name}-{$width}-{$theme}");
    }
})->with([[1280, 'light'], [1280, 'dark'], [768, 'light'], [390, 'light'], [320, 'dark']]);

it('gives Pro for free, asking for the password once, and records it', function (int $width) {
    $user = User::where('name', 'Freya Free')->first();
    $page = visit("/admin/users/{$user->id}")->resize($width, 844)
        ->click('[data-test="business"] button:has-text("Change")')
        ->click('Give Pro for free')
        ->type('#a-reason', 'Beta tester')
        ->screenshot(false, "admin-dialog-{$width}")
        ->click('button:has-text("Save")')
        ->assertSee('Enter your password to carry on.')
        ->screenshot(false, "admin-password-{$width}")
        ->type('#cp-pw', 'password')
        ->click('button:has-text("Confirm")')
        ->assertSee('Gave Pro for free, with no end date')
        ->assertSee('Why: Beta tester')
        ->assertMissing('#a-reason')
        // The next change doesn't ask again
        ->click('button:has-text("Support")')
        ->screenshot(false, "admin-menu-{$width}")
        ->click('[role="menuitem"]:has-text("Block")')
        ->type('#a-reason', 'Testing')
        ->click('button.btn-danger')
        ->assertSee('Blocked since')
        ->assertScript('document.documentElement.scrollWidth <= innerWidth')
        ->assertNoJavaScriptErrors()
        ->screenshot(true, "admin-blocked-{$width}");
    expect($user->fresh()->isBlocked())->toBeTrue();
    visit('/admin/changes')->resize($width, 844)->assertSee($user->email)->screenshot(true, "admin-changes-{$width}");
})->with([1280, 390]);

it('deletes an account only once its email is typed', function () {
    $user = User::where('name', 'Freya Free')->first();
    visit("/admin/users/{$user->id}")
        ->click('button:has-text("Support")')
        ->click('Delete account')
        ->assertSee('This can’t be undone.')
        ->type('#a-typed', 'wrong')
        ->type('#a-reason', 'Asked by email')
        ->screenshot(false, 'admin-delete')
        ->click('Delete for good')
        ->type('#cp-pw', 'password')
        ->click('button:has-text("Confirm")')
        ->assertSee('Type the email address exactly')
        ->type('#a-typed', $user->email)
        ->click('Delete for good')
        ->assertPathIs('/admin/users')
        ->assertSee('Account deleted.')
        ->assertDontSee('Freya Free');
    expect(User::find($user->id))->toBeNull();
});

it('adds a user', function () {
    visit('/admin/users')->click('Add user')->type('#a-name', 'Nora New')->type('#a-email', 'nora@example.test')
        ->click('Create account')->type('#cp-pw', 'password')->click('button:has-text("Confirm")')
        ->assertSee('gets an email to choose a password')->assertSee('Created the account');
});
