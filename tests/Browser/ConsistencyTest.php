<?php

use App\Models\Client;
use App\Models\Estimate;
use App\Models\Invoice;
use App\Models\User;
use Database\Seeders\DemoSeeder;

// "Consistency is the key motto": the same thing looks, sits and behaves the same on every page (docs/brand-guideline.md)

/** Every signed-in page, with one invoice, estimate and client opened. */
function appPages(): array
{
    $invoice = Invoice::where('status', 'sent')->whereNotNull('client_id')->firstOrFail();

    return ['/dashboard', '/invoices', "/invoices/{$invoice->id}", '/estimates', '/estimates/'.Estimate::firstOrFail()->id, '/clients',
        "/clients/{$invoice->client_id}", '/clients/create', '/products', '/expenses', '/recurring', '/reports', '/activity', '/trash', '/team',
        '/profile', '/settings/business', '/settings/billing'];
}

const LOOKS = <<<'JS'
    (() => {
        const seen = (e) => e.offsetWidth && e.offsetHeight && !e.closest('[aria-hidden=true], [data-paper], .sr-only');
        const all = (s) => [...document.querySelectorAll(s)].filter(seen);
        const name = (e) => (e.getAttribute('aria-label') || e.textContent.trim()).slice(0, 24);
        const phone = innerWidth < 768, stack = phone ? 16 : 24, wrong = [];
        const cards = all('main .panel, main .sheet');
        for (const card of cards) {
            const a = card.getBoundingClientRect();
            if (getComputedStyle(card).borderRadius !== '16px') wrong.push('corner ' + getComputedStyle(card).borderRadius + ': ' + name(card));
            const heading = card.querySelector('h2.ct');
            if (heading && seen(heading) && Math.abs(heading.getBoundingClientRect().left - a.left - 1 - stack) > 2) wrong.push('card title ' + Math.round(heading.getBoundingClientRect().left - a.left) + 'px in: ' + name(heading));
            const next = card.nextElementSibling;
            if (!next || !cards.includes(next)) continue;
            const b = next.getBoundingClientRect();
            const gap = Math.round(b.top >= a.bottom - 1 ? b.top - a.bottom : b.left - a.right);
            if (gap >= 0 && gap < 100 && gap !== stack) wrong.push('gap ' + gap + ' after: ' + name(card));
        }
        const main = all('main .btn-primary').map(name);
        main.filter((n, i) => main.indexOf(n) !== i).forEach((n) => wrong.push('same button twice: ' + n));
        if (document.documentElement.scrollWidth > innerWidth) wrong.push('scrolls sideways');
        return wrong;
    })()
    JS;

it('keeps the same gaps, corners and card titles on every page', function (int $width) {
    $this->seed(DemoSeeder::class);
    $this->actingAs(User::where('email', 'demo@involeaf.test')->first());
    $wrong = [];
    foreach (appPages() as $url) {
        $wrong[$url] = visit($url)->resize($width, 900)->script(LOOKS);
    }
    expect(array_filter($wrong))->toBe([]);
})->with([390, 1280]);

it('shows one New button when a list is empty', function (int $width) {
    $user = User::factory()->create();
    $user->currentTeam->forceFill(['trial_ends_at' => now()->addDays(10)])->save();
    $this->actingAs($user);
    foreach (['/invoices', '/estimates', '/clients', '/products', '/expenses'] as $url) {
        $buttons = visit($url)->resize($width, 900)->script("[...document.querySelectorAll('main .btn-primary')].filter((e) => e.offsetWidth).length");
        expect($buttons)->toBe(1, $url);
    }
})->with([390, 1280]);

it('makes one copy, however fast you click', function () {
    $this->seed(DemoSeeder::class);
    $this->actingAs(User::where('email', 'demo@involeaf.test')->first());
    $invoice = Invoice::where('status', 'sent')->firstOrFail();
    $before = Invoice::count();

    $page = visit("/invoices/{$invoice->id}");
    $page->click('[aria-label="More actions"]');
    $page->script("(() => { const i = [...document.querySelectorAll('.menu-i')].find((e) => e.textContent.trim() === 'Duplicate'); i.click(); i.click(); })()");
    $page->assertPathContains('/edit');
    expect(Invoice::count())->toBe($before + 1);

    $clients = Client::count();
    $page = visit('/clients/create');
    $page->fill('#c-name', 'Double Click Ltd');
    $page->script("(() => { const b = [...document.querySelectorAll('main button[type=submit]')].find((e) => e.offsetWidth); b.click(); b.click(); })()");
    $page->assertSee('Double Click Ltd');
    $page->wait(0.5);
    expect(Client::count())->toBe($clients + 1);

    $page = visit('/recurring');
    $page->click('.panel [aria-haspopup=menu]');
    $invoices = Invoice::count();
    $page->script("(() => { const i = [...document.querySelectorAll('.menu-i')].find((e) => e.textContent.includes('next one now')); i.click(); i.click(); })()");
    $page->assertPathContains('/invoices/');
    $page->wait(0.5);
    expect(Invoice::count())->toBe($invoices + 1);
});
