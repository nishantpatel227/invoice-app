<?php

use App\Mail\DocumentMail;
use App\Models\Client;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Support\Facades\Mail;

beforeEach(function () {
    $this->seed(DemoSeeder::class);
    $this->user = User::where('email', 'demo@involeaf.test')->first();
    $this->teamId = $this->user->current_team_id;
    $this->actingAs($this->user);
});

/** A fresh sent invoice for Maple & Co. (Ontario, HST 13%): 2 x 100.00 = 226.00 with tax. */
function sentInvoice(int $teamId, string $status = 'sent'): Invoice
{
    $client = Client::where('team_id', $teamId)->where('name', 'Maple & Co.')->firstOrFail();
    $invoice = Invoice::create([
        'user_id' => $client->user_id, 'team_id' => $teamId, 'client_id' => $client->id, 'from_name' => 'Alex',
        'invoice_number' => 'TST-0001', 'date' => today()->toDateString(), 'due_date' => today()->addDays(14)->toDateString(),
        'payment_terms' => 'Net 14', 'subtotal' => 200, 'tax_percent' => 0, 'tax_total' => 26, 'discount' => 0, 'shipping' => 0,
        'total' => 226, 'currency' => 'CAD', 'status' => $status, 'sent_at' => $status === 'draft' ? null : now(),
    ]);
    $invoice->items()->create(['description' => 'Test work', 'quantity' => 2, 'rate' => 100, 'amount' => 200, 'tax_code' => 'hst13']);

    return $invoice;
}

function openMenu($page)
{
    return $page->click('[aria-label="More actions"]');
}

it('creates an invoice, shows the live total with tax, and reviews the email before sending', function (string $device) {
    Mail::fake();
    $before = Invoice::where('team_id', $this->teamId)->count();

    $page = $device === 'mobile' ? visit('/invoices/create')->on()->mobile() : visit('/invoices/create')->on()->desktop();
    $page = $page->assertSee('Choose a client')
        ->click('Choose a client')
        ->type('[aria-label="Search clients"]', 'Maple')
        ->click('[role=option]:has-text("Maple & Co.")')
        ->assertSee('billing2@example.com')
        ->type('[aria-label="Line 1 description"]', 'Website tune-up')
        ->type('[aria-label="Line 1 quantity"]', '2')
        ->type('[aria-label="Line 1 rate"]', '100')
        ->assertSelected('#e-tax', 'hst13')
        ->assertSee('226.00');

    // The live total follows edits
    $page->type('[aria-label="Line 1 rate"]', '200')->assertSee('452.00');
    $page->type('[aria-label="Line 1 rate"]', '100')->assertSee('226.00');

    $page->click($device === 'mobile' ? 'Review email' : 'Save & review email')
        ->assertSee('Email this invoice')
        ->assertValue('#sd-to', 'billing2@example.com');
    $draft = Invoice::where('team_id', $this->teamId)->latest('id')->firstOrFail();
    expect($draft->status)->toBe('draft')->and($draft->sent_at)->toBeNull();
    Mail::assertNothingQueued();
    $page->click('[role=dialog] button[type=submit]')
        ->assertSee('queued for billing2@example.com')
        ->assertPathBeginsWith('/invoices/')
        ->assertDontSee('Choose a client')
        ->assertSee('Maple & Co.')
        ->assertSee('226.00')
        ->assertSee('Website tune-up')
        ->assertNoJavaScriptErrors();

    expect(Invoice::where('team_id', $this->teamId)->count())->toBe($before + 1);
    $invoice = Invoice::where('team_id', $this->teamId)->latest('id')->first();
    expect($invoice->status)->toBe('sent')
        ->and((float) $invoice->total)->toBe(226.0)
        ->and((float) $invoice->tax_total)->toBe(26.0)
        ->and($invoice->client->name)->toBe('Maple & Co.')
        ->and($invoice->items)->toHaveCount(1)
        ->and($invoice->items->first()->description)->toBe('Website tune-up');
    $page->assertSee($invoice->invoice_number);
    Mail::assertQueued(DocumentMail::class, 1);
    Mail::assertQueued(DocumentMail::class, fn ($m) => $m->hasTo('billing2@example.com') && $m->attachPdf);
    $this->get(route('invoices.download', $invoice))->assertOk()->assertHeader('content-type', 'application/pdf');
})->with(['desktop', 'mobile']);

