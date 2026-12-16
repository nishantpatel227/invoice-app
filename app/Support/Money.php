<?php

namespace App\Support;

/** Money for emails and PDFs: $1,234.50 (CAD), US$1,234.50, €… for others with intl, else "EUR 1,234.50". */
class Money
{
    public static function format(float|int|string|null $amount, ?string $currency = 'CAD'): string
    {
        $currency = strtoupper((string) ($currency ?: 'CAD'));
        $value = number_format(abs((float) $amount), 2);
        // The minus before the symbol: -$53.02, not $-53.02
        $sign = round((float) $amount, 2) < 0 ? '-' : '';

        return $sign.match ($currency) {
            'CAD' => '$'.$value,
            'USD' => 'US$'.$value,
            'EUR' => '€'.$value,
            'GBP' => '£'.$value,
            default => $currency.' '.$value,
        };
    }
}
