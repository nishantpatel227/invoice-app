<?php

use App\Models\Invoice;
use App\Models\User;
use Database\Seeders\DemoSeeder;

// On phones, every button, switch, tab, field and page link is at least 44px tall (#124).
// A number box with chevrons (#155) counts as one target: the 44px box you type in; its chevrons are a shortcut beside it.

beforeEach(fn () => $this->seed(DemoSeeder::class));

const SMALL_TARGETS = <<<'JS'
    (() => [...document.querySelectorAll('button, select, input:not([type=hidden]):not([type=checkbox]):not([type=radio]), [role=switch], [role=tab], a.btn-primary, a.btn-secondary, a.btn-ghost, a.btn-duo, a.btn-icon, a.pg, nav a, .step')]
        .filter((el) => !el.matches('[data-nudge], .step > input'))
        .filter((el) => { const r = el.getBoundingClientRect(); const s = getComputedStyle(el); return r.width > 0 && r.height > 0 && s.visibility !== 'hidden' && !el.closest('[aria-hidden=true], [data-paper], .sr-only'); })
        .filter((el) => el.getBoundingClientRect().height < 43.5)
        .map((el) => (el.getAttribute('aria-label') || el.textContent.trim().slice(0, 24) || el.tagName) + ' ' + Math.round(el.getBoundingClientRect().height)))()
    JS;

it('keeps tap targets at 44px on phones', function (string $path, bool $signedIn) {
    if ($signedIn) {
        $this->actingAs(User::where('email', 'demo@involeaf.test')->first());
    }
    $path = str_replace('{doc}', Invoice::where('status', 'sent')->firstOrFail()->publicUrl(), $path);

    $small = visit($path)->on()->mobile()->script(SMALL_TARGETS);

    expect($small)->toBe([]);
})->with([
    'home' => ['/', false], 'pricing' => ['/pricing', false], 'sign in' => ['/login', false], 'client invoice' => ['{doc}', false],
    'dashboard' => ['/dashboard', true], 'invoices' => ['/invoices', true], 'clients' => ['/clients', true],
    'new invoice' => ['/invoices/create', true], 'business settings' => ['/settings/business', true], 'reports' => ['/reports', true],
]);
