<?php

use App\Models\Client;
use App\Models\Invoice;
use App\Models\Product;
use App\Models\User;
use Database\Seeders\DemoSeeder;

// Clients, catalogue, business settings and the command palette, driven like a user would.

beforeEach(function () {
    $this->seed(DemoSeeder::class);
    $this->user = User::where('email', 'demo@involeaf.test')->first();
    $this->team = $this->user->currentTeam;
    $this->actingAs($this->user);
});

// ---------------------------------------------------------------- Clients

it('creates a client with an address and shows it in the list and on its page', function () {
    visit('/clients/create')
        ->assertSee('New client')
        ->type('#c-name', 'Zenith Landscaping')
        ->type('#c-company', 'Zenith Landscaping Ltd.')
        ->type('#c-email', 'accounts@zenith.test')
        ->type('#c-phone', '604-555-0199')
        ->type('#b-1', '88 Cedar Avenue')
        ->type('#b-city', 'Victoria')
        ->type('#b-state', 'BC')
        ->type('#b-zip', 'V8W 1P6')
        ->press('Save client')
        ->assertPathBeginsWith('/clients/')
        ->assertSee('Zenith Landscaping')
        ->assertSee('accounts@zenith.test')
        ->assertSee('88 Cedar Avenue')
        ->assertSee('Victoria BC V8W 1P6')
        ->assertSee('added.')
        ->assertNoJavaScriptErrors();

    $client = Client::where('name', 'Zenith Landscaping')->first();
    expect($client)->not->toBeNull()
        ->and($client->team_id)->toBe($this->team->id)
        ->and($client->billing_address_line1)->toBe('88 Cedar Avenue')
        ->and($client->billing_city)->toBe('Victoria')
        ->and($client->billing_state)->toBe('BC')
        ->and($client->billing_postal_code)->toBe('V8W 1P6')
        ->and($client->email)->toBe('accounts@zenith.test')
        ->and($client->phone_business)->toBe('604-555-0199')
        // "Shipping address is the same" was ticked by default, so shipping copies billing
        ->and($client->shipping_city)->toBe('Victoria');

    visit('/clients')
        ->assertSee('Zenith Landscaping')
        ->assertSee('accounts@zenith.test')
        ->assertNoJavaScriptErrors();
});

it('shows validation errors instead of saving an empty client', function () {
    $before = Client::count();

    visit('/clients/create')
        ->press('Save client')
        ->assertPathIs('/clients/create')
        ->assertNoJavaScriptErrors();

    expect(Client::count())->toBe($before);
});

it('saves a different shipping address when it is not the same as billing', function () {
    visit('/clients/create')
        ->type('#c-name', 'Two Address Co')
        ->type('#c-email', 'two@address.test')
        ->type('#b-1', '1 Billing Road')
        ->type('#b-city', 'Halifax')
        ->type('#b-state', 'NS')
        ->type('#b-zip', 'B3H 1A1')
        ->uncheck('Shipping address is the same')
        ->assertSee('Shipping address')
        ->type('#s-1', '9 Shipping Lane')
        ->type('#s-city', 'Moncton')
        ->type('#s-state', 'NB')
        ->type('#s-zip', 'E1C 1A1')
        ->press('Save client')
        ->assertPathBeginsWith('/clients/')
        ->assertSee('Ships to')
        ->assertSee('9 Shipping Lane')
        ->assertNoJavaScriptErrors();

    $client = Client::where('name', 'Two Address Co')->firstOrFail();
    expect($client->billing_city)->toBe('Halifax')
        ->and($client->shipping_city)->toBe('Moncton')
        ->and($client->shipping_address_line1)->toBe('9 Shipping Lane');
});

it('edits a client and the change shows on its page and in the list', function () {
    $client = Client::where('name', 'Lakeside Bakery')->firstOrFail();

    visit("/clients/{$client->id}")
        ->assertSee('Lakeside Bakery')
        ->click('Edit')
        ->assertPathIs("/clients/{$client->id}/edit")
        ->assertValue('#c-name', 'Lakeside Bakery')
        ->type('#c-name', 'Lakeside Bakery & Cafe')
        ->type('#b-city', 'Penticton')
        ->type('#c-tax', 'GST 998877665')
        ->press('Save changes')
        ->assertPathIs("/clients/{$client->id}")
        ->assertSee('Lakeside Bakery & Cafe')
        ->assertSee('Penticton')
        ->assertSee('GST 998877665')
        ->assertSee('saved.')
        ->assertNoJavaScriptErrors();

    $client->refresh();
    expect($client->name)->toBe('Lakeside Bakery & Cafe')
        ->and($client->billing_city)->toBe('Penticton')
        ->and($client->tax_number)->toBe('GST 998877665');

    visit('/clients')->assertSee('Lakeside Bakery & Cafe')->assertNoJavaScriptErrors();
});

