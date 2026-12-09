<?php

use App\Support\InvoiceTotals;

// The same cases run through resources/js/lib/totals.ts in Vitest, so the live preview and the saved invoice agree.
$fixture = json_decode(file_get_contents(__DIR__.'/../fixtures/totals.json'), true);

it('uses the tax codes from config', function () use ($fixture) {
    expect($fixture['taxCodes'])->toEqual(config('taxes.codes'));
});

it('adds up an invoice', function (array $case) {
    $r = InvoiceTotals::calculate($case['items'], $case['discount'], $case['shipping'], $case['taxPercent'], $case['taxName'], $case['discountType'] ?? 'percent');

    expect([
        'subtotal' => $r['subtotal'],
        'discount' => $r['discount'],
        'taxes' => array_map(fn ($t) => ['label' => $t['label'], 'amount' => $t['amount']], $r['taxes']),
        'taxTotal' => $r['tax_total'],
        'shipping' => $r['shipping'],
        'total' => $r['total'],
        'lines' => $r['lines'],
    ])->toEqual($case['expected']);
})->with(collect($fixture['cases'])->mapWithKeys(fn ($c) => [$c['name'] => [$c]])->all());
