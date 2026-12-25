<?php

use App\Models\Client;
use App\Models\Invoice;
use App\Models\User;
use App\Support\ClientStatement;
use App\Support\InvoicePdf;

// The tax number's name on the statement and invoice PDFs follows the business's country (#112)

function pdfText($pdf): string
{
    return $pdf->getDomPDF()->getDom()->textContent;
}

it('labels the tax number by the business’s country on statements and invoices', function (?string $country, string $label, string $other) {
    $owner = User::factory()->create();
    $team = $owner->currentTeam;
    $team->update(['country' => $country, 'tax_number' => '123456789']);
    $client = Client::factory()->create(['user_id' => $owner->id, 'team_id' => $team->id, 'currency' => 'CAD', 'name' => 'Acme']);
    $invoice = Invoice::factory()->create(['user_id' => $owner->id, 'client_id' => $client->id, 'status' => 'sent', 'total' => 100, 'currency' => 'CAD']);

    expect($team->fresh()->businessProfile()['tax_label'])->toBe($label);

    foreach ([ClientStatement::pdf($client->fresh()), InvoicePdf::make($invoice->fresh())] as $pdf) {
        expect(pdfText($pdf))->toContain("{$label} 123456789")->not->toContain("{$other} 123456789");
    }
})->with([
    'Canada' => ['Canada', 'GST/HST', 'Tax no.'],
    'no country' => [null, 'GST/HST', 'Tax no.'],
    'United States' => ['United States', 'Tax no.', 'GST/HST'],
]);