it('searches the client list and clears the search', function () {
    visit('/clients')
        ->assertSee('Harbour Dental')
        ->assertSee('Maple & Co.')
        ->type('[aria-label="Search clients"]', 'harbour')
        ->wait(1.2)
        ->assertSee('Harbour Dental')
        ->assertDontSee('Maple & Co.')
        ->assertDontSee('Northwind Studio')
        ->type('[aria-label="Search clients"]', 'no-such-client-xyz')
        ->wait(1.2)
        ->assertSee('No clients match')
        ->click('Clear search')
        ->wait(1.2)
        ->assertSee('Harbour Dental')
        ->assertSee('Maple & Co.')
        ->assertNoJavaScriptErrors();
});

it('opens a client from the list by clicking its name', function () {
    $client = Client::where('name', 'Northwind Studio')->firstOrFail();

    visit('/clients')
        ->click('Northwind Studio')
        ->assertPathIs("/clients/{$client->id}")
        ->assertSee('Outstanding')
        ->assertSee('Collected')
        ->assertNoJavaScriptErrors();
});

it('deletes a client from its page, sends it to the trash and can undo', function () {
    $client = Client::where('name', 'Blue Fern Yoga')->firstOrFail();
    $invoiceCount = Invoice::where('client_id', $client->id)->count();

    visit("/clients/{$client->id}")
        ->click('[aria-label="More actions"]')
        ->click('Delete client')
        ->assertSee('Delete Blue Fern Yoga?')
        ->click('Move to trash')
        ->assertPathIs('/clients')
        ->assertSee('moved to the trash')
        ->assertDontSee('Blue Fern Yoga?')
        ->assertNoJavaScriptErrors();

    expect(Client::find($client->id))->toBeNull()
        ->and(Client::onlyTrashed()->find($client->id))->not->toBeNull()
        // invoices are kept
        ->and(Invoice::where('client_id', $client->id)->count())->toBe($invoiceCount);
});

it('restores a deleted client with the Undo button on the toast', function () {
    $client = Client::where('name', 'Blue Fern Yoga')->firstOrFail();

    visit("/clients/{$client->id}")
        ->click('[aria-label="More actions"]')
        ->click('Delete client')
        ->click('Move to trash')
        ->assertSee('moved to the trash')
        ->assertSee('Undo')
        ->click('Undo')
        ->wait(1)
        ->assertNoJavaScriptErrors();

    expect(Client::find($client->id))->not->toBeNull();
});

it('bulk-deletes selected clients from the list', function () {
    $a = Client::where('name', 'Harbour Dental')->firstOrFail();
    $b = Client::where('name', 'Pine Ridge Inc.')->firstOrFail();

    visit('/clients')
        ->check('[aria-label="Select Harbour Dental"]')
        ->check('[aria-label="Select Pine Ridge Inc."]')
        ->assertSee('2 selected')
        ->click('Delete')
        ->assertSee('Delete 2 clients?')
        ->click('Move to trash')
        ->assertSee('2 clients moved to the trash')
        ->assertNoJavaScriptErrors();

    expect(Client::find($a->id))->toBeNull()
        ->and(Client::find($b->id))->toBeNull()
        ->and(Client::onlyTrashed()->whereIn('id', [$a->id, $b->id])->count())->toBe(2);
});

// ---------------------------------------------------------------- Products & services

it('adds a product to the catalogue', function () {
    visit('/products')
        ->assertSee('Products & services')
        ->assertSee('Design hours')
        ->click('Add item')
        ->assertSee('Add to catalogue')
        ->type('#p-name', 'Brand workshop')
        ->type('#p-desc', 'Half-day strategy workshop')
        ->type('#p-price', '1250')
        ->select('#p-unit', 'project')
        ->press('Save')
        ->assertSee('Brand workshop')
        ->assertSee('Half-day strategy workshop')
        ->assertDontSee('Add to catalogue')
        ->assertNoJavaScriptErrors();

    $product = Product::where('name', 'Brand workshop')->first();
    expect($product)->not->toBeNull()
        ->and($product->team_id)->toBe($this->team->id)
        ->and((float) $product->unit_price)->toBe(1250.0)
        ->and($product->unit)->toBe('project')
        ->and($product->description)->toBe('Half-day strategy workshop');
});

it('rejects a product with no price', function () {
    $before = Product::count();

    visit('/products')
        ->click('Add item')
        ->type('#p-name', 'Free thing')
        ->press('Save')
        ->assertSee('Add to catalogue')
        ->assertNoJavaScriptErrors();

    expect(Product::count())->toBe($before);
});

