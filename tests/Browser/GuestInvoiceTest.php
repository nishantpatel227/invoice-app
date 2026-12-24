<?php

// The free invoice generator (the home page) keeps the visitor's draft in their own browser

/** Phones show one step at a time: 1 you and client, 2 the work, 3 tax and extras. Computers show them all. */
function guestStep($page, string $device, int $step)
{
    return $device === 'mobile' ? $page->click("@step-{$step}") : $page;
}

it('keeps a history of guest invoices to reopen, duplicate and delete', function (string $device) {
    $business = '#guest-from-name';
    $client = '#guest-to-name';
    $number = '#guest-number';
    $history = 'button[aria-controls="guest-history"]';

    // Resolve the page once: each call on a pending mobile page would open a new one.
    $page = ($device === 'mobile' ? visit('/')->on()->mobile() : visit('/'))->assertSee('Create your invoice');
    $page->type($business, 'Guest Studio')->type($client, 'Client A');
    guestStep($page, $device, 2)->type('input[placeholder="e.g. Design services"]', 'Logo design')
        ->wait(1) // saved shortly after typing stops
        ->refresh()
        ->assertValue($business, 'Guest Studio')
        ->assertValue($client, 'Client A');

    // A new invoice keeps the business details and takes the next number.
    $page->click('New invoice')
        ->assertValue($business, 'Guest Studio')
        ->assertValue($client, '')
        ->assertValue($number, 'INV-002')
        ->type($client, 'Client B');
    guestStep($page, $device, 2)->type('input[placeholder="e.g. Design services"]', 'Website')
        ->click($history)
        ->assertSeeIn('#guest-history', 'INV-002')
        ->assertSeeIn('#guest-history', 'Client B')
        ->assertSeeIn('#guest-history', 'INV-001');

    // Reopen the first one (newest first, so it is second).
    $page->click('#guest-history li:nth-child(2) > button')
        ->assertValue($client, 'Client A')
        ->assertValue($number, 'INV-001');

    // A copy gets the next free number.
    $page->click($history)
        ->click('button[aria-label="Duplicate INV-001"]')
        ->assertValue($number, 'INV-003')
        ->assertValue($client, 'Client A')
        ->assertSeeIn($history, 'Your invoices (3)');

    // Delete asks first.
    $page->click($history)
        ->click('button[aria-label="Delete INV-002"]')
        ->click('Delete invoice')
        ->assertSeeIn($history, 'Your invoices (2)')
        ->assertDontSeeIn('#guest-history', 'Client B')
        ->refresh()
        ->assertSeeIn($history, 'Your invoices (2)')
        ->assertValue($number, 'INV-003')
        ->assertNoJavaScriptErrors();
})->with(['desktop', 'mobile']);

it('moves the single saved invoice from before the history into it', function () {
    $page = visit('/');
    $page->script(<<<'JS'
        localStorage.setItem('involeaf.guest-invoice.v1', JSON.stringify({
            form: { from_name: 'Old Studio', to_name: 'Old Client', invoice_number: 'OLD-7', items: [{ description: 'Kept', quantity: 1, rate: 10, tax_code: null }] },
            invoiceTax: 'none',
            logo: null,
        }));
    JS);

    $page->refresh()
        ->assertValue('#guest-from-name', 'Old Studio')
        ->assertValue('#guest-number', 'OLD-7')
        ->assertSeeIn('button[aria-controls="guest-history"]', 'Your invoices (1)')
        ->assertNoJavaScriptErrors();
    expect($page->script("localStorage.getItem('involeaf.guest-invoice.v1')"))->toBeNull();
});

it('fills the due date from payment terms and shows the balance after an amount discount and a payment', function (string $device) {
    // Resolve the page once: each call on a pending mobile page would open a new one.
    $page = ($device === 'mobile' ? visit('/')->on()->mobile() : visit('/'))->assertSee('Create your invoice');

    // The starting currency follows the browser's locale; this test is about the amounts, in dollars
    $page->type('label:has-text("Currency") input', 'CAD')
        ->type('#guest-date', '2026-12-01')
        ->select('#guest-terms', 'Net 30')
        ->assertValue('#guest-due', '2026-12-31')
        ->click('@add-ship_to')
        ->type('textarea[autocomplete="section-client shipping street-address"]', 'Dock 4');
    guestStep($page, $device, 2)->type('input[placeholder="e.g. Design services"]', 'Logo design')
        ->type('input[placeholder="0.00"]', '200');
    guestStep($page, $device, 3)->click('@add-discount')
        ->click('@add-amount_paid')
        ->select('select[aria-label="Discount type"]', 'amount')
        ->type('#guest-discount', '20')
        ->type('input[aria-describedby="guest-paid-help"]', '50');

    $preview = $device === 'mobile' ? '#guest-preview-sheet' : '#guest-preview';
    if ($device === 'mobile') {
        $page->click('@open-preview');
    }
    $page->assertSeeIn($preview, 'Net 30')
        ->assertSeeIn($preview, 'Dock 4')
        ->assertSeeIn($preview, '−$20.00')
        ->assertSeeIn($preview, 'Amount paid')
        ->assertSeeIn($preview, 'Balance due')
        ->assertSeeIn("{$preview} .text-lg.num", '$130.00'); // the amount due card shows the balance

    if ($device === 'mobile') {
        $page->click('button[aria-label="Close preview"]');
    }
    guestStep($page, $device, 1)->select('#guest-terms', 'Custom…')
        ->type('input[placeholder="e.g. 50% upfront"]', 'Half upfront');
    if ($device === 'mobile') {
        $page->click('@open-preview');
    }
    $page->assertSeeIn($preview, 'Half upfront')
        ->assertNoJavaScriptErrors();
})->with(['desktop', 'mobile']);

