<?php

use App\Enums\Feature;

it('shows every paid feature once in the pricing page’s groups', function () {
    preg_match_all('/icons: \{([^}]+)\}/', file_get_contents(__DIR__.'/../../resources/js/Pages/Pricing.vue'), $groups);
    preg_match_all('/(\w+):/', implode(',', $groups[1]), $keys);

    expect($keys[1])->toEqualCanonicalizing(array_column(Feature::cases(), 'value'));
});
