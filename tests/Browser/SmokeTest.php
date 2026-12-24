<?php

use App\Models\Invoice;
use App\Models\User;
use Database\Seeders\DemoSeeder;

// Real pages in a real browser (Playwright). Needs `npm run build` first.

beforeEach(fn () => $this->seed(DemoSeeder::class));

it('signs in', function () {
    visit('/login')
        ->type('email', 'demo@involeaf.test')
        ->type('password', 'password')
        ->press('Sign in')
        ->assertPathIs('/dashboard')
        ->assertSee('Overdue')
        ->assertNoJavaScriptErrors();
});

it('opens every main page without errors', function () {
    $this->actingAs(User::where('email', 'demo@involeaf.test')->first());

    visit(['/dashboard', '/invoices', '/invoices/create', '/estimates', '/clients', '/recurring', '/products', '/reports', '/settings/business', '/activity', '/trash', '/team', '/profile'])
        ->assertNoSmoke();
});

it('has no accessibility problems on the main pages', function (string $path) {
    $this->actingAs(User::where('email', 'demo@involeaf.test')->first());

    // Once the page has finished fading in; 2 = moderate and worse
    visit($path)->wait(1)->assertNoAccessibilityIssues(2);
})->with(['/dashboard', '/invoices', '/invoices/create', '/clients/1', '/recurring', '/reports', '/settings/business', '/activity']);

it('works from the keyboard: skips the menu, lists the shortcuts and saves an invoice', function () {
    $this->actingAs(User::where('email', 'demo@involeaf.test')->first());
    $count = Invoice::count();

    visit('/invoices/create')
        ->assertScript("document.querySelector('a').innerText", 'Skip to content')
        ->keys('html > body', 'Control+/')
        ->assertSee('Keyboard shortcuts')
        ->keys('[role=dialog]', 'Escape')
        ->click('[data-test="bill-typed"]')
        ->type('#e-to-name', 'Keyboard Kay')
        ->type('[aria-label="Line 1 description"]', 'Typing')
        ->type('[aria-label="Line 1 rate"]', '10')
        ->keys('[aria-label="Line 1 rate"]', 'Control+s')
        ->assertSee('Timeline')
        ->assertSee('Keyboard Kay')
        ->assertNoJavaScriptErrors();

    expect(Invoice::count())->toBe($count + 1)
        ->and(Invoice::latest('id')->first()->status)->toBe('draft');
});

it('shows the client their invoice', function () {
    $invoice = Invoice::where('status', 'sent')->where('amount_paid', '>', 0)->firstOrFail();

    visit($invoice->publicUrl())
        ->assertSee($invoice->invoice_number)
        ->assertSee('Balance due')
        ->assertNoJavaScriptErrors();
});

it('works on a phone in dark mode', function () {
    $this->actingAs(User::where('email', 'demo@involeaf.test')->first());

    visit('/invoices')->on()->mobile()->inDarkMode()
        ->assertSee('Invoices')
        ->assertNoJavaScriptErrors();
});

it('groups the work pages in the sidebar and keeps settings in the account menu', function () {
    $this->actingAs(User::where('email', 'demo@involeaf.test')->first());

    visit('/dashboard')->on()->desktop()
        ->assertSee('Overdue')
        ->assertVisible('aside nav a[href$="/invoices"]')
        ->assertVisible('aside nav a[href$="/expenses"]')
        ->assertVisible('aside nav a[href$="/clients"]')
        ->assertSeeIn('aside > nav', 'Sales')
        ->assertDontSeeIn('aside > nav', 'Trash')
        ->click('@account-menu')
        ->assertVisible('[role=menuitem]:has-text("Trash")')
        ->keys('[role=menu]', 'Escape')
        ->click('aside nav a:has-text("Estimates")')
        ->assertPathIs('/estimates')
        ->assertNoJavaScriptErrors();
});

it('reaches every page from the phone’s Me sheet', function () {
    $this->actingAs(User::where('email', 'demo@involeaf.test')->first());

    // Resolve the page once: each call on a pending mobile page would open a new one.
    $page = visit('/dashboard')->on()->mobile();
    $page->assertSeeIn('nav.tabbar', 'Expenses')
        ->click('nav.tabbar button:has-text("Me")')
        ->assertSeeIn('[role=dialog][aria-label="Me"]', 'Clients')
        ->assertSeeIn('[role=dialog][aria-label="Me"]', 'Reports')
        ->assertSeeIn('[role=dialog][aria-label="Me"]', 'Trash')
        ->click('[role=dialog][aria-label="Me"] a:has-text("Estimates")')
        ->assertPathIs('/estimates')
        ->assertNoJavaScriptErrors();
});

it('lets a new account close the getting-started card and keep the dashboard', function () {
    $this->actingAs(User::factory()->create());

    $page = visit('/dashboard')
        ->assertSee('Send your first invoice')
        ->assertSee('Overdue')
        ->click('@dismiss-welcome')
        ->assertDontSee('Send your first invoice')
        ->assertSee('Overdue');

    // Closed stays closed on the next visit
    $page->navigate('/dashboard')
        ->assertSee('Overdue')
        ->assertDontSee('Send your first invoice')
        ->assertNoJavaScriptErrors();
});
