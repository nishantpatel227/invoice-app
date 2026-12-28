<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Invoice;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ClientTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_create_a_client_and_currency_is_uppercased(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post(route('clients.store'), ['type' => 'business', 'name' => 'Maple & Co.', 'currency' => 'cad'])
            ->assertRedirect(route('clients.show', Client::firstOrFail()));

        $client = Client::firstOrFail();
        $this->assertSame($user->id, $client->user_id);
        $this->assertSame('CAD', $client->currency);
    }

    public function test_user_can_update_active_and_email_status(): void
    {
        $user = User::factory()->create();
        $client = Client::factory()->create(['user_id' => $user->id, 'is_active' => true, 'receive_email' => true]);

        $this->actingAs($user)
            ->put(route('clients.update', $client), [
                'type' => $client->type,
                'name' => $client->name,
                'is_active' => false,
                'receive_email' => false,
            ])
            ->assertRedirect(route('clients.show', $client));

        $client->refresh();
        $this->assertFalse((bool) $client->is_active);
        $this->assertFalse((bool) $client->receive_email);
    }

    public function test_address_mistakes_name_the_box(): void
    {
        $this->actingAs(User::factory()->create())->post(route('clients.store'), [
            'type' => 'business', 'name' => 'Harbour', 'phone_extension' => '12345678901',
            'billing_postal_code' => str_repeat('9', 21), 'notes' => str_repeat('n', 5001),
        ])->assertSessionHasErrors([
            'phone_extension' => 'Extension is too long (10 characters at most).',
            'billing_postal_code' => 'Postal code is too long (20 characters at most).',
            'notes' => 'Notes is too long (5000 characters at most).',
        ]);
    }

    public function test_a_clients_page_shows_viewed_invoices_and_what_is_left_to_pay(): void
    {
        $user = User::factory()->create();
        $client = Client::factory()->create(['user_id' => $user->id]);
        Invoice::factory()->create(['user_id' => $user->id, 'client_id' => $client->id, 'status' => 'sent', 'due_date' => today()->addWeek()])
            ->forceFill(['viewed_at' => now(), 'total' => 100, 'amount_paid' => 0])->saveQuietly();

        $this->actingAs($user)->get(route('clients.show', $client))
            ->assertInertia(fn ($page) => $page->where('invoices.0.display_status', 'viewed')->where('invoices.0.balance', 100));

        Invoice::firstOrFail()->forceFill(['amount_paid' => 40])->saveQuietly();
        $this->get(route('clients.show', $client))->assertInertia(fn ($page) => $page->where('invoices.0.balance', 60));
    }

    public function test_user_cannot_access_another_users_client(): void
    {
        $owner = User::factory()->create();
        $client = Client::factory()->create(['user_id' => $owner->id]);

        $this->actingAs(User::factory()->create());
        $this->get(route('clients.show', $client))->assertForbidden();
        $this->get(route('clients.edit', $client))->assertForbidden();
        $this->put(route('clients.update', $client), ['type' => 'individual', 'name' => 'Hijacked'])->assertForbidden();
        $this->delete(route('clients.destroy', $client))->assertForbidden();

        $this->assertSame($client->name, $client->fresh()->name);
    }
}
