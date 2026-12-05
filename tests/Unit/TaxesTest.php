<?php

use App\Support\Taxes;

it('picks the usual tax for the client’s province', function (?string $province, ?string $country, string $code) {
    expect(Taxes::defaultFor($province, $country))->toBe($code);
})->with([
    'Ontario' => ['ON', 'Canada', 'hst13'],
    'Quebec, lower case' => [' qc ', 'CA', 'gst_qst'],
    'Nova Scotia (14% since April 2025)' => ['NS', null, 'hst14'],
    'Alberta' => ['AB', '', 'gst'],
    'exports are zero-rated' => ['NY', 'United States', 'none'],
    'unknown province' => ['ZZ', 'Canada', 'none'],
]);

it('falls back to the business default when the province is unknown', function () {
    expect(Taxes::defaultFor(null, null, 'gst'))->toBe('gst')
        ->and(Taxes::defaultFor('ON', null, 'gst'))->toBe('hst13');
});

it('knows which codes exist', function () {
    expect(Taxes::exists('gst_qst'))->toBeTrue()
        ->and(Taxes::exists('vat'))->toBeFalse()
        ->and(Taxes::exists(null))->toBeFalse();
});

it('labels rates without trailing zeros', function () {
    expect(Taxes::rateLabel(13))->toBe('13%')
        ->and(Taxes::rateLabel(9.975))->toBe('9.975%')
        ->and(Taxes::rateLabel(7.5))->toBe('7.5%');
});

it('lists options for the editor', function () {
    expect(Taxes::options())->toContain(['code' => 'gst', 'label' => 'GST 5%', 'parts' => [['GST', 5]]]);
});
