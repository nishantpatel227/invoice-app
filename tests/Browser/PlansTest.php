<?php

use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Support\Facades\Http;

// Pricing page, upgrade prompt and trial banner (issue #40).

beforeEach(function () {
    $this->seed(DemoSeeder::class);
    $this->user = User::where('email', 'demo@involeaf.test')->first();
    $this->team = $this->user->currentTeam;
    $this->actingAs($this->user);
});

it('shows the pricing page with monthly and yearly prices', function () {
    auth()->logout();

    visit('/pricing')
        ->assertSee('Simple pricing')
        ->assertSee('$5.99')
        ->assertSee('Start your 30-day free trial')
        ->click('@period-yearly')
        ->assertSee('$59.00')
        ->assertSee('billed yearly')
        ->assertNoJavaScriptErrors();
});

it('marks paid features Pro on the free plan and opens the upgrade prompt from Reports', function () {
    $this->team->update(['plan' => 'free', 'trial_ends_at' => now()->subDay()]);

    visit('/dashboard')
        ->assertSee('Pro')
        ->click('aside nav a:has-text("Reports")')
        ->assertSee('Reports: part of Pro')
        ->assertSee('Also included')
        ->assertPathIs('/dashboard')
        ->click('See plans')
        ->assertPathIs('/pricing')
        ->assertNoJavaScriptErrors();
});

it('starts the free trial from the upgrade prompt, without a card', function () {
    // Like a new sign-up: the free plan, never tried the paid one
    $this->team->forceFill(['plan' => 'free', 'trial_ends_at' => null, 'stripe_subscription_id' => null, 'personal_team' => true])->save();

    $page = visit('/dashboard')
        ->click('aside nav a:has-text("Reports")')
        ->assertSee('Reports: part of Pro')
        ->assertSee('no card needed')
        ->click('@start-trial')
        ->assertSee('Your free trial has started')
        ->assertSee('30 days left');

    expect($this->team->fresh()->onTrial())->toBeTrue();
    $page->navigate('/reports')->assertPathIs('/reports')->assertNoJavaScriptErrors();
});

it('opens the upgrade prompt when the server turns down a paid feature', function () {
    $this->team->update(['plan' => 'free', 'trial_ends_at' => now()->subDay()]);

    visit('/clients')
        ->click('New client')
        ->assertSee('Free includes 3 saved clients')
        ->assertPathIs('/clients')
        ->click('@upgrade-not-now')
        ->assertDontSee('Free includes 3 saved clients')
        ->assertNoJavaScriptErrors();
});

it('shows the days left on the trial and hides the banner until tomorrow', function (string $device) {
    $this->team->update(['plan' => 'free', 'trial_ends_at' => now()->addDays(5)]);

    $page = $device === 'mobile' ? visit('/dashboard')->on()->mobile() : visit('/dashboard');
    $page->assertSee('5 days left')
        ->click('[aria-label="Hide until tomorrow"]')
        ->assertDontSee('5 days left')
        ->navigate('/invoices')
        ->assertDontSee('5 days left')
        ->assertNoJavaScriptErrors();
})->with(['desktop', 'mobile']);

it('tells the team once that the trial has ended', function () {
    $this->team->update(['plan' => 'free', 'trial_ends_at' => now()->subDays(2)]);

    visit('/dashboard')
        ->assertSee('Your trial ended on')
        ->assertSee('everything you made is still here')
        ->click('[data-test="trial-ended"] [aria-label="Dismiss"]')
        ->assertDontSee('Your trial ended on')
        ->navigate('/invoices')
        ->assertDontSee('Your trial ended on')
        ->assertNoJavaScriptErrors();
});

it('shows the billing page with the trial and no checkout until Stripe is set up', function () {
    $this->team->update(['plan' => 'free', 'trial_ends_at' => now()->addDays(10)]);
    config(['services.stripe.secret' => null]);

    visit('/settings/billing')
        ->assertSee('Free trial of Pro')
        ->assertSee('10 days left')
        ->assertSee('Upgrading opens soon')
        ->assertNoJavaScriptErrors();
});

