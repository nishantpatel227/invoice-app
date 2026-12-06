<?php

use App\Models\Client;
use App\Models\Estimate;
use App\Models\Invoice;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

// v0.9 user journey: custom tax rate, billing without a saved client, duplicating

function journeyPayload(array $overrides = []): array
{
    return array_merge([
        'invoice_number' => 'INV-00001',
        'date' => '2026-12-01',
        'due_date' => '2026-12-31',
        'discount' => 0,
        'shipping' => 0,
        'status' => 'draft',
        'items' => [['description' => 'Design work', 'quantity' => 2, 'rate' => 100, 'tax_code' => 'none']],
    ], $overrides);
}

// ---- Custom tax rate ----

it('saves an invoice with a custom tax rate and name', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->post(route('invoices.store'), journeyPayload([
        'to_name' => 'Acme GmbH',
        'tax_percent' => 19,
        'tax_name' => 'MwSt',
        'items' => [
            ['description' => 'Design', 'quantity' => 2, 'rate' => 100, 'tax_code' => 'custom'],
            ['description' => 'Expenses', 'quantity' => 1, 'rate' => 50, 'tax_code' => 'none'],
        ],
    ]))->assertSessionHasNoErrors();

    $invoice = Invoice::firstOrFail();
    expect($invoice->tax_percent)->toBe(19.0)
        ->and($invoice->tax_name)->toBe('MwSt')
        ->and($invoice->tax_total)->toBe(38.0)
        ->and($invoice->total)->toBe(288.0)
        ->and($invoice->tax_breakdown[0]['label'])->toBe('MwSt 19%');
});

it('needs a rate when a line uses the custom tax', function () {
    $this->actingAs(User::factory()->create())->post(route('invoices.store'), journeyPayload([
        'to_name' => 'Acme',
        'tax_percent' => 0,
        'items' => [['description' => 'Design', 'quantity' => 1, 'rate' => 100, 'tax_code' => 'custom']],
    ]))->assertSessionHasErrors('tax_percent');
});

it('drops the custom rate when no line uses it', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->post(route('invoices.store'), journeyPayload([
        'to_name' => 'Acme', 'tax_percent' => 20, 'tax_name' => 'VAT',
        'items' => [['description' => 'Design', 'quantity' => 1, 'rate' => 100, 'tax_code' => 'gst']],
    ]))->assertSessionHasNoErrors();

    expect(Invoice::firstOrFail())->tax_percent->toBe(0.0)->tax_name->toBeNull()->total->toBe(105.0);
});

it('keeps a default custom tax in business settings and offers it to the editor', function () {
    $user = User::factory()->create();
    $team = $user->currentTeam;

    $this->actingAs($user)->put(route('business.update'), [
        'name' => 'Studio', 'default_currency' => 'EUR', 'default_terms_days' => 14, 'invoice_prefix' => 'INV-', 'estimate_prefix' => 'EST-',
        'number_padding' => 5, 'default_tax_code' => 'custom', 'custom_tax_name' => 'VAT', 'custom_tax_rate' => 21,
    ])->assertSessionHasNoErrors();

    expect($team->fresh())->custom_tax_name->toBe('VAT')->custom_tax_rate->toBe(21.0);
    $this->get(route('invoices.create'))->assertInertia(fn ($page) => $page
        ->where('defaults.tax_code', 'custom')->where('defaults.tax_name', 'VAT')->where('defaults.tax_percent', 21));
});

it('needs the rate when the default tax is custom', function () {
    $this->actingAs(User::factory()->create())->put(route('business.update'), [
        'name' => 'Studio', 'default_currency' => 'EUR', 'default_terms_days' => 14, 'invoice_prefix' => 'INV-', 'estimate_prefix' => 'EST-',
        'number_padding' => 5, 'default_tax_code' => 'custom',
    ])->assertSessionHasErrors('custom_tax_rate');
});

// ---- Bill to without a saved client ----

