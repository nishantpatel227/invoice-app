<?php

use App\Support\Money;

it('formats money for emails and PDFs', function (mixed $amount, ?string $currency, string $shown) {
    expect(Money::format($amount, $currency))->toBe($shown);
})->with([
    [1234.5, 'CAD', '$1,234.50'],
    ['99.999', 'cad', '$100.00'],
    [0, null, '$0.00'],
    [null, 'USD', 'US$0.00'],
    [12, 'EUR', '€12.00'],
    [12, 'GBP', '£12.00'],
    [1500, 'JPY', 'JP¥1,500'], // as the app writes it, no cents (#133)
    [-53.02, 'CAD', '-$53.02'],
    [-0.001, 'CAD', '$0.00'],
]);