it('leaves an edited draft unsent when email review is cancelled', function () {
    Mail::fake();
    $invoice = sentInvoice($this->teamId, 'draft');
    visit('/invoices/'.$invoice->id.'/edit')->on()->desktop()
        ->click('Save & review email')
        ->assertSee('Email this invoice')
        ->click('Cancel')
        ->assertDontSee('Email this invoice')
        ->assertSee('Draft');
    expect($invoice->fresh()->status)->toBe('draft');
    Mail::assertNothingQueued();
});

it('refuses to save an invoice without a client', function () {
    $before = Invoice::where('team_id', $this->teamId)->count();

    visit('/invoices/create')->on()->desktop()
        ->type('[aria-label="Line 1 description"]', 'Nothing')
        ->type('[aria-label="Line 1 rate"]', '10')
        ->click('Save & review email')
        ->assertPathIs('/invoices/create')
        ->assertSee('Check the highlighted fields')
        ->assertNoJavaScriptErrors();

    expect(Invoice::where('team_id', $this->teamId)->count())->toBe($before);
});

it('opens the preview from the total in the phone bar, with no second Preview button', function () {
    visit('/invoices/create')->on()->mobile()
        ->assertMissing('main button:text-is("Preview")')
        ->click('[data-test="phone-total"]')
        ->assertSee('What your client sees')
        ->assertNoJavaScriptErrors();
});

it('uses one tax for the invoice, opens tax per line, and steps quantities (#154, #155)', function () {
    visit('/invoices/create')->on()->mobile()
        ->click('[data-test="bill-typed"]')
        ->type('#e-to-name', 'Step Client')
        ->assertMissing('[aria-label="Line 1 tax"]')
        ->type('[aria-label="Line 1 rate"]', '100')
        ->click('[aria-label="Increase qty, line 1"]')
        ->assertValue('[aria-label="Line 1 quantity"]', '2')
        ->click('[aria-label="Increase rate, line 1"]')
        ->assertValue('[aria-label="Line 1 rate"]', '101')
        ->select('#e-tax', 'none')
        ->assertSee('$202.00')
        ->click('[data-test="tax-per-line"]')
        ->assertSelected('[aria-label="Line 1 tax"]', 'none')
        ->assertSee('Hide tax per line')
        ->assertNoJavaScriptErrors();
});

it('saves a draft, edits a line and saves the changes', function () {
    $page = visit('/invoices/create')->on()->desktop()
        ->click('Choose a client')
        ->click('[role=option]:has-text("Harbour Dental")')
        ->type('[aria-label="Line 1 description"]', 'Draft job')
        ->type('[aria-label="Line 1 quantity"]', '1')
        ->type('[aria-label="Line 1 rate"]', '500')
        ->assertSelected('#e-tax', 'hst14')
        ->assertSee('570.00')
        ->click('Save draft')
        ->assertPathBeginsWith('/invoices/')
        ->assertSee('Draft job')
        ->assertSee('Draft');

    $invoice = Invoice::where('team_id', $this->teamId)->latest('id')->first();
    expect($invoice->status)->toBe('draft')->and((float) $invoice->total)->toBe(570.0);

    $page->navigate('/invoices/'.$invoice->id.'/edit')
        ->assertSee('Edit '.$invoice->invoice_number)
        ->assertValue('[aria-label="Line 1 description"]', 'Draft job')
        ->type('[aria-label="Line 1 description"]', 'Draft job, revised')
        ->type('[aria-label="Line 1 rate"]', '600')
        ->assertSee('684.00')
        ->click('Save draft')
        ->assertPathIs('/invoices/'.$invoice->id)
        ->assertSee('Draft job, revised')
        ->assertSee('684.00')
        ->assertNoJavaScriptErrors();

    $invoice->refresh();
    expect((float) $invoice->total)->toBe(684.0)
        ->and($invoice->status)->toBe('draft')
        ->and($invoice->items)->toHaveCount(1)
        ->and($invoice->items->first()->description)->toBe('Draft job, revised');
});

it('adds and removes a second line in the editor', function () {
    visit('/invoices/create')->on()->desktop()
        ->click('Choose a client')
        ->click('[role=option]:has-text("Maple & Co.")')
        ->type('[aria-label="Line 1 description"]', 'One')
        ->type('[aria-label="Line 1 rate"]', '100')
        ->click('Add line')
        ->type('[aria-label="Line 2 description"]', 'Two')
        ->type('[aria-label="Line 2 rate"]', '50')
        ->assertSee('169.50')
        ->click('[aria-label="Remove line 2"]')
        ->assertSee('Line removed')
        ->assertSee('113.00')
        ->assertNoJavaScriptErrors();
});

