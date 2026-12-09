<?php

namespace App\Support;

/**
 * The money on an invoice, worked out on the server (resources/js/lib/totals.ts mirrors it for the live preview).
 * Discount is a percentage off every line, or a fixed amount spread over the lines in proportion
 * (so each line's tax is worked out on its share after the discount). Each line's tax code adds its parts (GST, PST, HST…), shown separately.
 * Lines with the "custom" code use the invoice's own rate and name ($taxPercent, $taxName), e.g. VAT 20%.
 * Older invoices with an invoice-wide rate and no line codes at all keep that single rate on everything.
 */
class InvoiceTotals
{
    /**
     * @param  array<int, array{quantity: mixed, rate: mixed, tax_code?: ?string}>  $items
     * @return array{subtotal: float, discount: float, taxes: array<int, array{label: string, name: string, rate: float, amount: float}>, tax_total: float, shipping: float, total: float, lines: array<int, float>}
     */
    public static function calculate(array $items, float $discount = 0, float $shipping = 0, float $taxPercent = 0, ?string $taxName = null, string $discountType = 'percent'): array
    {
        $lines = array_map(fn ($i) => round((float) ($i['quantity'] ?? 0) * (float) ($i['rate'] ?? 0), 2), $items);
        $subtotal = round(array_sum($lines), 2);
        if ($discountType === 'amount') {
            $discount = round(min(max(0, $discount), max(0, $subtotal)), 2);
            $keep = $subtotal > 0 ? 1 - $discount / $subtotal : 1;
        } else {
            $percent = max(0, min(100, $discount));
            $discount = round($subtotal * $percent / 100, 2);
            $keep = 1 - $percent / 100;
        }

        $taxPercent = max(0, $taxPercent);
        $taxName = trim((string) $taxName) ?: 'Tax';
        $taxes = [];
        $usesCodes = collect($items)->contains(fn ($i) => ! empty($i['tax_code']));

        if ($usesCodes) {
            foreach ($items as $n => $item) {
                $parts = ($item['tax_code'] ?? null) === 'custom'
                    ? ($taxPercent > 0 ? [[$taxName, $taxPercent]] : [])
                    : config('taxes.codes.'.($item['tax_code'] ?? 'none').'.parts', []);
                foreach ($parts as [$name, $rate]) {
                    $key = $name.'|'.$rate;
                    $taxes[$key] ??= ['label' => $name.' '.Taxes::rateLabel($rate), 'name' => $name, 'rate' => (float) $rate, 'amount' => 0.0];
                    $taxes[$key]['amount'] += $lines[$n] * $keep * $rate / 100;
                }
            }
        } elseif ($taxPercent > 0) {
            $taxes['legacy'] = ['label' => $taxName.' '.Taxes::rateLabel($taxPercent), 'name' => $taxName, 'rate' => $taxPercent, 'amount' => ($subtotal - $discount) * $taxPercent / 100];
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
