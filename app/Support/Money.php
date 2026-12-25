<?php

namespace App\Support;

use NumberFormatter;

/**
 * Money in emails, PDFs and messages, written exactly as the app writes it (resources/js/lib/money.ts, Intl en-CA)
 * (#133): "$1,234.50" for CAD, "US$1,234.50", "€1,234.50", "A$1,234.50" … with the minus first ("-$53.02"). A code
 * without a symbol keeps a no-break space after it ("CHF 1,234.50"), as Intl writes it. tests/fixtures/money.json holds
 * the cases both sides are tested against.
 */
class Money
{
    /** Symbols as Intl en-CA writes them, for servers without the intl extension */
    private const SYMBOLS = ['CAD' => '$', 'USD' => 'US$', 'EUR' => '€', 'GBP' => '£', 'AUD' => 'A$', 'NZD' => 'NZ$', 'INR' => '₹', 'MXN' => 'MX$', 'JPY' => 'JP¥', 'HKD' => 'HK$', 'CNY' => 'CN¥'];

    private const NO_CENTS = ['JPY', 'KRW'];

    public static function format(float|int|string|null $amount, ?string $currency = 'CAD'): string
    {
        // As currencyCode() in money.ts: anything but a 3-letter code (someone still typing "US") is CAD
        $currency = strtoupper((string) $currency);
        $currency = preg_match('/^[A-Z]{3}$/', $currency) ? $currency : 'CAD';
        $amount = (float) $amount;
        // No "-$0.00" for an amount that rounds to nothing, as signDisplay 'negative' in money.ts
        if (round($amount, in_array($currency, self::NO_CENTS, true) ? 0 : 2) == 0) {
            $amount = 0.0;
        }

        if (class_exists(NumberFormatter::class)) {
            static $formatter;
            $formatter ??= tap(new NumberFormatter('en_CA', NumberFormatter::CURRENCY), fn ($f) => $f->setAttribute(NumberFormatter::ROUNDING_MODE, NumberFormatter::ROUND_HALFUP));
            $text = $formatter->formatCurrency($amount, $currency);
            if ($text !== false) {
                return $text;
            }
        }

        $decimals = in_array($currency, self::NO_CENTS, true) ? 0 : 2;
        $sign = round($amount, $decimals) < 0 ? '-' : '';
        $value = number_format(abs($amount), $decimals);

        return $sign.(isset(self::SYMBOLS[$currency]) ? self::SYMBOLS[$currency].$value : "{$currency}\u{00A0}{$value}");
    }

    /**
     * With the currency code only where the symbol leaves it unclear, never twice: "$500.00 CAD", but "US$100.00" and
     * "€80.00". For places that mix currencies or are read outside the app, like emails.
     */
    public static function withCode(float|int|string|null $amount, ?string $currency = 'CAD'): string
    {
        return self::label(self::format($amount, $currency), $currency);
    }

    /** Adds the code to an amount already formatted by format(), when its symbol is a bare "$" */
    public static function label(string $formatted, ?string $currency = 'CAD'): string
    {
        return str_starts_with(ltrim($formatted, '-'), '$') ? $formatted.' '.strtoupper((string) ($currency ?: 'CAD')) : $formatted;
    }
}
