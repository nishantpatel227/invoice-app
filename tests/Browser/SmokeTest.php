<?php

use App\Models\Invoice;
use App\Models\User;
use Database\Seeders\DemoSeeder;

// Real pages in a real browser (Playwright). Needs `npm run build` first.

beforeEach(fn () => $this->seed(DemoSeeder::class));

it('signs in', function () {
    visit('/login')
        ->type('email', 'demo@invoflow.test')
        ->type('password', 'password')
        ->press('Sign in')
        ->assertPathIs('/dashboard')
        ->assertSee('Overdue')
        ->assertNoJavaScriptErrors();
});

it('opens every main page without errors', function () {
    $this->actingAs(User::where('email', 'demo@invoflow.test')->first());

    visit(['/dashboard', '/invoices', '/invoices/create', '/estimates', '/clients', '/recurring', '/products', '/reports', '/settings/business', '/activity', '/trash', '/team', '/profile'])
        ->assertNoSmoke();
});

it('shows the client their invoice', function () {
    $invoice = Invoice::where('status', 'sent')->where('amount_paid', '>', 0)->firstOrFail();

    visit($invoice->publicUrl())
        ->assertSee($invoice->invoice_number)
        ->assertSee('Balance due')
        ->assertNoJavaScriptErrors();
});

it('works on a phone in dark mode', function () {
    $this->actingAs(User::where('email', 'demo@invoflow.test')->first());

    visit('/invoices')->on()->mobile()->inDarkMode()
        ->assertSee('Invoices')
        ->assertNoJavaScriptErrors();
});

it('keeps the sidebar to the everyday pages and the rest in the account menu', function () {
    $this->actingAs(User::where('email', 'demo@invoflow.test')->first());

    visit('/dashboard')->on()->desktop()
        ->assertSee('Overdue') // the page has drawn (assertSeeIn doesn't wait)
        ->assertSeeIn('aside nav', 'Invoices')
        ->assertSeeIn('aside nav', 'Expenses')
        ->assertSeeIn('aside nav', 'Clients')
        ->assertDontSeeIn('aside nav', 'Estimates')
        ->assertDontSeeIn('aside nav', 'Trash')
        ->click('@account-menu')
        ->click('[role=menuitem]:has-text("Estimates")')
        ->assertPathIs('/estimates')
        ->assertNoJavaScriptErrors();
});

it('reaches every page from the phone’s Me sheet', function () {
    $this->actingAs(User::where('email', 'demo@invoflow.test')->first());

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
