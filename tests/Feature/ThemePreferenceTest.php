<?php

use App\Models\User;

// Day / Night / Match device (#95): saved on the account when signed in, never for visitors

it('saves a signed-in person’s day/night choice on the account and shares it with every page', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->put('/preferences/theme', ['theme' => 'dark'])->assertNoContent();

    expect($user->fresh()->themePreference())->toBe('dark');
    $this->get('/dashboard')->assertInertia(fn ($page) => $page->where('auth.theme', 'dark'));
});

it('follows the device until a choice is saved', function () {
    $user = User::factory()->create();

    expect($user->themePreference())->toBe('system');
    $this->actingAs($user)->get('/dashboard')->assertInertia(fn ($page) => $page->where('auth.theme', 'system'));
});

it('goes back to following the device', function () {
    $user = User::factory()->create();
    $user->rememberPreference('theme', 'light');

    $this->actingAs($user)->put('/preferences/theme', ['theme' => 'system'])->assertNoContent();

    expect($user->fresh()->themePreference())->toBe('system');
});

it('refuses anything but day, night or match device', function (mixed $theme) {
    $user = User::factory()->create();

    $this->actingAs($user)->putJson('/preferences/theme', ['theme' => $theme])->assertJsonValidationErrors('theme');

    expect($user->fresh()->preference('theme'))->toBeNull();
})->with(['sepia', '', null, [['dark']]]);

it('treats an unknown saved value as match device', function () {
    $user = User::factory()->create();
    $user->rememberPreference('theme', 'sepia');

    expect($user->themePreference())->toBe('system');
});

it('saves nothing for visitors', function () {
    $this->putJson('/preferences/theme', ['theme' => 'dark'])->assertUnauthorized();
    $this->get('/')->assertInertia(fn ($page) => $page->where('auth.theme', null));
});

it('applies the saved choice before the first paint', function () {
    $user = User::factory()->create();
    $user->rememberPreference('theme', 'dark');

    $this->actingAs($user)->get('/dashboard')->assertSee('var saved = "dark";', false);
    auth()->logout();
    $this->get('/')->assertSee('var saved = null;', false);
});
