<?php

use App\Models\Estimate;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Product;
use App\Models\RecurringProfile;
use App\Models\User;
use App\Services\RecurringRunner;
use Database\Seeders\DatabaseSeeder;

it('seeds the demo account', function () {
    $this->seed(DatabaseSeeder::class);

    $demo = User::where('email', 'demo@invoflow.test')->firstOrFail();
    $team = $demo->currentTeam;

    expect($team->invoices()->count())->toBeGreaterThan(5)
        ->and($team->estimates()->count())->toBeGreaterThan(0)
        ->and($team->products()->count())->toBe(6)
        ->and($team->recurringProfiles()->count())->toBe(1)
        ->and($team->payments()->count())->toBeGreaterThan(0)
        ->and(User::where('email', 'sam@invoflow.test')->first()->teamRole($team))->toBe('accountant');

    // Every paid invoice is covered by its payments
    $team->invoices()->where('status', 'paid')->get()
        ->each(fn (Invoice $i) => expect(round($i->payments()->sum('amount'), 2))->toEqual(round($i->total, 2)));

    $this->actingAs($demo)->get('/dashboard')->assertOk();
});

it('can seed twice', function () {
    $this->seed(DatabaseSeeder::class);
    $this->seed(DatabaseSeeder::class);

    expect(User::where('email', 'demo@invoflow.test')->count())->toBe(1);
});

it('makes products, payments and recurring profiles', function () {
    $product = Product::factory()->create();
    expect($product->team)->not->toBeNull();

    $payment = Payment::factory()->create(['amount' => 10]);
    expect($payment->invoice->fresh()->amount_paid)->toEqual(10.0);

    $profile = RecurringProfile::factory()->due()->create();
    $invoice = app(RecurringRunner::class)->run($profile);
    expect($invoice)->toBeInstanceOf(Invoice::class)
        ->and($invoice->client_id)->toBe($profile->client_id)
        ->and($invoice->total)->toEqual(1695.0); // 1,500 + 13% HST

    expect(Estimate::factory()->create()->type)->toBe('estimate');
});
