<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

beforeEach(function () {
    Route::get('/_proxy-check', fn (Request $request) => [
        'url' => url('/invoices'),
        'secure' => $request->secure(),
        'ip' => $request->ip(),
    ]);
});

/** Set TRUSTED_PROXIES (config/trustedproxy.php). */
function trustProxies(?string $value): void
{
    config(['trustedproxy.proxies' => $value]);
}

/** A request that came through a tunnel at 10.0.0.5 serving https://abc.example.com. */
function viaTunnel($test, string $proxyIp = '10.0.0.5')
{
    return $test->withServerVariables(['REMOTE_ADDR' => $proxyIp])
        ->withHeaders([
            'X-Forwarded-For' => '203.0.113.9',
            'X-Forwarded-Proto' => 'https',
            'X-Forwarded-Host' => 'abc.example.com',
            'X-Forwarded-Port' => '443',
        ])
        // Simulate the HTTP hop from the proxy even when Herd serves HTTPS.
        ->getJson('http://localhost/_proxy-check');
}

it('ignores forwarded headers when no proxies are trusted', function () {
    trustProxies(null);

    $response = viaTunnel($this)->assertOk();
    expect($response->json('url'))->not->toContain('abc.example.com');
    $response->assertJson([
        'secure' => false,
        'ip' => '10.0.0.5',
    ]);
});

it('uses the tunnel address, https and the visitor ip when every proxy is trusted', function () {
    trustProxies('*');

    viaTunnel($this)->assertOk()->assertJson([
        'url' => 'https://abc.example.com/invoices',
        'secure' => true,
        'ip' => '203.0.113.9',
    ]);
});

it('trusts only the listed proxies', function (string $proxyIp, bool $trusted) {
    trustProxies('10.0.0.5, 192.168.0.0/16');

    viaTunnel($this, $proxyIp)->assertOk()->assertJson([
        'secure' => $trusted,
        'ip' => $trusted ? '203.0.113.9' : $proxyIp,
    ]);
})->with([
    'listed ip' => ['10.0.0.5', true],
    'listed range' => ['192.168.4.20', true],
    'not listed' => ['172.16.0.1', false],
]);
