<?php

use App\Models\Invoice;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

function guestEntry(array $form = [], string $invoiceTax = 'hst13'): array
{
    return [
        'id' => fake()->uuid(),
        'updatedAt' => '2026-12-08T10:00:00Z',
        'invoiceTax' => $invoiceTax,
        'form' => [
            'from_name' => 'Guest Studio',
            'from_address' => "1 Main St\nToronto",
            'tax_number' => '',
            'to_name' => 'Sample Customer',
            'to_address' => '',
            'ship_to' => '',
            'invoice_number' => 'INV-001',
            'po_number' => '',
            'date' => '2026-12-07',
            'payment_terms' => 'Net 30',
            'due_date' => '2027-01-06',
            'currency' => 'CAD',
            'discount' => 0,
            'discount_type' => 'percent',
            'amount_paid' => 0,
            'shipping' => 0,
            'tax_percent' => 0,
            'tax_name' => '',
            'notes' => '',
            'terms' => 'E-transfer to pay@example.com',
            'items' => [
                ['description' => 'Consulting', 'quantity' => 2, 'rate' => 125, 'tax_code' => null],
                ['description' => '', 'quantity' => 1, 'rate' => '', 'tax_code' => null],
            ],
            ...$form,
        ],
    ];
}

function importGuest(array $entries, array $extra = [])
{
    return test()->post(route('guest-invoices.import'), ['invoices' => json_encode($entries), ...$extra]);
}

it('saves the browser invoices to the account as drafts', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    importGuest([
        guestEntry(['invoice_number' => 'INV-002', 'to_name' => 'Second Client', 'discount_type' => 'amount', 'discount' => 50, 'amount_paid' => 100, 'po_number' => 'PO-9', 'ship_to' => 'Dock 4', 'currency' => 'USD']),
        guestEntry(),
    ])->assertRedirect(route('invoices.index'))->assertInertiaFlash('toast.message', 'Saved 2 invoices from this browser as drafts.');

    $first = Invoice::where('invoice_number', 'INV-001')->firstOrFail();
    expect($first->team_id)->toBe($user->current_team_id)
        ->and($first->status)->toBe('draft')
        ->and($first->to_name)->toBe('Sample Customer')
        ->and($first->payment_terms)->toBe('Net 30')
        ->and($first->terms)->toBe('E-transfer to pay@example.com')
        ->and($first->items)->toHaveCount(1) // the blank line is dropped
        ->and($first->items->first()->tax_code)->toBe('hst13')
        ->and($first->total)->toBe(282.5);

    $second = Invoice::where('invoice_number', 'INV-002')->firstOrFail();
    expect($second->discount_type)->toBe('amount')
        ->and($second->total)->toBe(226.0) // (250 − 50) + 13% HST
        ->and($second->amount_paid)->toBe(100.0)
        ->and($second->balance)->toBe(126.0)
        ->and($second->status)->toBe('sent') // partly paid
        ->and($second->currency)->toBe('USD')
        ->and($second->po_number)->toBe('PO-9')
        ->and($second->ship_to)->toBe('Dock 4')
        ->and($second->payments()->first()->paid_at->toDateString())->toBe('2026-12-07');
    expect($first->id)->toBeLessThan($second->id); // oldest first, like the browser's list
});

it('saves an invoice whose discount and shipping boxes were left empty', function () {
    $user = User::factory()->create();

    $this->actingAs($user);
    importGuest([guestEntry(['discount' => '', 'shipping' => ''])])->assertRedirect(route('invoices.index'));

    $invoice = Invoice::where('team_id', $user->current_team_id)->sole();
    expect((float) $invoice->discount)->toBe(0.0)->and((float) $invoice->shipping)->toBe(0.0)->and((float) $invoice->total)->toBe(282.5);
});

it('renumbers an invoice whose number the account already uses', function () {
    $user = User::factory()->create();
    Invoice::factory()->create(['team_id' => $user->current_team_id, 'user_id' => $user->id, 'invoice_number' => 'INV-001']);

    $this->actingAs($user);
    importGuest([guestEntry(), guestEntry(['invoice_number' => ''])])->assertRedirect();

    expect(Invoice::where('team_id', $user->current_team_id)->pluck('invoice_number')->sort()->values()->all())
        ->toBe(['INV-00002', 'INV-00003', 'INV-001']); // INV-001 already counts as number 1
});

it('skips empty invoices and keeps the logo when the team has none', function () {
    Storage::fake('public');
    $user = User::factory()->create();
    $this->actingAs($user);

    importGuest(
        [guestEntry(), guestEntry(['to_name' => '', 'items' => [['description' => '', 'quantity' => 1, 'rate' => '', 'tax_code' => null]]])],
        ['logo' => UploadedFile::fake()->image('logo.png', 80, 80)],
    )->assertInertiaFlash('toast.message', 'Saved 1 invoice from this browser as a draft.');

    expect(Invoice::count())->toBe(1);
    Storage::disk('public')->assertExists($user->currentTeam->fresh()->logo_path);
});

it('saves nothing when one invoice is not valid', function () {
    $this->actingAs(User::factory()->create());

    importGuest([guestEntry(), guestEntry(['invoice_number' => 'BAD-1', 'currency' => 'dollars'])])
        ->assertSessionHasErrors(['invoices' => 'BAD-1: The currency field format is invalid. Nothing was saved.']);
    importGuest([guestEntry()], ['invoices' => 'not json'])->assertSessionHasErrors('invoices');
    importGuest(array_fill(0, 51, guestEntry()))->assertSessionHasErrors('invoices');

    expect(Invoice::count())->toBe(0);
});

it('refuses an invoice too big to store, with a message the prompt shows', function () {
    $this->actingAs(User::factory()->create());

    // 100,000 × 1,000,000 passes the generator's line limits but not the money columns
    importGuest([guestEntry(), guestEntry(['invoice_number' => 'BIG-1', 'items' => [['description' => 'Huge', 'quantity' => 100000, 'rate' => 1000000, 'tax_code' => 'none']]])])
        ->assertSessionHasErrors(['invoices' => 'BIG-1: An invoice can total at most 99,999,999.99. Check the quantities and rates. Nothing was saved.']);

    expect(Invoice::count())->toBe(0);
});

it('needs a signed-in user who can add invoices', function () {
    importGuest([guestEntry()])->assertRedirect(route('login'));
    expect(Invoice::count())->toBe(0);
});

it('counts a new account that saved guest invoices, once', function () {
    $this->travelTo('2026-12-08 10:00');
    $this->actingAs(User::factory()->create());

    importGuest([guestEntry()]);
    importGuest([guestEntry(['invoice_number' => 'INV-005'])]);

    $this->assertDatabaseHas('daily_counts', ['day' => '2026-12-08', 'metric' => 'guest_signup', 'count' => 1]);

    $old = User::factory()->create(['created_at' => now()->subWeek()]);
    $this->actingAs($old);
    importGuest([guestEntry()]);
    expect(DB::table('daily_counts')->where('metric', 'guest_signup')->value('count'))->toBe(1);
});