it('edits a product', function () {
    $product = Product::where('name', 'Logo refresh')->firstOrFail();

    visit('/products')
        ->click('[aria-label="Edit Logo refresh"]')
        ->assertSee('Edit Logo refresh')
        ->assertValue('#p-name', 'Logo refresh')
        ->type('#p-name', 'Logo refresh deluxe')
        ->type('#p-price', '975')
        ->type('#p-desc', 'Three concepts, two rounds')
        ->press('Save')
        ->assertSee('Logo refresh deluxe')
        ->assertSee('Three concepts, two rounds')
        ->assertNoJavaScriptErrors();

    $product->refresh();
    expect($product->name)->toBe('Logo refresh deluxe')
        ->and((float) $product->unit_price)->toBe(975.0)
        ->and($product->description)->toBe('Three concepts, two rounds');
});

it('hides a product from the invoice editor with the visibility checkbox', function () {
    $product = Product::where('name', 'Photo editing')->firstOrFail();

    visit('/products')
        ->click('[aria-label="Edit Photo editing"]')
        ->uncheck('Show in the invoice editor')
        ->press('Save')
        ->assertSee('Hidden')
        ->assertNoJavaScriptErrors();

    expect((bool) $product->fresh()->is_active)->toBeFalse();
});

it('searches the catalogue', function () {
    visit('/products')
        ->assertSee('Design hours')
        ->assertSee('Monthly retainer')
        ->type('[aria-label="Search products and services"]', 'retainer')
        ->wait(1.2)
        ->assertSee('Monthly retainer')
        ->assertDontSee('Design hours')
        ->type('[aria-label="Search products and services"]', 'zzzz-nothing')
        ->wait(1.2)
        ->assertSee('Nothing matches')
        ->assertNoJavaScriptErrors();
});

it('deletes a product after confirming', function () {
    $product = Product::where('name', 'Consulting call')->firstOrFail();

    visit('/products')
        ->click('[aria-label="Actions for Consulting call"]')
        ->click('[role=menuitem]:has-text("Delete")')
        ->assertSee('Delete Consulting call?')
        ->assertSee('Invoices that already use it keep their lines.')
        ->click('Delete')
        ->wait(1)
        ->assertDontSee('Delete Consulting call?')
        ->assertNoJavaScriptErrors();

    expect(Product::find($product->id))->toBeNull();
    visit('/products')->assertDontSee('60-minute video call');
});

it('keeps the product when the delete confirmation is cancelled', function () {
    $product = Product::where('name', 'Consulting call')->firstOrFail();

    visit('/products')
        ->click('[aria-label="Actions for Consulting call"]')
        ->click('[role=menuitem]:has-text("Delete")')
        ->assertSee('Delete Consulting call?')
        ->click('Cancel')
        ->assertDontSee('Delete Consulting call?')
        ->assertSee('Consulting call')
        ->assertNoJavaScriptErrors();

    expect(Product::find($product->id))->not->toBeNull();
});

it('adds a catalogue product as an invoice line with its description and rate', function () {
    $product = Product::create([
        'team_id' => $this->team->id, 'name' => 'Zebra audit', 'description' => 'Full accessibility audit of one site',
        'unit_price' => 480, 'unit' => 'project',
    ]);

    visit('/invoices/create')
        ->click('From catalogue')
        ->assertSee('Zebra audit')
        ->click('Zebra audit')
        ->assertValue('[aria-label="Line 1 rate"]', '480')
        ->assertValue('[aria-label="Line 1 quantity"]', '1')
        ->assertNoJavaScriptErrors();

    // description lives in a textarea; read it directly
    $page = visit('/invoices/create')->click('From catalogue')->click('Zebra audit');
    $page->assertScript("document.querySelector('[aria-label=\"Line 1 description\"]').value.includes('Zebra audit')");
    // and the line takes the product's price
    $page->assertScript("[...document.querySelectorAll('input')].some((i) => i.value === '480' || i.value === '480.00')");
});

// ---------------------------------------------------------------- Business settings

