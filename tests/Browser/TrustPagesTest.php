<?php

use App\Models\User;

// The home page, Privacy, Terms, error pages and "Download my data", in a real browser

it('shows the home page and links to Privacy and Terms from the footer', function () {
    visit('/')
        ->assertSee('Free invoice generator')
        ->assertSee('No watermark')
        ->assertDontSee('Canadian sales tax')
        ->assertSee('Create your invoice')
        ->assertSee('How it works')
        ->assertSee('Is it really free?')
        ->click('Privacy')
        ->assertPathIs('/privacy')
        ->assertSee('Privacy Policy')
        ->assertSee('Security and breach response')
        ->assertSee('Retention, deletion and shutdown')
        ->assertSee('Office of the Privacy Commissioner of Canada')
        ->click('main a:has-text("Terms of Service")')
        ->assertPathIs('/terms')
        ->assertSee('Acceptable use')
        ->assertSee('If we stop operating InvoFlow')
        ->assertSee('Warranties and limits of liability')
        ->assertDontSee('InvoFlow is free while it is in early access')
        ->assertNoJavaScriptErrors();
});

it('shows the app error page for a missing page', function () {
    visit('/no-such-page')
        ->assertSee('Page not found')
        ->assertSee('Error 404')
        ->click('Home')
        ->assertPathIs('/')
        ->assertNoJavaScriptErrors();
});

it('shows the version and legal links in the signed-in footer, and offers the data download', function () {
    $this->actingAs(User::factory()->create());

    visit('/profile')
        ->assertSee('InvoFlow v'.config('app.version'))
        ->assertSee('Your data')
        ->assertAttribute('a:has-text("Download my data")', 'href', '/profile/export')
        ->assertNoJavaScriptErrors();
});
