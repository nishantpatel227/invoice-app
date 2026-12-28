<?php

// The free invoice generator (the home page) keeps the visitor's draft in their own browser

it('keeps a history of guest invoices to reopen, duplicate and delete', function (string $device) {
    $business = '#guest-from-name';
    $client = '#guest-to-name';
    $number = '#guest-number';
    $history = 'button[aria-controls="guest-history"]';

    // Resolve the page once: each call on a pending mobile page would open a new one.
    $page = ($device === 'mobile' ? visit('/')->on()->mobile() : visit('/'))->assertSee('Create your invoice');
    $page->type($business, 'Guest Studio')->type($client, 'Client A');
    $page->type('input[placeholder="e.g. Design services"]', 'Logo design')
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
    $page->type('input[placeholder="e.g. Design services"]', 'Website')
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

    // Canadian dollars to start with, whatever the browser's language
    $page->assertValue('#guest-currency', 'CAD')
        ->type('#guest-date', '2026-12-01')
        ->select('#guest-terms', 'Net 30')
        ->assertValue('#guest-due', '2026-12-31')
        ->click('@add-ship_to')
        ->type('textarea[autocomplete="section-client shipping street-address"]', 'Dock 4');
    $page->type('input[placeholder="e.g. Design services"]', 'Logo design')
        ->type('input[placeholder="0.00"]', '200');
    $page->click('@add-discount')
        ->click('@add-amount_paid')
        ->select('select[aria-label="Discount type"]', 'amount')
        ->type('#guest-discount', '20')
        ->type('input[aria-describedby="guest-paid-help"]', '50');

    $page->assertSeeIn('#guest-invoice-form', '−$20.00')
        ->assertSeeIn('.balance', '$130.00')
        ->select('#guest-terms', 'Custom…')
        ->type('input[placeholder="e.g. 50% upfront"]', 'Half upfront');
    $page->script('document.activeElement.blur()'); // phones: the bottom bar waits until the keyboard is closed
    $page->click('@open-preview')
        ->assertSeeIn('#guest-preview-sheet', 'Half upfront')
        ->assertSeeIn('#guest-preview-sheet', 'Dock 4')
        ->assertSeeIn('#guest-preview-sheet', '−$20.00')
        ->assertSeeIn('#guest-preview-sheet .font-bold.num', '$130.00')
        ->assertNoJavaScriptErrors();
})->with(['desktop', 'mobile']);

it('stops the download at the first missing field', function (string $device) {
    $page = ($device === 'mobile' ? visit('/')->on()->mobile() : visit('/'))->assertSee('Create your invoice');

    $page->type('#guest-from-name', 'Guest Studio');
    $page->script('document.activeElement.blur()'); // phones: the bottom bar waits until the keyboard is closed
    $page->click('@download')
        ->assertScript("document.activeElement.id === 'guest-to-name'")
        ->type('#guest-to-name', 'Client A');
    $page->script('document.activeElement.blur()');
    $page->click('@download')
        ->assertScript("document.activeElement.placeholder === 'e.g. Design services'")
        ->assertNoJavaScriptErrors();
})->with(['desktop', 'mobile']);

it('offers an account when saving for later, with the invoice already kept', function (string $device) {
    $page = ($device === 'mobile' ? visit('/')->on()->mobile() : visit('/'))->assertSee('Create your invoice');

    $page->type('#guest-from-name', 'Guest Studio');
    $page->script('document.activeElement.blur()'); // phones: the bottom bar waits until the keyboard is closed
    $page->click('@save-for-later')
        ->assertSee('Save it now, send it later')
        ->assertNoJavaScriptErrors();
    expect($page->script("localStorage.getItem('involeaf.guest-history.v1')"))->toContain('Guest Studio');
    $page->click('dialog[open] button:has-text("Keep editing")')->assertValue('#guest-from-name', 'Guest Studio');
})->with(['desktop', 'mobile']);

