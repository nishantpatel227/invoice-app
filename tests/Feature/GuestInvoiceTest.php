<?php

use App\Models\Invoice;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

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
        ->expectsTable(['Day', 'Guest PDFs'], [['2026-12-08', 2], ['2026-12-09', 1]])
        ->expectsOutput('Total guest PDFs: 3')
        ->assertSuccessful();
});
