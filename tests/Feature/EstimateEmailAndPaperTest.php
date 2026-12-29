<?php

use App\Models\Client;
use App\Models\Estimate;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\View;

uses(RefreshDatabase::class);

/** The text of the PDF a visitor downloads, without tags. */
function guestPaper(array $extra): string
{
    $html = '';
    View::composer('invoices.print', function ($view) use (&$html) {
        static $busy = false;
        if ($busy) {
            return;
        }
        $busy = true;
        $html = view('invoices.print', $view->getData())->render();
        $busy = false;
    });
    test()->post(route('guest-invoice.download'), [
        'from_name' => 'Guest Studio', 'to_name' => 'Client', 'invoice_number' => 'INV-1', 'date' => '2026-12-01', 'currency' => 'CAD',
        'items' => [['description' => 'Work', 'quantity' => 1, 'rate' => 100, 'tax_code' => 'none']], ...$extra,
    ])->assertOk();

    return preg_replace('/\s+/', ' ', strip_tags(preg_replace('/<style.*?<\/style>/s', '', $html)));
}

it('saves an estimate as a draft and opens its email, without sending', function () {
    Mail::fake();
    $user = User::factory()->create();
    $client = Client::factory()->create(['user_id' => $user->id, 'team_id' => $user->current_team_id]);
    $data = [
        'client_id' => $client->id, 'from_name' => 'Studio', 'invoice_number' => 'EST-1', 'date' => '2026-12-01', 'status' => 'draft', 'currency' => 'CAD',
        'items' => [['description' => 'Work', 'quantity' => 1, 'rate' => 100, 'tax_code' => 'none']], 'compose_email' => true,
    ];

    $response = $this->actingAs($user)->post(route('estimates.store'), $data)->assertSessionHasNoErrors();
    $estimate = Estimate::sole();
    $response->assertInertiaFlash('composeEstimate', $estimate->id);
    $this->put(route('estimates.update', $estimate), $data)->assertInertiaFlash('composeEstimate', $estimate->id);
    expect($estimate->refresh())->status->toBe('draft')->sent_at->toBeNull();
    Mail::assertNothingQueued();
});

it('leaves empty terms and due dates out of the PDF', function () {
    expect(guestPaper([]))->toContain('Issued')->not->toContain('Terms')->not->toContain('Due ')->not->toContain('—');
});

it('prints the due date, terms and PO number that are filled in', function (array $extra, array $sees) {
    $paper = guestPaper($extra);
    foreach ($sees as $text) {
        expect($paper)->toContain($text);
    }
    expect($paper)->not->toContain('—');
})->with([
    'due date only' => [['due_date' => '2026-12-31'], ['Due Dec 31, 2026']],
    'terms only' => [['payment_terms' => 'Net 30'], ['Terms Net 30']],
    'all three' => [['due_date' => '2026-12-31', 'payment_terms' => 'Net 30', 'po_number' => 'PO-7'], ['Due Dec 31, 2026', 'Terms Net 30', 'PO number PO-7']],
]);
