<?php

// The free invoice generator (the home page) keeps the visitor's draft in their own browser

it('keeps a guest invoice after a reload and clears it on start new', function () {
    $page = visit('/')
        ->type('input[autocomplete="section-sender organization"]', 'Guest Studio')
        ->type('input[placeholder="e.g. Design services"]', 'Logo design')
        ->wait(1) // the draft is saved shortly after typing stops
        ->refresh()
        ->assertValue('input[autocomplete="section-sender organization"]', 'Guest Studio')
        ->assertValue('input[placeholder="e.g. Design services"]', 'Logo design');

    $page->click('Start new invoice')
        ->click('Clear and start new')
        ->assertValue('input[autocomplete="section-sender organization"]', '')
        ->wait(1)
        ->refresh()
        ->assertValue('input[autocomplete="section-sender organization"]', '')
        ->assertNoJavaScriptErrors();
});

it('fills the due date from payment terms and shows the balance after an amount discount and a payment', function (string $device) {
    // Resolve the page once: each call on a pending mobile page would open a new one.
    $page = ($device === 'mobile' ? visit('/')->on()->mobile() : visit('/'))->assertSee('Create your invoice');

    $page->type('#guest-date', '2026-12-01')
        ->select('#guest-terms', 'Net 30')
        ->assertValue('#guest-due', '2026-12-31')
        ->type('input[placeholder="e.g. Design services"]', 'Logo design')
        ->type('input[placeholder="0.00"]', '200')
        ->select('select[aria-label="Discount type"]', 'amount')
        ->type('#guest-discount', '20')
        ->type('input[aria-describedby="guest-paid-help"]', '50')
        ->click('button[aria-controls="guest-more-fields"]')
        ->type('textarea[autocomplete="section-client shipping street-address"]', 'Dock 4')
        ->assertSeeIn('#guest-preview', 'Net 30')
        ->assertSeeIn('#guest-preview', 'Dock 4')
        ->assertSeeIn('#guest-preview', '−$20.00')
        ->assertSeeIn('#guest-preview', 'Amount paid')
        ->assertSeeIn('#guest-preview', 'Balance due')
        ->assertSeeIn('#guest-preview .text-lg.num', '$130.00'); // the amount due card shows the balance

    $page->select('#guest-terms', 'Custom…')
        ->type('input[placeholder="e.g. 50% upfront"]', 'Half upfront')
        ->assertSeeIn('#guest-preview', 'Half upfront')
        ->assertNoJavaScriptErrors();
})->with(['desktop', 'mobile']);
