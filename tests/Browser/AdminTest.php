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
        ->currentTeam->forceFill(['name' => 'Featherstonehaugh Landscaping and Snow Removal Services Ltd.', 'plan' => 'paid', 'subscription_interval' => 'month', 'subscription_renews_at' => now()->addDays(20), 'payment_failed_at' => now()->subDay()])->save();
    User::factory()->count(2)->onFreePlan()->create();
    User::factory()->onFreePlan()->create(['name' => 'Freya Free']);
    $this->actingAs($this->admin);
});

it('finds a paying customer and opens their page', function () {
    visit('/admin/users')
        ->assertSee('Users')
        ->click('button[role="tab"]:has-text("Pro")')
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
