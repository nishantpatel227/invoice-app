<?php

use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

it('knows who is signed in on a page that isn’t there', function (string $path) {
    $user = User::factory()->create();

    $this->get($path); // a visitor first: nothing of theirs may carry over
    $this->actingAs($user)->get($path)->assertNotFound()
        ->assertInertia(fn (Assert $page) => $page->component('Error')->where('auth.user.id', $user->id));
})->with(['a missing client' => '/clients/999999', 'a missing invoice' => '/invoices/999999', 'a mistyped address' => '/no-such-page']);

it('shows a visitor the same page, signed out', function () {
    $this->get('/no-such-page')->assertNotFound()
        ->assertInertia(fn (Assert $page) => $page->component('Error')->where('auth.user', null));
});