it('keeps a ship to address, a chosen due date and a discount typed on the invoice', function (string $device) {
    $page = visit('/invoices/create');
    ($device === 'mobile' ? $page->on()->mobile() : $page->on()->desktop())
        ->click('Choose a client')
        ->click('[role=option]:has-text("Maple & Co.")')
        ->click('[data-test="open-ship_to"]')
        ->type('#e-ship_to', '12 Dock Road, Halifax')
        ->type('#e-due', '2030-01-15')
        ->assertSelected('#e-terms', 'custom')
        ->type('[aria-label="Line 1 description"]', 'Crate')
        ->type('[aria-label="Line 1 rate"]', '100')
        ->click('[data-test="open-discount"]')
        ->type('#e-discount', '10')
        ->assertSee('101.70')
        ->click($device === 'mobile' ? 'button:visible:text-is("Save draft")' : 'Save draft')
        ->assertSee('Timeline')
        ->assertSee('12 Dock Road, Halifax')
        ->assertNoJavaScriptErrors();

    $invoice = Invoice::where('team_id', $this->teamId)->latest('id')->first();
    expect($invoice)->ship_to->toBe('12 Dock Road, Halifax')->total->toBe(101.7)
        ->and($invoice->due_date->toDateString())->toBe('2030-01-15');
})->with(['desktop', 'mobile']);

it('asks for a deposit typed on the invoice', function (string $device) {
    $page = visit('/invoices/create');
    $page = $device === 'mobile' ? $page->on()->mobile() : $page->on()->desktop();
    $page->click('[data-test="bill-typed"]')
        ->type('#e-to-name', 'Deposit Client')
        ->type('[aria-label="Line 1 description"]', 'Kitchen')
        ->type('[aria-label="Line 1 rate"]', '1000')
        ->select('#e-tax', 'none')
        ->click('[data-test="open-deposit"]')
        ->type('#e-deposit', '30')
        ->assertSee('$700.00')
        ->click($device === 'mobile' ? 'button:visible:text-is("Save draft")' : 'Save draft')
        ->assertSee('deposit comes first')
        ->assertNoJavaScriptErrors();

    $invoice = Invoice::where('team_id', $this->teamId)->latest('id')->first();
    expect($invoice->deposit_due)->toBe(300.0);
})->with(['desktop', 'mobile']);

it('records a partial payment, removes it, then marks the invoice paid', function () {
    $invoice = sentInvoice($this->teamId);

    $page = visit('/invoices/'.$invoice->id)->on()->desktop()
        ->assertSee('TST-0001')
        ->assertSee('No payments yet')
        ->click('Record payment')
        ->assertSee('Record a payment')
        ->type('#rp-amount', '100')
        ->type('#rp-ref', 'Cheque 77')
        ->assertSee('126.00 will still be owed')
        ->click('[role=dialog] button[type=submit]')
        ->assertSee('Partly paid')
        ->assertSee('Still owed')
        ->assertSee('126.00')
        ->assertSee('Cheque 77')
        ->assertDontSee('No payments yet');

    $payment = Payment::where('invoice_id', $invoice->id)->firstOrFail();
    expect((float) $payment->amount)->toBe(100.0)->and($payment->reference)->toBe('Cheque 77');
    expect((float) $invoice->fresh()->amount_paid)->toBe(100.0)->and($invoice->fresh()->status)->toBe('sent');

    // Removing goes through the confirm dialog; cancelling keeps it
    $page->click('[aria-label^="Remove payment of"]')
        ->assertSee('Remove this payment?')
        ->click('Cancel')
        ->assertDontSee('Remove this payment?');
    expect(Payment::where('invoice_id', $invoice->id)->count())->toBe(1);

    $page->click('[aria-label^="Remove payment of"]')
        ->click('Remove payment')
        ->assertSee('Payment removed')
        ->assertSee('No payments yet')
        ->assertDontSee('Partly paid');
    expect(Payment::where('invoice_id', $invoice->id)->count())->toBe(0);
    expect((float) $invoice->fresh()->amount_paid)->toBe(0.0);

    // Mark paid in full from the menu
    openMenu($page)->click('Mark paid in full')
        ->assertSee('Paid')
        ->assertDontSee('Record payment')
        ->assertNoJavaScriptErrors();
    expect($invoice->fresh()->status)->toBe('paid');
});

