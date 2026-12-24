<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Invoice;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class InvoiceTest extends TestCase
{
    use RefreshDatabase;

    private function payload(Client $client, array $overrides = []): array
    {
        return array_merge([
            'client_id' => $client->id,
            'invoice_number' => 'INV-00001',
            'date' => '2026-12-01',
            'due_date' => '2026-12-31',
            'subtotal' => 200,
            'tax_percent' => 5,
            'discount' => 0,
            'shipping' => 0,
            'total' => 210,
            'status' => 'draft',
            'items' => [
                ['description' => 'Design work', 'quantity' => 2, 'rate' => 100, 'amount' => 200],
            ],
        ], $overrides);
    }

    public function test_mistakes_in_the_editor_come_back_with_plain_messages(): void
    {
        $user = User::factory()->create();
        $client = Client::factory()->create(['user_id' => $user->id]);

        $this->actingAs($user)->post(route('invoices.store'), $this->payload($client, [
            'discount' => 150,
            'items' => [['description' => '', 'quantity' => -1, 'rate' => 'abc']],
        ]))->assertSessionHasErrors([
            'discount' => 'A discount can be at most 100%.',
            'items.0.description' => 'Add a description.',
            'items.0.quantity' => 'The quantity field must be at least 0.',
            'items.0.rate' => 'The rate field must be a number.',
        ]);
        $this->assertDatabaseCount('invoices', 0);
    }

    public function test_email_review_saves_a_draft_without_sending_on_create_and_edit(): void
    {
        Mail::fake();
        $user = User::factory()->create();
        $client = Client::factory()->create(['user_id' => $user->id]);
        $data = $this->payload($client, ['compose_email' => true]);

        $response = $this->actingAs($user)->post(route('invoices.store'), $data)->assertSessionHasNoErrors();
        $invoice = Invoice::sole();
        $response->assertInertiaFlash('composeInvoice', $invoice->id);
        $this->put(route('invoices.update', $invoice), $data)->assertInertiaFlash('composeInvoice', $invoice->id);
        $this->assertSame('draft', $invoice->refresh()->status);
        $this->assertNull($invoice->sent_at);
        Mail::assertNothingQueued();
    }

    public function test_user_can_create_an_invoice_with_items_in_the_clients_currency(): void
    {
        $user = User::factory()->create();
        $client = Client::factory()->create(['user_id' => $user->id, 'currency' => 'USD']);

        $this->actingAs($user)
            ->post(route('invoices.store'), $this->payload($client))
            ->assertRedirect(route('invoices.show', Invoice::firstOrFail()));

        $invoice = Invoice::firstOrFail();
        $this->assertSame($user->id, $invoice->user_id);
        $this->assertSame('USD', $invoice->currency);
        $this->assertCount(1, $invoice->items);
    }

    public function test_an_invoice_can_charge_by_the_hour_with_decimal_hours_and_rate(): void
    {
        $user = User::factory()->create();
        $client = Client::factory()->create(['user_id' => $user->id]);

        $this->actingAs($user)->post(route('invoices.store'), $this->payload($client, [
            'quantity_label' => 'hours',
            'tax_percent' => 0,
            'items' => [['description' => 'Site visit', 'quantity' => 5.5, 'rate' => 82.25]],
        ]))->assertRedirect();

        $invoice = Invoice::with('items', 'payments')->firstOrFail();
        $this->assertSame('hours', $invoice->quantity_label);
        $this->assertEquals(452.38, $invoice->total); // 5.5 × 82.25 = 452.375

        $html = view('invoices.print', ['invoice' => $invoice, 'business' => ['name' => 'Biz', 'address' => []], 'logo' => null,
            'taxLabels' => collect(), 'link' => null, 'guest' => false])->render();
        $this->assertStringContainsString('>Hours</th>', $html);
        $this->assertStringContainsString('5.5', $html);

        // Saving without the field keeps it; an unknown label is refused
        $this->put(route('invoices.update', $invoice), $this->payload($client, ['invoice_number' => $invoice->invoice_number]))->assertRedirect();
        $this->assertSame('hours', $invoice->fresh()->quantity_label);
        $this->put(route('invoices.update', $invoice), $this->payload($client, ['quantity_label' => 'weeks']))->assertSessionHasErrors('quantity_label');
    }

    public function test_a_new_invoice_counts_in_qty(): void
    {
        $user = User::factory()->create();
        $client = Client::factory()->create(['user_id' => $user->id]);
        $this->actingAs($user)->post(route('invoices.store'), $this->payload($client))->assertRedirect();
        $this->assertSame('qty', Invoice::firstOrFail()->quantity_label);
    }

    public function test_an_invoice_too_big_to_store_is_refused_not_a_server_error(): void
    {
        $user = User::factory()->create();
        $client = Client::factory()->create(['user_id' => $user->id]);
        $this->actingAs($user);

        $this->post(route('invoices.store'), $this->payload($client, ['items' => [['description' => 'X', 'quantity' => 1000000, 'rate' => 1]]]))
            ->assertSessionHasErrors('items.0.quantity');
        $this->post(route('invoices.store'), $this->payload($client, ['items' => [['description' => 'X', 'quantity' => 999999, 'rate' => 99999999]]]))
            ->assertSessionHasErrors(['items' => 'An invoice can total at most 99,999,999.99. Check the quantities and rates.']);
        $this->assertSame(0, Invoice::count());

        // Exactly the most a column holds still saves
        $this->post(route('invoices.store'), $this->payload($client, ['tax_percent' => 0, 'items' => [['description' => 'X', 'quantity' => 1, 'rate' => 99999999.99]]]))
            ->assertSessionHasNoErrors();
        $this->assertEquals(99999999.99, Invoice::firstOrFail()->total);
    }

    public function test_invoice_can_take_a_discount_as_an_amount(): void
    {
        $user = User::factory()->create();
        $client = Client::factory()->create(['user_id' => $user->id]);

        $this->actingAs($user)
            ->post(route('invoices.store'), $this->payload($client, ['discount_type' => 'amount', 'discount' => 150, 'ship_to' => 'Dock 4']))
            ->assertSessionHasNoErrors();

        $invoice = Invoice::firstOrFail();
        $this->assertSame('amount', $invoice->discount_type);
        $this->assertSame('Dock 4', $invoice->ship_to);
        $this->assertEqualsWithDelta(150, $invoice->discount_amount, 0.001);
        $this->assertEqualsWithDelta(50, $invoice->subtotal - $invoice->discount_amount, 0.001);

        $this->actingAs($user)
            ->post(route('invoices.store'), $this->payload($client, ['invoice_number' => 'INV-00002', 'discount' => 150]))
            ->assertSessionHasErrors('discount');
    }

    public function test_invoice_currency_falls_back_to_cad_for_invalid_client_currency(): void
    {
        $user = User::factory()->create();
        $client = Client::factory()->create(['user_id' => $user->id, 'currency' => 'Et']);

        $this->actingAs($user)->post(route('invoices.store'), $this->payload($client));

        $this->assertSame('CAD', Invoice::firstOrFail()->currency);
    }

    public function test_next_invoice_number_is_per_user(): void
    {
        $alice = User::factory()->create();
        $bob = User::factory()->create();
        Invoice::factory()->create(['user_id' => $alice->id, 'invoice_number' => 'INV-00041']);
        Invoice::factory()->create(['user_id' => $alice->id, 'invoice_number' => 'INV-001']);

        $this->assertSame('INV-00042', Invoice::nextNumberFor($alice->id));
        $this->assertSame('INV-00001', Invoice::nextNumberFor($bob->id));
    }

    public function test_invoice_numbers_must_be_unique_per_user_but_not_across_users(): void
    {
        $alice = User::factory()->create();
        $bob = User::factory()->create();
        $aliceClient = Client::factory()->create(['user_id' => $alice->id]);
        $bobClient = Client::factory()->create(['user_id' => $bob->id]);
        Invoice::factory()->create(['user_id' => $alice->id, 'invoice_number' => 'INV-00001']);

        $this->actingAs($alice)
            ->post(route('invoices.store'), $this->payload($aliceClient))
            ->assertSessionHasErrors('invoice_number');

        $this->actingAs($bob)
            ->post(route('invoices.store'), $this->payload($bobClient))
            ->assertSessionHasNoErrors();
    }

    public function test_user_cannot_attach_another_users_client(): void
    {
        $user = User::factory()->create();
        $othersClient = Client::factory()->create(['user_id' => User::factory()->create()->id]);

        $this->actingAs($user)
            ->post(route('invoices.store'), $this->payload($othersClient))
            ->assertSessionHasErrors('client_id');

        $this->assertDatabaseCount('invoices', 0);
    }

    public function test_user_cannot_view_edit_update_delete_or_download_another_users_invoice(): void
    {
        $owner = User::factory()->create();
        $intruder = User::factory()->create();
        $client = Client::factory()->create(['user_id' => $owner->id]);
        $invoice = Invoice::factory()->create(['user_id' => $owner->id, 'client_id' => $client->id]);

        $this->actingAs($intruder);
        $this->get(route('invoices.show', $invoice))->assertForbidden();
        $this->get(route('invoices.edit', $invoice))->assertForbidden();
        $this->get(route('invoices.download', $invoice))->assertForbidden();
        $this->put(route('invoices.update', $invoice), $this->payload($client))->assertForbidden();
        $this->put(route('invoices.updateStatus', $invoice), ['status' => 'paid'])->assertForbidden();
        $this->delete(route('invoices.destroy', $invoice))->assertForbidden();

        $this->assertModelExists($invoice);
    }

    public function test_update_replaces_removed_items_and_ignores_unknown_fields(): void
    {
        $user = User::factory()->create();
        $client = Client::factory()->create(['user_id' => $user->id]);
        $this->actingAs($user)->post(route('invoices.store'), $this->payload($client));
        $invoice = Invoice::firstOrFail();
        $item = $invoice->items()->first();

        $this->put(route('invoices.update', $invoice), $this->payload($client, [
            'items' => [
                ['id' => $item->id, 'description' => 'Changed', 'quantity' => 1, 'rate' => 50, 'amount' => 50, 'invoice_id' => 999],
                ['description' => 'New line', 'quantity' => 1, 'rate' => 25, 'amount' => 25],
            ],
        ]))->assertRedirect(route('invoices.show', $invoice));

        $items = $invoice->items()->orderBy('id')->get();
        $this->assertSame(['Changed', 'New line'], $items->pluck('description')->all());
        $this->assertTrue($items->every(fn ($i) => $i->invoice_id === $invoice->id));
    }

    public function test_owner_can_download_invoice_pdf(): void
    {
        $user = User::factory()->create();
        $client = Client::factory()->create(['user_id' => $user->id]);
        $invoice = Invoice::factory()->create(['user_id' => $user->id, 'client_id' => $client->id, 'currency' => 'CAD']);
        $invoice->items()->create(['description' => 'Work', 'quantity' => 1, 'rate' => 10, 'amount' => 10]);

        $this->actingAs($user)
            ->get(route('invoices.download', $invoice))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
    }

    public function test_unverified_users_can_use_the_app_and_see_the_verify_banner_data(): void
    {
        $user = User::factory()->unverified()->create();

        $this->actingAs($user)
            ->get(route('invoices.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('auth.user.email_verified_at', null));
    }
}
