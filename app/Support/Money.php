<?php

namespace App\Support;

/** Money for emails and PDFs: $1,234.50 (CAD), US$1,234.50, €… for others with intl, else "EUR 1,234.50". */
class Money
{
    public static function format(float|int|string|null $amount, ?string $currency = 'CAD'): string
    {
        $currency = strtoupper((string) ($currency ?: 'CAD'));
        $value = number_format((float) $amount, 2);

        return match ($currency) {
            'CAD' => '$'.$value,
            'USD' => 'US$'.$value,
            'EUR' => '€'.$value,
            'GBP' => '£'.$value,
            default => $currency.' '.$value,
        };
    }
}