it('types an example until the visitor takes over, and never saves it', function () {
    $page = visit('/')->wait(3)->assertAttribute('#guest-from-name', 'placeholder', 'Marlow Studio');
    $page->type('#guest-from-name', 'Guest Studio')
        ->assertAttribute('#guest-to-name', 'placeholder', 'Client name')
        ->wait(1);
    expect($page->script("localStorage.getItem('involeaf.guest-history.v1')"))->toContain('Guest Studio')->not->toContain('Marlow');
    // The history buttons wait: showing them now would move the form while it's being filled in.
    $page->assertMissing('button[aria-controls="guest-history"]')
        ->refresh()
        ->assertSeeIn('button[aria-controls="guest-history"]', 'Your invoices (1)');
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
        ->assertMissing('#guest-import-heading') // saved, so it doesn't ask again on the page it lands on
        ->assertNoJavaScriptErrors();

    expect($page->script("localStorage.getItem('involeaf.guest-history.v1')"))->toBeNull();
    $this->assertDatabaseHas('invoices', ['to_name' => 'Imported Client', 'status' => 'draft', 'from_name' => 'Guest Studio']);
});

it('offers Canadian taxes only on invoices in Canadian dollars', function () {
    $currency = '#guest-currency';
    // A closed select's options aren't "visible" text, so read them from the page
    $options = "Array.from(document.querySelector('[data-test=invoice-tax]').options).map(o => o.text)";

    $page = visit('/')->assertSee('Create your invoice')
        ->assertValue($currency, 'CAD')
        ->click('@add-tax_number')
        ->assertPresent('[aria-label="GST/HST number"]')
        ->select('@invoice-tax', 'hst13')
        ->assertValue('@invoice-tax', 'hst13');
    expect($page->script($options))->toContain('HST 13% (ON)');

    $page->select($currency, 'EUR')
        ->assertPresent('[aria-label="Tax number"]')
        ->assertMissing('[aria-label="GST/HST number"]')
        ->assertValue('@invoice-tax', 'none')
        ->assertNoJavaScriptErrors();
    expect($page->script($options))->not->toContain('HST 13% (ON)')->toContain('Custom rate');
});

it('keeps the day/night switch off the invoice, in the footer (#100)', function (string $device) {
    $page = $device === 'mobile' ? visit('/')->on()->mobile() : visit('/');

    $page->assertScript("document.querySelectorAll('[data-test=\"theme-switch\"]').length === 1")
        ->assertScript("!!document.querySelector('footer [data-test=\"theme-switch\"]')")
        ->assertScript("getComputedStyle(document.querySelector('[data-test=\"theme-switch\"]').parentElement).position !== 'fixed'")
        ->assertNoJavaScriptErrors();
})->with(['desktop', 'mobile']);

it('shows invoice field edges and a focus ring (#101)', function () {
    visit('/')
        // 1px edge in the darker field colour, not the pale divider colour
        ->assertScript("getComputedStyle(document.querySelector('.paper .field')).borderTopColor === 'rgb(122, 135, 162)'")
        ->click('#guest-from-name')
        ->assertScript("getComputedStyle(document.activeElement).outlineWidth === '2px'")
        ->assertScript("getComputedStyle(document.activeElement).outlineStyle === 'solid'")
        ->assertNoJavaScriptErrors();
});

it('shows one tax once in the form, and a tax per line only when the lines differ (#186)', function (string $device) {
    $page = ($device === 'mobile' ? visit('/')->on()->mobile() : visit('/'))->assertSee('Create your invoice');
    $visible = "[...document.querySelectorAll('.line > .sum.tax')].filter((e) => getComputedStyle(e).display !== 'none').length";

    $page->type('#guest-item-0', 'Design work')->type('#guest-rate-0', '220')
        ->select('[data-test=invoice-tax]', 'gst')
        ->click('Add line')
        ->assertScript($visible, 0)
        ->assertNoJavaScriptErrors();
})->with(['desktop', 'mobile']);
