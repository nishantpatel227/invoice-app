<?php

use App\Models\Invoice;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\View;

function guestInvoicePayload(): array
{
    return [
        'from_name' => 'Guest Studio',
        'to_name' => 'Sample Customer',
        'invoice_number' => 'INV-001',
        'date' => '2026-12-07',
        'currency' => 'CAD',
        'items' => [
            ['description' => 'Consulting', 'quantity' => 2, 'rate' => 125, 'tax_code' => 'hst13'],
        ],
    ];
}

it('shows the invoice generator on the home page without an account', function () {
    $this->get('/')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('Welcome')->has('taxCodes.hst13'));
});

it('sends the old generator address to the home page', function () {
    $this->get('/free-invoice-generator')->assertMovedPermanently()->assertRedirect('/');
});

it('sends signed-in users from the home page to their dashboard', function () {
    $this->actingAs(User::factory()->create())->get('/')->assertRedirect(route('dashboard'));
});

it('downloads a guest PDF without saving an invoice', function () {
    $pdf = $this->post(route('guest-invoice.download'), [
        ...guestInvoicePayload(),
        'logo' => UploadedFile::fake()->image('logo.png', 80, 80),
        'total' => 1,
    ]);

    $pdf->assertOk()->assertHeader('Content-Type', 'application/pdf')->assertDownload('invoice-INV-001.pdf');
    expect($pdf->getContent())->toStartWith('%PDF-')
        ->and($pdf->headers->getCacheControlDirective('no-store'))->toBeTrue();
    expect(Invoice::query()->exists())->toBeFalse();
    $this->assertDatabaseCount('invoice_items', 0);
});

it('names the quantity column on the guest PDF', function () {
    $printed = null;
    View::composer('invoices.print', function ($view) use (&$printed) {
        $printed ??= $view->getData();
    });

    $this->post(route('guest-invoice.download'), [...guestInvoicePayload(), 'quantity_label' => 'days'])->assertOk();
    expect(view('invoices.print', $printed)->render())->toContain('>Days</th>');

    $this->post(route('guest-invoice.download'), [...guestInvoicePayload(), 'quantity_label' => 'weeks'])->assertSessionHasErrors('quantity_label');
});

it('prints terms, PO number, ship to, an amount discount and the balance due on the guest PDF', function () {
    $printed = null;
    View::composer('invoices.print', function ($view) use (&$printed) {
        $printed ??= $view->getData();
    });

    $this->post(route('guest-invoice.download'), [
        ...guestInvoicePayload(),
        'payment_terms' => 'Net 15',
        'due_date' => '2026-12-22',
        'po_number' => 'PO-7788',
        'ship_to' => "Warehouse 4\n12 Dock Road",
        'discount_type' => 'amount',
        'discount' => 50,
        'amount_paid' => 100,
    ])->assertOk();

    // 250 − 50 = 200, plus 13% HST = 226; 100 paid leaves 126.
    expect($printed['invoice']->total)->toBe(226.0)
        ->and($printed['invoice']->balance)->toBe(126.0);

    $html = view('invoices.print', $printed)->render();
    expect($html)
        ->toContain('Net 15')
        ->toContain('PO-7788')
        ->toContain('Ship to')
        ->toContain('Warehouse 4')
        ->toContain('12 Dock Road')
        ->toContain('-$50.00')
        ->toContain('Amount paid')
        ->toContain('Balance due')
        ->toContain('$126.00')
        ->not->toContain('(50%)');
});

it('validates the extra guest fields', function () {
    $this->postJson(route('guest-invoice.download'), [
        ...guestInvoicePayload(),
        'discount_type' => 'fixed',
        'discount' => 150,
        'po_number' => str_repeat('x', 61),
        'ship_to' => str_repeat('x', 256),
        'payment_terms' => str_repeat('x', 61),
    ])->assertUnprocessable()->assertJsonValidationErrors(['discount_type', 'discount', 'po_number', 'ship_to', 'payment_terms']);

    // An amount discount may be more than 100; the totals stop it at the subtotal.
    $this->post(route('guest-invoice.download'), [...guestInvoicePayload(), 'discount_type' => 'amount', 'discount' => 150])->assertOk();

    $this->postJson(route('guest-invoice.download'), [...guestInvoicePayload(), 'amount_paid' => 283])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['amount_paid']);
});

it('rejects unsupported invoice data before generating a PDF', function () {
    $this->postJson(route('guest-invoice.download'), [
        ...guestInvoicePayload(),
        'items' => [['description' => 'Work', 'quantity' => -1, 'rate' => 125, 'tax_code' => 'invalid']],
    ])->assertUnprocessable()->assertJsonValidationErrors(['items.0.quantity', 'items.0.tax_code']);
});

it('limits guest PDF requests', function () {
    for ($attempt = 0; $attempt < 8; $attempt++) {
        $this->postJson(route('guest-invoice.download'), [])->assertUnprocessable();
    }

    $this->postJson(route('guest-invoice.download'), [])->assertTooManyRequests();
});

it('counts guest PDFs per day without storing anything about the visitor', function () {
    $this->travelTo('2026-12-08 10:00');
    $this->post(route('guest-invoice.download'), guestInvoicePayload())->assertOk();
    $this->post(route('guest-invoice.download'), guestInvoicePayload())->assertOk();
    $this->postJson(route('guest-invoice.download'), [])->assertUnprocessable();

    $this->assertDatabaseCount('daily_counts', 1);
    $this->assertDatabaseHas('daily_counts', ['day' => '2026-12-08', 'metric' => 'guest_pdf', 'count' => 2]);
    expect(array_keys((array) DB::table('daily_counts')->first()))->toEqualCanonicalizing(['day', 'metric', 'count']);

    $this->travelTo('2026-12-09 10:00');
    $this->post(route('guest-invoice.download'), guestInvoicePayload())->assertOk();

    $this->artisan('stats:daily', ['--days' => 2])
        ->expectsTable(['Day', 'Guest PDFs', 'Sign-ups from guest invoices'], [['2026-12-08', 2, 0], ['2026-12-09', 1, 0]])
        ->expectsOutput('Total guest PDFs: 3')
        ->assertSuccessful();
});

it('calls the tax number GST/HST on CAD invoices and "Tax no." on others', function (string $currency, string $label, string $other) {
    $printed = null;
    View::composer('invoices.print', function ($view) use (&$printed) {
        $printed ??= $view->getData();
    });

    $this->post(route('guest-invoice.download'), [
        ...guestInvoicePayload(),
        'currency' => $currency,
        'tax_number' => '123456789',
        'items' => [['description' => 'Consulting', 'quantity' => 1, 'rate' => 100, 'tax_code' => 'none']],
    ])->assertOk();

    expect(view('invoices.print', $printed)->render())
        ->toContain("{$label} 123456789")
        ->not->toContain("{$other} 123456789");
})->with([
    'CAD' => ['CAD', 'GST/HST', 'Tax no.'],
    'USD' => ['USD', 'Tax no.', 'GST/HST'],
]);