it('pays an invoice off with a partial payment then the rest', function () {
    $invoice = sentInvoice($this->teamId);

    visit('/invoices/'.$invoice->id)->on()->desktop()
        ->assertSee('TST-0001')
        ->click('Record payment')
        ->type('#rp-amount', '26')
        ->click('[role=dialog] button[type=submit]')
        ->assertSee('Partly paid')
        ->click('Add')
        ->assertSee('Record a payment')
        ->assertValue('#rp-amount', '200')
        ->assertSee('This pays the invoice in full')
        ->click('[role=dialog] button[type=submit]')
        ->assertSee('is paid in full')
        ->assertDontSee('Partly paid')
        ->assertNoJavaScriptErrors();

    expect($invoice->fresh()->status)->toBe('paid')
        ->and(Payment::where('invoice_id', $invoice->id)->count())->toBe(2);
});

it('does not accept a payment bigger than the balance', function () {
    $invoice = sentInvoice($this->teamId);

    visit('/invoices/'.$invoice->id)->on()->desktop()
        ->assertSee('TST-0001')
        ->click('Record payment')
        ->type('#rp-amount', '999')
        ->click('[role=dialog] button[type=submit]')
        ->assertSee('more than the')
        ->assertNoJavaScriptErrors();

    expect(Payment::where('invoice_id', $invoice->id)->count())->toBe(0);
});

it('emails an invoice from the send modal', function () {
    Mail::fake();
    $invoice = sentInvoice($this->teamId, 'draft');

    visit('/invoices/'.$invoice->id)->on()->desktop()
        ->assertSee('TST-0001')
        ->click('Send')
        ->assertSee('Email this invoice')
        ->assertValue('#sd-to', 'billing2@example.com')
        ->type('#sd-to', 'client@example.com')
        ->type('#sd-subject', 'Your invoice TST-0001')
        ->click('[role=dialog] button[type=submit]')
        ->assertSee('TST-0001 queued for client@example.com')
        ->assertNoJavaScriptErrors();

    expect($invoice->fresh()->status)->toBe('sent');
    Mail::assertQueued(DocumentMail::class, fn ($m) => $m->hasTo('client@example.com'));
});

it('checks the email address in the send modal', function () {
    Mail::fake();
    $invoice = sentInvoice($this->teamId, 'draft');

    visit('/invoices/'.$invoice->id)->on()->desktop()
        ->assertSee('TST-0001')
        ->click('Send')
        ->type('#sd-to', 'not-an-email')
        ->click('[role=dialog] button[type=submit]')
        ->assertSee('Email this invoice')
        ->assertNoJavaScriptErrors();

    expect($invoice->fresh()->status)->toBe('draft');
    Mail::assertNothingQueued();
});

it('deletes an invoice from its page and it lands in the trash', function () {
    $invoice = sentInvoice($this->teamId);

    $page = visit('/invoices/'.$invoice->id)->on()->desktop()->assertSee('TST-0001');
    openMenu($page)->click('Delete')
        ->assertSee('Delete TST-0001?')
        ->click('Move to trash')
        ->assertPathIs('/invoices')
        ->assertScript("[...document.querySelectorAll('tbody')].some(t => t.textContent.includes('TST-0001'))", false)
        ->assertNoJavaScriptErrors();

    expect(Invoice::withTrashed()->find($invoice->id)->trashed())->toBeTrue();

    $page->navigate('/trash')->assertSee('TST-0001')->assertNoJavaScriptErrors();
});

it('restores a deleted invoice from the trash', function () {
    $invoice = sentInvoice($this->teamId);
    $invoice->delete();

    visit('/trash')
        ->assertSee('TST-0001')
        ->click('li:has-text("TST-0001") >> text=Restore')
        ->assertDontSee('TST-0001')
        ->assertNoJavaScriptErrors();

    expect($invoice->fresh()->trashed())->toBeFalse();

    visit('/invoices/'.$invoice->id)->assertSee('TST-0001');
});