it('saves an invoice billed to a typed name, email and address', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->post(route('invoices.store'), journeyPayload([
        'to_name' => 'Jordan Lee', 'to_email' => 'jordan@example.com', 'to_address' => "12 Elm St\nToronto ON",
    ]))->assertSessionHasNoErrors();

    $invoice = Invoice::firstOrFail();
    expect($invoice->client_id)->toBeNull()
        ->and($invoice->billToName())->toBe('Jordan Lee')
        ->and($invoice->billToEmail())->toBe('jordan@example.com')
        ->and($invoice->billTo()['lines'])->toBe(['12 Elm St', 'Toronto ON']);

    $this->get(route('invoices.index'))->assertOk();
    $this->get(route('invoices.show', $invoice))->assertOk()
        ->assertInertia(fn ($page) => $page->where('emailDefaults.to', 'jordan@example.com'));
    $this->get(route('invoices.download', $invoice))->assertOk();
    $this->get(route('dashboard'))->assertOk();
    $this->getJson(route('search', ['q' => 'Jordan']))->assertOk()->assertJsonFragment(['client' => 'Jordan Lee']);
});

it('needs a client or a typed name', function () {
    $this->actingAs(User::factory()->create())
        ->post(route('invoices.store'), journeyPayload())
        ->assertSessionHasErrors('client_id');
});

it('clears the typed name when a saved client is chosen', function () {
    $user = User::factory()->create();
    $client = Client::factory()->create(['user_id' => $user->id, 'team_id' => $user->current_team_id]);
    $this->actingAs($user)->post(route('invoices.store'), journeyPayload(['to_name' => 'Jordan Lee']));
    $invoice = Invoice::firstOrFail();

    $this->put(route('invoices.update', $invoice), journeyPayload(['client_id' => $client->id, 'to_name' => 'Jordan Lee']))
        ->assertSessionHasNoErrors();

    expect($invoice->fresh())->client_id->toBe($client->id)->to_name->toBeNull();
});

it('does not make a client-less invoice recurring', function () {
    $user = User::factory()->create();
    $this->actingAs($user)->post(route('invoices.store'), journeyPayload(['to_name' => 'Jordan Lee']));

    $this->post(route('recurring.store', Invoice::firstOrFail()), ['frequency' => 'month', 'next_run_on' => today()->addMonth()->toDateString()]);

    expect(Invoice::firstOrFail()->recurring_profile_id)->toBeNull();
});

// ---- Duplicate ----

it('duplicates an invoice as a new draft dated today', function () {
    $user = User::factory()->create();
    $client = Client::factory()->create(['user_id' => $user->id, 'team_id' => $user->current_team_id]);
    $this->actingAs($user)->post(route('invoices.store'), journeyPayload([
        'client_id' => $client->id, 'status' => 'sent', 'po_number' => 'PO-9', 'notes' => 'Thanks!',
        'items' => [
            ['description' => 'Design', 'quantity' => 2, 'rate' => 100, 'tax_code' => 'hst13'],
            ['description' => 'Hosting', 'quantity' => 1, 'rate' => 20, 'tax_code' => 'none'],
        ],
    ]));
    $original = Invoice::firstOrFail();

    $response = $this->post(route('invoices.duplicate', $original));

    $copy = Invoice::whereKeyNot($original->id)->firstOrFail();
    $response->assertRedirect(route('invoices.edit', $copy));
    expect($copy)
        ->status->toBe('draft')
        ->invoice_number->toBe('INV-00002')
        ->client_id->toBe($client->id)
        ->notes->toBe('Thanks!')
        ->total->toBe($original->total)
        ->and($copy->date->toDateString())->toBe(today()->toDateString())
        ->and($copy->due_date->toDateString())->toBe(today()->addDays(30)->toDateString())
        ->and($copy->items()->pluck('description')->all())->toBe(['Design', 'Hosting']);
});

