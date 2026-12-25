<?php

use App\Models\Invoice;
use App\Models\User;
use App\Support\InvoicePdf;

// One status style (#130): the PDF uses the app's status names and colours, and no "#" before invoice numbers

it('names statuses in the PDF as the app does, without a # before the number', function (string $status, string $label) {
    $owner = User::factory()->create();
    $invoice = Invoice::factory()->create(['user_id' => $owner->id, 'status' => $status, 'total' => 100, 'currency' => 'CAD', 'invoice_number' => 'INV-00041']);

    $dom = InvoicePdf::make($invoice->fresh())->getDomPDF()->getDom();
    $text = preg_replace('/\s+/', ' ', $dom->textContent);

    expect($text)->toContain('INV-00041')->not->toContain('#INV-00041')
        ->and(strtolower($text))->toContain(strtolower($label));
})->with([
    'viewed' => ['viewed', 'Viewed'],
    'paid' => ['paid', 'Paid'],
    'partly paid' => ['partial', 'Partly paid'],
]);

it('gives the PDF pills the app’s day status colours', function () {
    $styles = file_get_contents(resource_path('views/partials/print-styles.blade.php'));
    $app = file_get_contents(resource_path('css/app.css'));

    foreach (['#d3f5de', '#14613a', '#e3eef2', '#1c5468', '#fff3d6', '#8a4b08', '#e4e8f1'] as $hex) {
        expect($styles)->toContain($hex)->and($app)->toContain($hex);
    }
});
