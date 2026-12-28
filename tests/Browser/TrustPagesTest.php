<?php

use App\Models\User;

// The home page, Privacy, Terms, error pages and "Download my data", in a real browser

it('shows the home page and links to Privacy and Terms from the footer', function () {
    visit('/')
        ->assertSee('Free invoice generator')
        ->assertSee('No watermark')
        ->assertDontSee('Canadian sales tax')
        ->assertSee('Create your invoice')
        ->assertSee('How to make an invoice')
        ->assertSee('Is it really free?')
        ->click('Privacy')
        ->assertPathIs('/privacy')
        ->assertSee('Privacy Policy')
        ->assertSee('services we don’t control')
        ->assertSee('Office of the Privacy Commissioner of Canada')
        ->click('main a:has-text("Terms of Service")')
        ->assertPathIs('/terms')
        ->assertSee('Acceptable use')
        ->assertSee('Alberta law')
        ->assertNoJavaScriptErrors();

    visit('/register')->assertSee('you agree to the Terms and Privacy Policy');
});

it('shows the app error page for a missing page', function () {
    visit('/no-such-page')
        ->assertSee('Page not found')
        ->assertSee('Error 404')
        ->click('Home')
        ->assertPathIs('/')
        ->assertNoJavaScriptErrors();
});

it('shows the version and legal links in the account menu, and offers the data download', function () {
    $this->actingAs(User::factory()->create());

    visit('/profile')
        ->click('[data-test="account-menu"]')
        ->assertSee('InvoLeaf v'.config('app.version'))
        ->assertSee('Your data')
        ->assertAttribute('a:has-text("Download my data")', 'href', '/profile/export')
        ->assertNoJavaScriptErrors();
});

it('keeps the app version off public pages and shows it inside the app (#115)', function () {
    config(['app.version' => '9.9.9']);

    visit('/')->assertTitle('Free invoice generator · InvoLeaf')->assertDontSee('v9.9.9');
    visit('/pricing')->assertTitle('Invoicing software pricing · InvoLeaf')->assertDontSee('v9.9.9');
    visit('/login')->assertDontSee('v9.9.9');

    $this->actingAs(User::factory()->create());
    visit('/dashboard')->click('[data-test="account-menu"]')->assertSee('InvoLeaf v9.9.9');
});

it('uses the bundled fonts on every kind of page (#117)', function (string $path) {
    visit($path)
        ->assertScript("document.fonts.ready.then(() => document.fonts.check('16px \"Work Sans Variable\"'))")
        ->assertScript("getComputedStyle(document.body).fontFamily.startsWith('\"Work Sans Variable\"')")
        ->assertScript("performance.getEntriesByType('resource').every(r => !r.name.includes('fonts.g'))")
        ->assertNoJavaScriptErrors();
})->with(['/', '/login', '/pricing']);

it('draws the header logo once per visit, not on every page change (#128)', function () {
    visit('/')
        ->assertScript("!document.querySelector('header .logo-draw').classList.contains('drawn')")
        ->click('header a:has-text("Pricing")')
        ->assertPathIs('/pricing')
        ->assertScript("document.querySelector('header .logo-draw').classList.contains('drawn')")
        ->assertNoJavaScriptErrors();
});

it('fits the sign-in pages on one screen on a low laptop window', function (string $path) {
    visit($path)->resize(1440, 660)
        ->assertScript('document.documentElement.scrollHeight <= innerHeight')
        ->assertScript('(() => { const s = document.querySelector(".side"); return s.scrollHeight <= s.clientHeight; })()');
})->with(['/login', '/register', '/forgot-password']);