it('shows a subscribed team its renewal and the cancel confirmation', function () {
    $this->team->forceFill([
        'plan' => 'paid', 'stripe_customer_id' => 'cus_1', 'stripe_subscription_id' => 'sub_1',
        'subscription_status' => 'active', 'subscription_interval' => 'month', 'subscription_renews_at' => now()->addDays(20),
    ])->save();

    visit('/settings/billing')
        ->assertSee('Pro · monthly')
        ->assertSee('Renews on')
        ->assertSee('for CA$5.99.') // which dollars: Stripe can charge a US card in US dollars
        ->assertSee('Switch to yearly')
        ->click('Cancel Pro')
        ->assertSee('Cancel Pro?')
        // The way out says what it keeps, not a second "Cancel" (#140)
        ->assertSeeIn('[role=alertdialog]', 'Keep Pro')
        ->assertDontSeeIn('[role=alertdialog]', 'Cancel plan')
        ->assertNoJavaScriptErrors();
});

it('warns every page when a subscription payment failed', function () {
    $this->team->forceFill([
        'plan' => 'paid', 'stripe_customer_id' => 'cus_1', 'stripe_subscription_id' => 'sub_1',
        'subscription_status' => 'past_due', 'subscription_interval' => 'month', 'payment_failed_at' => now(),
    ])->save();

    visit('/invoices')
        ->assertSee('Your last payment for Pro didn’t go through')
        ->click('Update your card')
        ->assertPathIs('/settings/billing')
        ->assertSee('Update card')
        ->assertNoJavaScriptErrors();
});

it('saves a few clients and one product on Free, and offers Pro without losing the invoice', function (string $device) {
    // Like a new free account: 2 clients, no products
    $this->team->update(['plan' => 'free', 'trial_ends_at' => now()->subDay()]);
    $this->team->clients()->orderBy('id')->get()->skip(2)->each->delete();
    $this->team->products()->delete();
    $on = fn (string $path) => $device === 'mobile' ? visit($path)->on()->mobile() : visit($path);

    $on('/clients')->assertSee('2 of 3 clients on Free')->click('New client')->assertPathIs('/clients/create')
        ->type('#c-name', 'Third Client')->click('main form button[type=submit]:visible')->assertSee('Third Client added');
    $on('/clients')->assertSee('3 of 3 clients on Free')->screenshot(false, "free-clients-{$device}")
        ->click('New client')->assertSee('Free includes 3 saved clients')->assertPathIs('/clients')->screenshot(false, "free-clients-full-{$device}");

    // From the invoice: the prompt opens over it and what was typed stays
    $on('/invoices/create')->type('[aria-label="Line 1 description"]', 'Keep this line')
        ->click('Choose a client')->click('New client')->assertSee('Free includes 3 saved clients')
        ->click('@upgrade-not-now')->assertPathIs('/invoices/create')->assertValue('[aria-label="Line 1 description"]', 'Keep this line')
        ->click('Choose a client')->click('[role=option]:has-text("Third Client")')->assertSee('Edit client')
        ->screenshot(false, "free-editor-{$device}")->assertNoJavaScriptErrors();

    $on('/products')->click('New product or service')->type('#p-name', 'Logo')->type('#p-price', '50')->click('[role=dialog] button[type=submit]')
        ->assertSee('1 of 1 on Free')->screenshot(false, "free-products-{$device}")
        ->click('New product or service')->assertSee('Free includes 1 saved product')->assertNoJavaScriptErrors();
})->with(['desktop', 'mobile']);

it('marks the clients and products past the free limit after a trial', function (string $device) {
    $this->team->update(['plan' => 'free', 'trial_ends_at' => now()->subDay()]);
    $locked = $this->team->clients()->orderBy('id')->firstOrFail();
    $on = fn (string $path) => $device === 'mobile' ? visit($path)->on()->mobile() : visit($path);

    $on('/clients')->assertSee('your 3 newest clients')->screenshot(true, "free-over-clients-{$device}");
    $on("/clients/{$locked->id}")->click("a.btn-primary[href='/invoices/create?client={$locked->id}']")->assertSee('Free includes 3 saved clients')->assertPathIs("/clients/{$locked->id}");
    $on('/products')->assertSee('your newest product')->screenshot(true, "free-over-products-{$device}")->assertNoJavaScriptErrors();
})->with(['desktop', 'mobile']);