it('deletes one invoice for good from the trash', function () {
    $invoice = sentInvoice($this->teamId);
    $invoice->delete();
    $others = Invoice::onlyTrashed()->where('team_id', $this->teamId)->where('id', '!=', $invoice->id)->pluck('id');

    $page = visit('/trash')
        ->assertSee('TST-0001')
        ->click('[aria-label="Delete TST-0001 for good"]')
        ->assertSee('Delete TST-0001 for good?')
        ->click('Cancel');
    expect(Invoice::withTrashed()->whereKey($invoice->id)->exists())->toBeTrue();

    $page->click('[aria-label="Delete TST-0001 for good"]')
        ->click('Delete for good')
        ->assertDontSee('TST-0001')
        ->assertNoJavaScriptErrors();

    expect(Invoice::withTrashed()->whereKey($invoice->id)->exists())->toBeFalse()
        ->and(Invoice::withTrashed()->whereIn('id', $others)->count())->toBe($others->count());
});

it('filters the invoice list by search and status tab', function () {
    $total = Invoice::where('team_id', $this->teamId)->count();
    $overdue = Invoice::where('team_id', $this->teamId)->where('status', 'sent')->whereDate('due_date', '<', today())->count();
    expect($overdue)->toBeGreaterThan(0);
    $partial = Invoice::where('team_id', $this->teamId)->where('status', 'sent')->where('amount_paid', '>', 0)->firstOrFail();
    $other = Invoice::where('team_id', $this->teamId)->where('id', '!=', $partial->id)->firstOrFail();

    $page = visit('/invoices')->on()->desktop()
        ->assertSee($partial->invoice_number)
        ->assertSee($other->invoice_number)
        ->type('[aria-label="Search invoices"]', $partial->invoice_number)
        ->assertSee($partial->invoice_number)
        ->assertDontSee($other->invoice_number)
        ->type('[aria-label="Search invoices"]', 'zzz-nothing')
        ->assertSee('No invoices match these filters')
        ->click('Clear filters')
        ->assertSee($other->invoice_number);

    $page->click('[role=tab]:has-text("Overdue")')
        ->assertScript('document.querySelectorAll("tbody tr").length', min($overdue, 25))
        ->assertScript("[...document.querySelectorAll('tbody')].some(t => t.textContent.includes('Draft'))", false)
        ->assertQueryStringHas('status', 'overdue');

    $page->click('[role=tab]:has-text("Partly paid")')
        ->assertSee($partial->invoice_number)
        ->assertDontSee($other->invoice_number)
        ->assertQueryStringHas('status', 'partial');

    $page->click('[role=tab]:has-text("All")')
        ->assertSee($other->invoice_number)
        ->assertNoJavaScriptErrors();
});

it('filters the invoice list by date', function (string $device) {
    $old = Invoice::where('team_id', $this->teamId)->orderBy('date')->firstOrFail();
    $day = $old->date->toDateString();

    visit('/invoices')->on()->{$device}()
        ->select('[aria-label="Issued"]', 'custom')
        ->type('[aria-label="From"]', $day)
        ->type('[aria-label="To"]', $day)
        ->wait(1.5)
        ->assertQueryStringHas('to', $day)
        ->assertSee($old->invoice_number)
        ->assertScript('document.documentElement.scrollWidth <= innerWidth')
        ->click('Clear')
        ->wait(1)
        ->assertMissing('[aria-label="From"]')
        ->assertNoJavaScriptErrors();
})->with(['desktop', 'mobile']);

it('keeps the phone save bar clear of the tab bar, with 44px buttons and no New button (#104)', function (string $path) {
    $path = str_replace('{id}', (string) Invoice::where('team_id', $this->teamId)->where('status', 'draft')->value('id') ?? sentInvoice($this->teamId)->id, $path);

    visit($path)->on()->mobile()
        ->assertScript("!document.querySelector('nav[aria-label=\"Main\"] .fab')")
        ->assertScript("(() => { const bar = document.querySelector('.phone-bar').getBoundingClientRect(); const tabs = document.querySelector('nav[aria-label=\"Main\"]').getBoundingClientRect(); return tabs.top - bar.bottom >= 11; })()")
        ->assertScript("[...document.querySelectorAll('.phone-bar button.btn-primary, .phone-bar button.btn-secondary')].every(b => b.getBoundingClientRect().height >= 44)")
        ->assertNoJavaScriptErrors();
})->with(['/invoices/create', '/invoices/{id}/edit']);