it('walks through the steps on a phone and stops at a missing field', function () {
    $page = visit('/')->on()->mobile()->assertSee('Create your invoice');
    $current = "document.querySelector('.steps [aria-current=step]').textContent.trim()";

    $page->click('@next')->assertScript("{$current} === 'You and client'"); // the names are missing
    $page->type('#guest-from-name', 'Guest Studio')
        ->type('#guest-to-name', 'Client A')
        ->click('@next')
        ->assertScript("{$current} === 'The work'")
        ->click('@step-3')
        ->click('@next') // Download: the line item is still empty, so it goes back there
        ->assertScript("{$current} === 'The work'")
        ->assertNoJavaScriptErrors();
});

it('types an example until the visitor takes over, and never saves it', function () {
    $page = visit('/')->assertSeeIn('#guest-preview', 'Marlow Studio')
        ->assertMissing('.peek'); // one invoice on screen, never two
    $page->type('#guest-from-name', 'Guest Studio')
        ->assertSeeIn('#guest-preview', 'Guest Studio')
        ->assertSeeIn('#guest-preview', 'Live preview')
        ->assertDontSeeIn('#guest-preview', 'Marlow Studio')
        ->wait(1);
    expect($page->script("localStorage.getItem('involeaf.guest-history.v1')"))->toContain('Guest Studio')->not->toContain('Marlow');
});

it('saves the browser invoices to a new account after sign-up', function () {
    $page = visit('/')->assertSee('Create your invoice');
    $page->type('#guest-from-name', 'Guest Studio')
        ->type('#guest-to-name', 'Imported Client')
        ->type('input[placeholder="e.g. Design services"]', 'Brand workshop')
        ->type('input[placeholder="0.00"]', '400')
        ->wait(1) // saved in the browser shortly after typing stops
        ->navigate('/register')
        ->type('name', 'Jamie Guest')
        ->type('email', 'jamie.guest@example.test')
        ->type('password', 'a-long-unique-pass-2026')
        ->type('password_confirmation', 'a-long-unique-pass-2026')
        ->press('Create account')
        ->assertPathIs('/setup')
        ->type('#s-name', 'Guest Studio')
        ->select('#s-prov', 'ON')
        ->click('button[type=submit]')
        ->assertSee('Save your invoice to your account?')
        ->click('Save to my account')
        ->assertPathIs('/invoices')
        ->assertSee('Saved 1 invoice from this browser as a draft.')
        ->assertSee('Imported Client')
        ->assertNoJavaScriptErrors();

    expect($page->script("localStorage.getItem('involeaf.guest-history.v1')"))->toBeNull();
    $this->assertDatabaseHas('invoices', ['to_name' => 'Imported Client', 'status' => 'draft', 'from_name' => 'Guest Studio']);
});

it('offers Canadian taxes only on invoices in Canadian dollars', function () {
    $currency = 'label:has-text("Currency") input';
    // A closed select's options aren't "visible" text, so read them from the page
    $options = "Array.from(document.querySelector('[data-test=invoice-tax]').options).map(o => o.text)";

    $page = visit('/')->assertSee('Create your invoice')
        ->type($currency, 'CAD')
        ->assertSee('GST/HST number')
        ->select('@invoice-tax', 'hst13')
        ->assertValue('@invoice-tax', 'hst13');
    expect($page->script($options))->toContain('HST 13% (ON)');

    $page->type($currency, 'EUR')
        ->assertSee('Tax number')
        ->assertDontSee('GST/HST number')
        ->assertValue('@invoice-tax', 'none')
        ->assertNoJavaScriptErrors();
    expect($page->script($options))->not->toContain('HST 13% (ON)')->toContain('Custom rate');
});