it('finds a locked client and product in the invoice and says why they are locked', function (string $device) {
    $this->team->update(['plan' => 'free', 'trial_ends_at' => now()->subDay()]);
    $locked = $this->team->clients()->orderBy('id')->firstOrFail();
    $product = $this->team->products()->where('is_active', true)->orderBy('id')->firstOrFail();
    $page = $device === 'mobile' ? visit('/invoices/create')->on()->mobile() : visit('/invoices/create');

    $page->click('Choose a client')->screenshot(false, "free-picker-{$device}")
        ->type('[aria-label="Search clients"]', $locked->name)->assertDontSee('No clients match')
        ->click("[role=option][aria-label=\"{$locked->name}, locked on Free\"]")->assertSee('Free includes 3 saved clients')
        ->click('@upgrade-not-now')->click('From products & services')->screenshot(false, "free-product-menu-{$device}")
        ->click("[role=menuitem][aria-label=\"{$product->name}, locked on Free\"]")->assertSee('Free includes 1 saved product')
        ->assertNoJavaScriptErrors();
})->with(['desktop', 'mobile']);

it('shows what Free saves on the pricing page', function (string $device) {
    ($device === 'mobile' ? visit('/pricing')->on()->mobile() : visit('/pricing'))->assertSee('3 saved clients, 1 product')
        ->screenshot(true, "free-pricing-{$device}")->assertNoJavaScriptErrors()
        ->assertScript('document.querySelector("header nav").getBoundingClientRect().right <= innerWidth - 8');
})->with(['desktop', 'mobile']);

it('fits the header on a small phone when signed in', function () {
    $page = visit('/pricing')->resize(320, 700)->screenshot(false, 'header-320')
        ->assertScript('[...document.querySelectorAll("[data-test^=period-]")].every((b) => b.scrollWidth <= b.clientWidth && b.getBoundingClientRect().right <= innerWidth - 16)');
    $box = $page->script('(() => { const n = document.querySelector("header nav").getBoundingClientRect(), l = document.querySelector("header a").getBoundingClientRect(); return [l.right, n.left, n.right, innerWidth]; })()');
    expect($box[2])->toBeLessThanOrEqual($box[3] - 8, json_encode($box))->and($box[1])->toBeGreaterThan($box[0], json_encode($box));
});

it('fits every receipt and its status on the billing page, refunds included', function (int $width) {
    config(['services.stripe.secret' => 'sk_test_fake', 'services.stripe.webhook_secret' => 'whsec_test', 'services.stripe.prices.monthly' => 'price_month', 'services.stripe.prices.yearly' => 'price_year']);
    $invoice = fn (int $n, int $total) => ['id' => "in_{$n}", 'number' => "ESXLALO9-000{$n}", 'status' => 'paid', 'created' => now()->timestamp, 'total' => $total, 'amount_paid' => max(0, $total),
        'payments' => ['data' => [['status' => 'paid', 'payment' => ['payment_intent' => "pi_{$n}"]]]]];
    Http::fake([
        'api.stripe.com/v1/invoices*' => Http::response(['data' => [$invoice(1, 599), $invoice(2, 599), $invoice(3, 599), $invoice(4, -5302)]]),
        'api.stripe.com/v1/charges*' => Http::response(['data' => [['payment_intent' => 'pi_1', 'amount_refunded' => 599], ['payment_intent' => 'pi_2', 'amount_refunded' => 200]]]),
    ]);
    $user = User::factory()->onFreePlan()->create();
    $user->currentTeam->forceFill(['stripe_customer_id' => 'cus_1'])->save();
    $this->actingAs($user);

    $page = visit('/settings/billing')->resize($width, 900)->assertSee('Refunded')->assertSee('Partly refunded');
    expect($page->script("(() => { const box = document.querySelector('[data-test=receipt-row]').closest('.overflow-x-auto'); return box.scrollWidth - box.clientWidth; })()"))->toBeLessThanOrEqual(0);
    $page->assertNoJavaScriptErrors();
})->with([320, 390, 768, 1280]);