it('shows the New button on other phone pages (#104)', function () {

    visit('/invoices')->on()->mobile()->assertPresent('nav[aria-label="Main"] .fab')->assertNoJavaScriptErrors();
});

it('shows "Paid in full" on a paid invoice, with no zero balance (#111)', function () {
    $invoice = sentInvoice($this->teamId);
    $invoice->payments()->create(['team_id' => $this->teamId, 'amount' => 226, 'paid_at' => today(), 'method' => 'cash']);
    $invoice->update(['status' => 'paid']);

    foreach ([route('invoices.show', $invoice), $invoice->fresh()->publicUrl()] as $url) {
        visit($url)
            ->assertSeeIn('[data-paper]', 'Paid in full')
            ->assertDontSeeIn('[data-paper]', 'Amount due')
            ->assertDontSeeIn('[data-paper]', 'Balance due')
            ->assertNoJavaScriptErrors();
    }
});

it('shows the paper’s status pill in the day status colours, also at night (#130)', function () {
    $invoice = sentInvoice($this->teamId);
    $invoice->payments()->create(['team_id' => $this->teamId, 'amount' => 226, 'paid_at' => today(), 'method' => 'cash']);
    $invoice->update(['status' => 'paid']);

    visit(route('invoices.show', $invoice))->inDarkMode()
        ->assertScript("getComputedStyle(document.querySelector('[data-paper] .badge')).backgroundColor === 'rgb(211, 245, 222)'")
        ->assertDontSeeIn('[data-paper]', '#TST-0001')
        ->assertNoJavaScriptErrors();
});

it('shows the whole total in the phone save bar, beside the buttons', function (string $path, string $button) {
    $page = visit($path)->on()->mobile()
        ->type('[aria-label="Line 1 description"]', 'Work')
        ->type('[aria-label="Line 1 rate"]', '1000')
        ->assertSeeIn('.phone-bar', $button);

    expect($page->script(<<<'JS'
        (() => {
            const bar = document.querySelector('.phone-bar');
            const total = bar.querySelector('.num');
            return bar.offsetHeight < 80 && total.scrollWidth <= total.clientWidth && total.textContent.includes('1,');
        })()
    JS))->toBeTrue();
})->with([['/invoices/create', 'Review email'], ['/estimates/create', 'Review email']]);

it('keeps Send in view in the email window on a short phone screen', function () {
    $draft = sentInvoice($this->teamId, 'draft');

    $page = visit("/invoices/{$draft->id}?send=1")->on()->mobile()->resize(390, 560)
        ->assertSee('Email this invoice');

    // Button is inside the window and nothing covers it, both before scrolling and at the end
    $sendIsOnTop = <<<'JS'
        ((end) => {
            const box = document.querySelector('[role=dialog]');
            box.scrollTop = end ? box.scrollHeight : 0;
            const button = box.querySelector('button[type=submit]');
            const r = button.getBoundingClientRect(), b = box.getBoundingClientRect();
            return box.scrollHeight > box.clientHeight && r.top >= b.top && r.bottom <= b.bottom
                && button.contains(document.elementFromPoint(r.x + r.width / 2, r.y + r.height / 2));
        })
        JS;

    expect($page->script("{$sendIsOnTop}(false)"))->toBeTrue()
        ->and($page->script("{$sendIsOnTop}(true)"))->toBeTrue();
});

it('emails an estimate straight from the editor', function (string $device) {
    Mail::fake();
    $page = $device === 'mobile' ? visit('/estimates/create')->on()->mobile() : visit('/estimates/create')->on()->desktop();
    $page->click('Choose a client')
        ->type('[aria-label="Search clients"]', 'Maple')
        ->click('[role=option]:has-text("Maple & Co.")')
        ->type('[aria-label="Line 1 description"]', 'New website')
        ->type('[aria-label="Line 1 rate"]', '1000')
        ->screenshot(false, "fix-estimate-editor-{$device}")
        ->click($device === 'mobile' ? 'Review email' : 'Save & review email')
        ->assertSee('Email this estimate')
        ->assertValue('#sd-to', 'billing2@example.com')
        ->assertDontSee('saved.') // it would cover Send on a phone
        ->screenshot(false, "fix-estimate-email-{$device}")
        ->click('[role=dialog] button[type=submit]')
        ->assertSee('queued for billing2@example.com')
        ->assertNoJavaScriptErrors();
    Mail::assertQueued(DocumentMail::class, 1);
})->with(['desktop', 'mobile']);
