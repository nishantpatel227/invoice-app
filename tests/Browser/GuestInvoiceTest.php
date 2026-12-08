<?php

// The free invoice generator keeps the visitor's draft in their own browser

it('keeps a guest invoice after a reload and clears it on start new', function () {
    $page = visit('/free-invoice-generator')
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
