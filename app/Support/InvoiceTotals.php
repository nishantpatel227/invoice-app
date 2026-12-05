<?php

namespace App\Support;

/**
 * The money on an invoice, worked out on the server (resources/js/lib/totals.js mirrors it for the live preview).
 * Discount is a percentage off every line. Each line's tax code adds its parts (GST, PST, HST…), shown separately.
 * Older invoices with an invoice-wide custom rate (tax_percent) and no line codes keep that single rate.
 */
class InvoiceTotals
{
    /**
     * @param  array<int, array{quantity: mixed, rate: mixed, tax_code?: ?string}>  $items
     * @return array{subtotal: float, discount: float, taxes: array<int, array{label: string, name: string, rate: float, amount: float}>, tax_total: float, shipping: float, total: float, lines: array<int, float>}
     */
    public static function calculate(array $items, float $discountPercent = 0, float $shipping = 0, float $legacyTaxPercent = 0): array
    {
        $discountPercent = max(0, min(100, $discountPercent));
        $lines = array_map(fn ($i) => round((float) ($i['quantity'] ?? 0) * (float) ($i['rate'] ?? 0), 2), $items);
        $subtotal = round(array_sum($lines), 2);
        $discount = round($subtotal * $discountPercent / 100, 2);
        $keep = 1 - $discountPercent / 100;

        $taxes = [];
        $usesCodes = collect($items)->contains(fn ($i) => ! empty($i['tax_code']));

        if ($usesCodes) {
            foreach ($items as $n => $item) {
                foreach (config('taxes.codes.'.($item['tax_code'] ?? 'none').'.parts', []) as [$name, $rate]) {
                    $key = $name.'|'.$rate;
                    $taxes[$key] ??= ['label' => $name.' '.Taxes::rateLabel($rate), 'name' => $name, 'rate' => (float) $rate, 'amount' => 0.0];
                    $taxes[$key]['amount'] += $lines[$n] * $keep * $rate / 100;
                }
            }
        } elseif ($legacyTaxPercent > 0) {
            $taxes['legacy'] = ['label' => 'Tax '.Taxes::rateLabel($legacyTaxPercent), 'name' => 'Tax', 'rate' => $legacyTaxPercent, 'amount' => ($subtotal - $discount) * $legacyTaxPercent / 100];
        }

        $taxes = array_values(array_map(fn ($t) => [...$t, 'amount' => round($t['amount'], 2)], $taxes));
        $taxTotal = round(array_sum(array_column($taxes, 'amount')), 2);
        $shipping = round(max(0, $shipping), 2);

        return [
            'subtotal' => $subtotal,
            'discount' => $discount,
            'taxes' => $taxes,
            'tax_total' => $taxTotal,
            'shipping' => $shipping,
            'total' => round($subtotal - $discount + $taxTotal + $shipping, 2),
            'lines' => $lines,
        ];
    }
}
