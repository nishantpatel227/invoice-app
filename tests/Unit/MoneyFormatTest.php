<?php

use App\Support\Money;

// One money format (#133): emails and PDFs write amounts exactly as the app does (money.ts formatMoney, tested
// against the same cases in resources/js/lib/__tests__/money.test.ts)

$fixture = json_decode(file_get_contents(__DIR__.'/../fixtures/money.json'), true);

it('writes money as the app does', function (float|int $amount, ?string $currency, string $text) {
    expect(Money::format($amount, $currency))->toBe($text);
})->with(collect($fixture['cases'])->mapWithKeys(fn ($c) => [($c['currency'] ?? 'null').' '.$c['amount'] => [$c['amount'], $c['currency'], $c['text']]])->all());

it('adds the currency code only where a bare $ leaves it unclear, never twice', function () {
    expect(Money::withCode(500, 'CAD'))->toBe('$500.00 CAD')
        ->and(Money::withCode(100, 'USD'))->toBe('US$100.00')
        ->and(Money::withCode(80, 'EUR'))->toBe('€80.00')
        ->and(Money::withCode(-5, 'CAD'))->toBe('-$5.00 CAD');
});
