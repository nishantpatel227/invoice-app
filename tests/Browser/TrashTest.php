<?php

use App\Models\Invoice;
use App\Models\User;
use Database\Seeders\DemoSeeder;

beforeEach(function () {
    $this->seed(DemoSeeder::class);
    $this->user = User::where('email', 'demo@invoflow.test')->first();
    $this->actingAs($this->user);
});

it('empties the trash', function () {
    $trashed = Invoice::onlyTrashed()->where('team_id', $this->user->current_team_id)->pluck('id');
    expect($trashed)->not->toBeEmpty();

    visit('/trash')
        ->click('Empty invoices')
        ->assertSee('for good?')
        ->click('Delete for good')
        ->assertSee('deleted for good')
        ->assertNoJavaScriptErrors();

    expect(Invoice::withTrashed()->whereIn('id', $trashed)->exists())->toBeFalse();
});