it('duplicates an estimate', function () {
    $user = User::factory()->create();
    $this->actingAs($user)->post(route('estimates.store'), journeyPayload([
        'invoice_number' => 'EST-00001', 'due_date' => null, 'valid_until' => '2026-12-31', 'to_name' => 'Jordan Lee',
    ]))->assertSessionHasNoErrors();

    $this->post(route('estimates.duplicate', Estimate::firstOrFail()))->assertRedirect();

    expect(Estimate::count())->toBe(2)
        ->and(Estimate::latest('id')->first())->to_name->toBe('Jordan Lee')->status->toBe('draft');
});

it('does not let a viewer duplicate', function () {
    $owner = User::factory()->create();
    $viewer = User::factory()->create();
    $owner->currentTeam->users()->attach($viewer, ['role' => 'viewer']);
    $viewer->switchTeam($owner->currentTeam);
    $this->actingAs($owner)->post(route('invoices.store'), journeyPayload(['to_name' => 'Jordan Lee']));

    $this->actingAs($viewer)->post(route('invoices.duplicate', Invoice::firstOrFail()))->assertForbidden();
    expect(Invoice::count())->toBe(1);
});

// ---- First sign-in setup ----

it('sends new sign-ups to the setup page', function () {
    $this->post('/register', [
        'name' => 'Pat New', 'email' => 'pat@example.com', 'password' => 'a-Strong-pass-123!', 'password_confirmation' => 'a-Strong-pass-123!',
    ])->assertRedirect(route('setup'));

    $this->get(route('setup'))->assertOk()->assertInertia(fn ($page) => $page->component('Setup'));
});

it('saves the business from setup and opens the first invoice', function () {
    Storage::fake('public');
    $user = User::factory()->create();
    $user->currentTeam->forceFill(['setup_completed_at' => null])->save();

    $this->actingAs($user)->post(route('setup.store'), [
        'name' => 'Pat Studio', 'province' => 'BC',
        'logo' => UploadedFile::fake()->image('logo.png', 200, 80),
    ])->assertRedirect(route('invoices.create'));

    $team = $user->currentTeam->fresh();
    expect($team)->name->toBe('Pat Studio')->province->toBe('BC')->country->toBe('Canada')
        ->and($team->setup_completed_at)->not->toBeNull()
        ->and($team->logo_path)->not->toBeNull();
    $this->get(route('setup'))->assertRedirect(route('dashboard'));
});

it('sets a custom tax and currency for businesses outside Canada', function () {
    $user = User::factory()->create();
    $user->currentTeam->forceFill(['setup_completed_at' => null])->save();

    $this->actingAs($user)->post(route('setup.store'), [
        'name' => 'Pat Ltd', 'outside_canada' => true, 'country' => 'United Kingdom', 'currency' => 'gbp', 'tax_name' => 'VAT', 'tax_rate' => 20,
    ])->assertRedirect(route('invoices.create'));

    expect($user->currentTeam->fresh())
        ->country->toBe('United Kingdom')->province->toBeNull()->default_currency->toBe('GBP')
        ->default_tax_code->toBe('custom')->custom_tax_name->toBe('VAT')->custom_tax_rate->toBe(20.0);
});

it('needs a province unless the business is outside Canada', function () {
    $user = User::factory()->create();
    $this->actingAs($user)->post(route('setup.store'), ['name' => 'Pat'])->assertSessionHasErrors('province');
});

it('lets people skip setup', function () {
    $user = User::factory()->create();
    $user->currentTeam->forceFill(['setup_completed_at' => null])->save();

    $this->actingAs($user)->post(route('setup.skip'))->assertRedirect(route('dashboard'));
    expect($user->currentTeam->fresh()->setup_completed_at)->not->toBeNull();
});

it('keeps people who can’t manage the team out of setup', function () {
    $owner = User::factory()->create();
    $owner->currentTeam->forceFill(['setup_completed_at' => null])->save();
    $member = User::factory()->create();
    $owner->currentTeam->users()->attach($member, ['role' => 'accountant']);
    $member->switchTeam($owner->currentTeam);

    $this->actingAs($member)->get(route('setup'))->assertRedirect(route('dashboard'));
    $this->post(route('setup.store'), ['name' => 'Hijack', 'province' => 'ON'])->assertForbidden();
});
