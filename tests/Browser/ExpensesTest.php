<?php

use App\Models\Client;
use App\Models\Expense;
use App\Models\Invoice;
use App\Models\User;
use Database\Seeders\DemoSeeder;

// Logging an expense and billing it on to a client (issue #36).

beforeEach(function () {
    $this->seed(DemoSeeder::class);
    $this->user = User::where('email', 'demo@invoflow.test')->first();
    $this->actingAs($this->user);
    $this->client = Client::where('team_id', $this->user->current_team_id)->orderBy('name')->first();
});

it('logs a billable expense and bills it on a new invoice', function (string $device) {
    $page = $device === 'mobile' ? visit('/expenses')->on()->mobile() : visit('/expenses');

    // Keep the page the chain returns: calling the pending one again would open a new page
    $page = $page->click('@add-expense')
        ->type('#x-vendor', 'Hotel Germain')
        ->type('#x-amount', '240')
        ->type('#x-desc', 'Calgary shoot')
        ->click('@expense-billable')
        ->select('#x-client', (string) $this->client->id)
        ->click('@save-expense')
        ->assertSee('Ready to bill')
        ->click("@bill-client-{$this->client->id}")
        ->click('@bill-confirm')
        ->assertSee('at cost. Check it over, then send it.')
        ->assertNoJavaScriptErrors();

    $expense = Expense::where('vendor', 'Hotel Germain')->sole();
    $invoice = $expense->invoiceItem->invoice;
    expect($invoice->status)->toBe('draft')
        ->and($invoice->client_id)->toBe($this->client->id)
        ->and($expense->invoiceItem->description)->toBe('Hotel Germain · Calgary shoot');
    $page->assertPathIs("/invoices/{$invoice->id}/edit");
})->with(['desktop', 'mobile']);

it('adds an unbilled expense to the client’s draft', function () {
    $draft = Invoice::where('team_id', $this->user->current_team_id)->where('status', 'draft')->whereNotNull('client_id')->first();
    $expense = Expense::factory()->billableTo($draft->client)->create(['vendor' => 'Air Canada', 'currency' => $draft->currency]);

    visit('/expenses')
        ->click("@bill-client-{$draft->client_id}")
        ->click("@bill-draft-{$draft->id}")
        ->click('@bill-confirm')
        ->assertSee("added to {$draft->invoice_number}")
        ->assertPathIs("/invoices/{$draft->id}/edit")
        ->assertNoJavaScriptErrors();

    expect($expense->fresh()->invoiceItem->invoice_id)->toBe($draft->id);
});
