<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Estimate;
use App\Models\Invoice;
use App\Models\RecurringProfile;
use App\Models\User;
use App\Services\RecurringRunner;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Page;
use Tests\TestCase;

/** Bugs found by walking invoices through their whole life: copies, edits, payments, schedules. */
class InvoiceLifeTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
        $this->user->currentTeam->forceFill(['plan' => 'paid'])->save();
        $this->actingAs($this->user);
    }

    private function line(string $description = 'Work', float $rate = 1000, array $more = []): array
    {
        return ['description' => $description, 'quantity' => 1, 'rate' => $rate, 'tax_code' => 'none', ...$more];
    }

    private function payload(array $overrides = []): array
    {
        return [
            'to_name' => 'Bob', 'to_email' => 'bob@example.com', 'to_address' => '1 Main St', 'invoice_number' => 'X-1',
            'date' => today()->toDateString(), 'due_date' => today()->addDays(14)->toDateString(), 'status' => 'draft',
            'discount' => 0, 'shipping' => 0, 'items' => [$this->line()], ...$overrides,
        ];
    }

    private function invoice(array $overrides = []): Invoice
    {
        $this->post(route('invoices.store'), $this->payload($overrides))->assertSessionHasNoErrors();

        return Invoice::latest('id')->firstOrFail();
    }

    private function client(array $attributes = []): Client
    {
        return Client::factory()->create(['user_id' => $this->user->id, 'team_id' => $this->user->current_team_id, ...$attributes]);
    }

    private function pay(Invoice $invoice, float $amount): void
    {
        $this->post(route('payments.store', $invoice), ['amount' => $amount, 'paid_at' => today()->toDateString(), 'method' => 'cash'])
            ->assertSessionHasNoErrors();
    }

    public function test_a_fixed_discount_stays_a_fixed_discount_on_copies(): void
    {
        $invoice = $this->invoice(['discount' => 50, 'discount_type' => 'amount']);
        $this->assertSame(950.0, $invoice->total);

        $this->post(route('invoices.duplicate', $invoice));

        $this->assertSame(950.0, Invoice::latest('id')->first()->total);
    }

    public function test_an_estimate_becomes_an_invoice_for_the_same_person_and_amount(): void
    {
        $this->post(route('estimates.store'), $this->payload([
            'discount' => 50, 'discount_type' => 'amount', 'due_date' => null, 'valid_until' => today()->addMonth()->toDateString(),
        ]))->assertSessionHasNoErrors();

        $this->post(route('estimates.convert', Estimate::firstOrFail()));

        $invoice = Invoice::firstOrFail();
        $this->assertSame(950.0, $invoice->total);
        $this->assertSame(['Bob', 'bob@example.com', '1 Main St'], [$invoice->to_name, $invoice->to_email, $invoice->to_address]);
    }

    public function test_the_invoice_page_and_the_clients_page_show_a_fixed_discount_in_money(): void
    {
        $invoice = $this->invoice(['discount' => 50, 'discount_type' => 'amount', 'status' => 'sent']);

        $this->get(route('invoices.show', $invoice))->assertInertia(fn (Page $page) => $page->where('invoice.discount_amount', 50));
        $this->get($invoice->publicUrl())->assertInertia(fn (Page $page) => $page
            ->where('document.discount_amount', 50)->where('document.discount_type', 'amount'));
    }

    public function test_a_sent_invoice_keeps_its_currency_when_the_client_changes_theirs(): void
    {
        $client = $this->client(['currency' => 'USD']);
        $to = ['client_id' => $client->id, 'to_name' => ''];
        $invoice = $this->invoice([...$to, 'status' => 'sent']);
        $client->update(['currency' => 'EUR']);

        $this->put(route('invoices.update', $invoice), $this->payload([...$to, 'status' => 'sent', 'notes' => 'Typo fixed']));
        $this->assertSame('USD', $invoice->fresh()->currency);

        // A draft follows the client
        $draft = $this->invoice([...$to, 'invoice_number' => 'X-2']);
        $this->assertSame('EUR', $draft->currency);
        $client->update(['currency' => 'GBP']);
        $this->put(route('invoices.update', $draft), $this->payload([...$to, 'invoice_number' => 'X-2']));
        $this->assertSame('GBP', $draft->fresh()->currency);
    }

    public function test_an_imported_invoice_keeps_its_currency_when_edited_or_copied(): void
    {
        $this->post(route('guest-invoices.import'), ['invoices' => json_encode([[
            'form' => ['to_name' => 'Bob', 'currency' => 'USD', 'invoice_number' => 'G-1', 'items' => [['description' => 'Work', 'quantity' => 1, 'rate' => 5]]],
            'invoiceTax' => 'none',
        ]])]);
        $invoice = Invoice::firstOrFail();
        $this->assertSame('USD', $invoice->currency);

        $this->put(route('invoices.update', $invoice), $this->payload(['invoice_number' => 'G-1']))->assertSessionHasNoErrors();
        $this->assertSame('USD', $invoice->fresh()->currency);

        $this->post(route('invoices.duplicate', $invoice));
        $this->assertSame('USD', Invoice::latest('id')->first()->currency);
    }

    public function test_an_invoice_can_still_be_edited_after_its_client_is_deleted(): void
    {
        $client = $this->client();
        $gone = $this->client();
        $to = ['client_id' => $client->id, 'to_name' => ''];
        $invoice = $this->invoice($to);
        $client->delete();
        $gone->delete();

        $this->get(route('invoices.edit', $invoice))->assertInertia(fn (Page $page) => $page
            ->has('clients', 1)->where('clients.0.id', $client->id));
        $this->put(route('invoices.update', $invoice), $this->payload([...$to, 'items' => [$this->line('More work', 20)]]))->assertSessionHasNoErrors();
        $this->assertSame(20.0, $invoice->fresh()->total);

        // Another deleted client, or this one on a new invoice, is still refused
        $this->put(route('invoices.update', $invoice), $this->payload(['client_id' => $gone->id]))->assertSessionHasErrors('client_id');
        $this->post(route('invoices.store'), $this->payload([...$to, 'invoice_number' => 'X-2']))->assertSessionHasErrors('client_id');
    }

    public function test_a_line_brought_back_with_undo_returns_to_its_place(): void
    {
        $invoice = $this->invoice(['items' => [$this->line('A'), $this->line('B'), $this->line('C')]]);
        $lines = $invoice->items->map(fn ($i) => $this->line($i->description, 1000, ['id' => $i->id]))->all();

        $this->putJson(route('invoices.autosave', $invoice), $this->payload(['items' => [$lines[0], $lines[2]]]))->assertOk();
        $this->put(route('invoices.update', $invoice), $this->payload(['items' => $lines]));

        $this->assertSame(['A', 'B', 'C'], $invoice->fresh()->items->pluck('description')->all());
    }

    public function test_marking_several_at_once_says_what_really_changed(): void
    {
        $paid = $this->invoice(['status' => 'sent']);
        $this->pay($paid, 400);
        $draft = $this->invoice(['invoice_number' => 'X-2']);

        $this->post(route('invoices.bulk'), ['action' => 'sent', 'ids' => [$paid->id, $draft->id]])
            ->assertSessionHas('inertia.flash_data.toast.message', '1 invoice marked sent. 1 skipped because it has payments.');

        $this->post(route('invoices.bulk'), ['action' => 'paid', 'ids' => [$paid->id, $draft->id]]);
        $this->assertSame(['paid', 'paid'], [$paid->fresh()->status, $draft->fresh()->status]);
        $this->assertSame(1000.0, (float) $paid->payments()->sum('amount'));
    }

    public function test_a_draft_marked_paid_counts_as_sent_too(): void
    {
        $draft = $this->invoice();

        $this->put(route('invoices.updateStatus', $draft), ['status' => 'paid']);

        $this->assertSame('paid', $draft->fresh()->status);
        $this->assertNotNull($draft->fresh()->sent_at);
    }

    public function test_an_expired_estimate_cannot_be_accepted(): void
    {
        $estimate = Estimate::factory()->create([
            'user_id' => $this->user->id, 'team_id' => $this->user->current_team_id, 'status' => 'sent', 'valid_until' => today()->subDay(),
        ]);

        $this->post(route('portal.respond', $estimate->getRawOriginal('public_token')), ['decision' => 'accepted']);

        $this->assertSame('sent', $estimate->fresh()->status);
    }

    public function test_estimates_and_invoices_with_the_same_prefix_do_not_share_a_number(): void
    {
        $this->invoice(['invoice_number' => 'INV-00001']);
        $this->user->currentTeam->update(['estimate_prefix' => 'INV-']);

        $this->assertSame('INV-00002', Estimate::nextNumberFor($this->user->current_team_id));
    }

    public function test_a_schedule_on_the_31st_comes_back_to_the_31st(): void
    {
        $this->travelTo('2027-01-15');
        $invoice = $this->invoice(['client_id' => $this->client()->id, 'to_name' => '']);
        $this->post(route('recurring.store', $invoice), ['frequency' => 'month', 'next_run_on' => '2027-01-31'])->assertSessionHasNoErrors();
        $profile = RecurringProfile::firstOrFail();

        $dates = [];
        for ($n = 0; $n < 4; $n++) {
            $dates[] = app(RecurringRunner::class)->run($profile->fresh())->date->toDateString();
        }

        $this->assertSame(['2027-01-31', '2027-02-28', '2027-03-31', '2027-04-30'], $dates);
    }

    public function test_making_the_next_one_early_does_not_move_the_schedule(): void
    {
        $this->travelTo('2026-12-24');
        $invoice = $this->invoice(['client_id' => $this->client()->id, 'to_name' => '']);
        $this->post(route('recurring.store', $invoice), ['frequency' => 'month', 'next_run_on' => '2027-01-01']);
        $profile = RecurringProfile::firstOrFail();

        $this->post(route('recurring.run', $profile));

        $this->assertSame('2026-12-24', Invoice::latest('id')->first()->date->toDateString());
        $this->assertSame('2027-02-01', CarbonImmutable::parse($profile->fresh()->next_run_on)->toDateString());
    }

    public function test_the_invoice_download_lists_the_discount_in_money(): void
    {
        $this->invoice(['discount' => 10, 'discount_type' => 'percent', 'status' => 'sent']);

        $csv = $this->get(route('reports.export', 'invoices'))->streamedContent();

        $this->assertStringContainsString('Subtotal,Discount,Shipping', $csv);
        $this->assertStringContainsString('1000,100,0', $csv);
    }
}
