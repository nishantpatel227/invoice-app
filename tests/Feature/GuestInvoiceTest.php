<?php

use App\Models\Invoice;
use Illuminate\Http\UploadedFile;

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

it('opens the invoice generator without an account', function () {
    $this->get(route('guest-invoice.show'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('GuestInvoice')->has('taxCodes.hst13'));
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