it('saves business name, address and GST number and shows them in the invoice preview', function () {
    visit('/settings/business')
        ->assertSee('Your business')
        ->assertValue('#b-name', 'Alex Martin Design')
        ->type('#b-name', 'Martin & Daughters Studio')
        ->type('#b-a1', '77 Granville Street')
        ->type('#b-city', 'Vancouver')
        ->select('#b-prov', 'BC')
        ->type('#b-postal', 'V6C 1T4')
        ->type('#b-tax', '555666777 RT0001')
        ->press('Save changes')
        ->assertSee('Business settings saved.')
        ->assertNoJavaScriptErrors();

    $this->team->refresh();
    expect($this->team->name)->toBe('Martin & Daughters Studio')
        ->and($this->team->address_line1)->toBe('77 Granville Street')
        ->and($this->team->city)->toBe('Vancouver')
        ->and($this->team->province)->toBe('BC')
        ->and($this->team->postal_code)->toBe('V6C 1T4')
        ->and($this->team->tax_number)->toBe('555666777 RT0001');

    // reload shows persisted values
    visit('/settings/business')
        ->assertValue('#b-name', 'Martin & Daughters Studio')
        ->assertValue('#b-tax', '555666777 RT0001');

    // the invoice editor's live preview uses the new business details
    visit('/invoices/create')
        ->assertSee('Live preview')
        ->assertSee('Martin & Daughters Studio')
        ->assertSee('77 Granville Street')
        ->assertSee('555666777 RT0001')
        ->assertNoJavaScriptErrors();
});

it('will not save business settings without a name', function () {
    visit('/settings/business')
        ->type('#b-name', '')
        ->type('#b-city', 'Anywhere')
        ->press('Save changes')
        ->assertDontSee('Business settings saved.')
        ->assertNoJavaScriptErrors();

    expect($this->team->fresh()->name)->toBe('Alex Martin Design');
});

it('only enables Save changes once something is edited', function () {
    visit('/settings/business')
        ->assertButtonDisabled('Save changes')
        ->type('#b-phone', '250-555-0100')
        ->assertButtonEnabled('Save changes')
        ->assertNoJavaScriptErrors();
});

it('changes invoice numbering and reminder days', function () {
    visit('/settings/business')
        ->click('@tab-invoices')
        ->type('#n-inv', 'BILL-')
        ->type('#n-pad', '4')
        ->click('@tab-emails')
        ->type('[aria-label="Days late"]', '45')
        ->click('Add')
        ->assertSee('45 days late')
        ->click('[aria-label="Remove 3 days"]')
        ->press('Save changes')
        ->assertSee('Business settings saved.')
        ->assertNoJavaScriptErrors();

    $this->team->refresh();
    expect($this->team->invoice_prefix)->toBe('BILL-')
        ->and((int) $this->team->number_padding)->toBe(4)
        ->and($this->team->reminderSchedule())->toBe([10, 30, 45]);
});

// ---------------------------------------------------------------- Command palette

it('opens the command palette from the header, finds a client and goes to it', function () {
    $client = Client::where('name', 'Cedar & Stone Architects')->firstOrFail();

    visit('/dashboard')
        ->click('[aria-label="Search (Command K)"]')
        ->assertSee('Go to')
        ->type('[aria-label="Search"][role="combobox"]', 'Cedar')
        ->wait(1)
        ->assertSee('Cedar & Stone Architects')
        ->click('[role=option]:has-text("Cedar & Stone Architects"):not(:has-text("INV-"))')
        ->assertPathIs("/clients/{$client->id}")
        ->assertSee('Cedar & Stone Architects')
        ->assertNoJavaScriptErrors();
});

it('opens the command palette with Cmd+K and picks a result with the keyboard', function () {
    $client = Client::where('name', 'Harbour Dental')->firstOrFail();

    $page = visit('/dashboard');
    $page->script("document.dispatchEvent(new KeyboardEvent('keydown', {key: 'k', metaKey: true, bubbles: true}))");
    $page->assertVisible('[role=dialog] [role="combobox"]')
        ->type('[role="combobox"]', $client->email)
        ->wait(1)
        ->assertSee('Harbour Dental')
        ->keys('[role="combobox"]', 'Enter')
        ->wait(1)
        ->assertPathIs("/clients/{$client->id}")
        ->assertNoJavaScriptErrors();
});

it('uses the command palette to jump to a page and to an invoice', function () {
    $invoice = Invoice::where('team_id', $this->team->id)->whereNotNull('client_id')->firstOrFail();

    visit('/dashboard')
        ->click('[aria-label="Search (Command K)"]')
        ->click('Reports & exports')
        ->assertPathIs('/reports')
        ->click('[aria-label="Search (Command K)"]')
        ->type('[role="combobox"]', $invoice->invoice_number)
        ->wait(1)
        ->keys('[role="combobox"]', 'Enter')
        ->wait(1)
        ->assertPathIs("/invoices/{$invoice->id}")
        ->assertNoJavaScriptErrors();
});

it('shows an empty state in the command palette when nothing matches', function () {
    visit('/dashboard')
        ->click('[aria-label="Search (Command K)"]')
        ->type('[role="combobox"]', 'qqqqzzzz')
        ->wait(1)
        ->assertSee('No results for')
        ->keys('[role="combobox"]', 'Escape')
        ->assertDontSee('No results for')
        ->assertNoJavaScriptErrors();
});
