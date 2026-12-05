<?php

namespace App\Support;

class Taxes
{
    /** Codes for the editor: [{ code, label, parts: [[name, rate]] }]. */
    public static function options(): array
    {
        return collect(config('taxes.codes'))->map(fn ($t, $code) => ['code' => $code, ...$t])->values()->all();
    }

    public static function exists(?string $code): bool
    {
        return $code !== null && array_key_exists($code, config('taxes.codes'));
    }

    /** The usual tax for a client in this province, else the business's default. */
    public static function defaultFor(?string $province, ?string $country = null, ?string $fallback = null): string
    {
        $country = strtolower(trim((string) $country));
        if ($country !== '' && ! in_array($country, ['canada', 'ca'], true)) {
            return 'none'; // exports are zero-rated
        }

        return config('taxes.by_province.'.strtoupper(trim((string) $province))) ?? $fallback ?? 'none';
    }

    public static function rateLabel(float $rate): string
    {
        return rtrim(rtrim(number_format($rate, 3, '.', ''), '0'), '.').'%';
    }
}
