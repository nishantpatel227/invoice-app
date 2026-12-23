<?php

use App\Models\User;

it('shows which Stripe credential is saved, without exposing it', function (string $first) {
    $user = User::factory()->create();
    $keys = ['stripe_secret' => 'rk_test_example', 'stripe_webhook_secret' => 'whsec_example'];
    $apiFirst = $first === 'stripe_secret';
    $this->actingAs($user)->put(route('business.stripe'), [$first => $keys[$first]])
        ->assertSessionHasNoErrors()
        ->assertSessionHas('inertia.flash_data.toast.message', $apiFirst
            ? 'Stripe API key saved. Add the webhook signing secret to finish setup.'
            : 'Webhook signing secret saved. Add the Stripe API key to finish setup.');
    $this->get(route('business.edit'))->assertDontSee($keys[$first])
        ->assertInertia(fn ($page) => $page->where('business.stripe_key_set', $apiFirst)
            ->where('business.stripe_webhook_set', ! $apiFirst)->where('business.stripe_connected', false));

    $this->put(route('business.stripe'), [...$keys, $first => ''])->assertSessionHasNoErrors();
    $this->get(route('business.edit'))->assertDontSee('rk_test_example')->assertDontSee('whsec_example')
        ->assertInertia(fn ($page) => $page->where('business.stripe_connected', true));
    $this->put(route('business.stripe'), ['disconnect' => true])->assertSessionHasNoErrors();
    $this->get(route('business.edit'))->assertInertia(fn ($page) => $page
        ->where('business.stripe_key_set', false)->where('business.stripe_webhook_set', false));
})->with(['stripe_secret', 'stripe_webhook_secret']);

it('rejects an empty Stripe save', function () {
    $this->actingAs(User::factory()->create())->put(route('business.stripe'), [])
        ->assertSessionHasErrors('stripe_secret');
});
