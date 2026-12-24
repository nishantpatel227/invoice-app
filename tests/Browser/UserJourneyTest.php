<?php

use App\Models\Invoice;
use App\Models\User;
use Database\Seeders\DemoSeeder;

// Billing someone without a saved client, a custom tax rate, and duplicating, in a real browser

beforeEach(function () {
    $this->seed(DemoSeeder::class);
    $this->user = User::where('email', 'demo@involeaf.test')->first();
    $this->teamId = $this->user->current_team_id;
    $this->actingAs($this->user);
});

it('bills a typed name with a custom tax rate', function () {
    visit('/invoices/create')
        ->assertSee('Choose a client')
        ->click('[data-test="bill-typed"]')
        ->type('#e-to-name', 'Acme GmbH')
        ->type('#e-to-email', 'billing@acme.test')
        ->click('[data-test="open-to_address"]')
        ->type('#e-to_address', "Hauptstr. 1\nBerlin")
        ->type('[aria-label="Line 1 description"]', 'Workshop')
        ->type('[aria-label="Line 1 rate"]', '1000')
        ->select('[aria-label="Line 1 tax"]', 'custom')
        ->type('[aria-label="Custom tax name"]', 'MwSt')
        ->type('[aria-label="Custom tax rate"]', '19')
        ->assertSee('MwSt 19%')
        ->assertSee('1,190.00')
        ->click('Save draft')
        ->assertPathBeginsWith('/invoices/')
        ->assertSee('Acme GmbH')
        ->assertSee('Hauptstr. 1')
        ->assertSee('MwSt 19%')
        ->assertNoJavaScriptErrors();

    $invoice = Invoice::where('team_id', $this->teamId)->latest('id')->first();
    expect($invoice)->client_id->toBeNull()->to_name->toBe('Acme GmbH')->to_email->toBe('billing@acme.test')
        ->tax_name->toBe('MwSt')->tax_total->toBe(190.0)->total->toBe(1190.0);
});

it('asks for a client or a name before saving', function () {
    visit('/invoices/create')
        ->click('[data-test="bill-typed"]')
        ->type('[aria-label="Line 1 description"]', 'Workshop')
        ->type('[aria-label="Line 1 rate"]', '100')
        ->click('Save draft')
        ->assertSee('Choose a client, or type who you’re billing.')
        ->assertPathIs('/invoices/create');
});

it('duplicates an invoice from its page', function () {
    $original = Invoice::where('team_id', $this->teamId)->whereNotNull('client_id')->where('status', 'sent')->firstOrFail();

    visit('/invoices/'.$original->id)
        ->assertSee($original->invoice_number)
        ->click('[aria-label="More actions"]')
        ->click('[role=menuitem]:has-text("Duplicate")')
        ->assertPathEndsWith('/edit')
        ->assertSee('is a copy of '.$original->invoice_number)
        ->assertNoJavaScriptErrors();

    $copy = Invoice::where('team_id', $this->teamId)->latest('id')->first();
    expect($copy->id)->not->toBe($original->id)
        ->and($copy->status)->toBe('draft')
        ->and($copy->client_id)->toBe($original->client_id)
        ->and($copy->total)->toBe($original->total);
});
