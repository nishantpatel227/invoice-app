<?php

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\URL;

beforeEach(function () {
    $this->dir = sys_get_temp_dir().'/billing-setup-'.uniqid();
    mkdir($this->dir);
    file_put_contents($this->dir.'/.env', "APP_NAME=InvoLeaf\nSTRIPE_SECRET=\nSTRIPE_WEBHOOK_SECRET=whsec_old\nSTRIPE_PRICE_MONTHLY=\nLAST=1\n");
    $this->app->useEnvironmentPath($this->dir);
    $this->env = fn () => file_get_contents($this->dir.'/.env');
    URL::forceRootUrl('https://involeaf.com');
    URL::forceScheme('https');
    Http::preventStrayRequests();
});

afterEach(function () {
    unlink($this->dir.'/.env');
    rmdir($this->dir);
});

const KEY_QUESTION = 'Stripe secret key for http://localhost (hidden while you paste)';

it('creates the prices and webhook and saves them', function () {
    config(['app.url' => 'http://localhost']);
    Http::fake([
        'api.stripe.com/v1/prices?*' => Http::response(['data' => []]),
        'api.stripe.com/v1/prices/price_m' => Http::response(['product' => 'prod_1']),
        'api.stripe.com/v1/prices' => Http::sequence()->push(['id' => 'price_m'])->push(['id' => 'price_y']),
        'api.stripe.com/v1/webhook_endpoints?*' => Http::response(['data' => []]),
        'api.stripe.com/v1/webhook_endpoints' => Http::response(['secret' => 'whsec_new']),
    ]);

    $this->artisan('billing:setup')->expectsQuestion(KEY_QUESTION, 'sk_test_abc')->assertSuccessful();

    expect(($this->env)())->toBe("APP_NAME=InvoLeaf\nSTRIPE_SECRET=sk_test_abc\nSTRIPE_WEBHOOK_SECRET=whsec_new\nSTRIPE_PRICE_MONTHLY=price_m\nLAST=1\nSTRIPE_PRICE_YEARLY=price_y\n");
    Http::assertSent(fn ($r) => $r->method() === 'POST' && ($r['unit_amount'] ?? null) == 599 && $r['currency'] === 'cad');
    Http::assertSent(fn ($r) => $r->method() === 'POST' && ($r['unit_amount'] ?? null) == 5900 && $r['product'] === 'prod_1');
    Http::assertSent(fn ($r) => ($r['url'] ?? null) === 'https://involeaf.com/stripe/billing-webhook');
});

it('reuses what is already in Stripe and keeps the webhook secret', function () {
    config(['app.url' => 'http://localhost']);
    Http::fake([
        '*lookup_keys*monthly*' => Http::response(['data' => [['id' => 'price_m', 'unit_amount' => 599, 'product' => 'prod_1']]]),
        '*lookup_keys*yearly*' => Http::response(['data' => [['id' => 'price_y', 'unit_amount' => 5900, 'product' => 'prod_1']]]),
        'api.stripe.com/v1/webhook_endpoints?*' => Http::response(['data' => [['url' => 'https://involeaf.com/stripe/billing-webhook']]]),
    ]);

    $this->artisan('billing:setup')->expectsQuestion(KEY_QUESTION, 'sk_test_abc')->assertSuccessful();

    expect(($this->env)())->toContain('STRIPE_WEBHOOK_SECRET=whsec_old', 'STRIPE_PRICE_YEARLY=price_y');
    Http::assertNotSent(fn ($r) => $r->method() === 'POST');
});

it('changes nothing for a wrong key or a live key that is not confirmed', function () {
    config(['app.url' => 'http://localhost']);
    $before = ($this->env)();

    $this->artisan('billing:setup')->expectsQuestion(KEY_QUESTION, 'pk_test_abc')->assertFailed();
    $this->artisan('billing:setup')->expectsQuestion(KEY_QUESTION, 'sk_live_abc')
        ->expectsConfirmation('This is a LIVE key: real cards will be charged on http://localhost. Continue?', 'no')->assertFailed();

    expect(($this->env)())->toBe($before);
});
