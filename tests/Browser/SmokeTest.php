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
