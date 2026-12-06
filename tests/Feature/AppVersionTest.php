<?php

use App\Models\User;

it('shares the app version with every page', function () {
    config(['app.version' => '9.9.9']);

    $this->get('/login')->assertInertia(fn ($page) => $page->where('appVersion', '9.9.9'));
    $this->actingAs(User::factory()->create())
        ->get('/dashboard')->assertInertia(fn ($page) => $page->where('appVersion', '9.9.9'));
});
