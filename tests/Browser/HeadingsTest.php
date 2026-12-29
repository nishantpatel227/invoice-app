<?php

use App\Models\Client;
use App\Models\Invoice;
use App\Models\User;
use Database\Seeders\DemoSeeder;

// One h1 per page (#150), on phones and desktop: none missing, none doubled

beforeEach(fn () => $this->seed(DemoSeeder::class));

it('has exactly one h1 on each page', function (string $path, bool $signedIn, string $device) {
    if ($signedIn) {
        $this->actingAs(User::where('email', 'demo@involeaf.test')->first());
    }
    $path = str_replace('{doc}', Invoice::where('status', 'sent')->firstOrFail()->publicUrl(), $path);

    $page = visit($path);
    $device === 'mobile' && $page->on()->mobile();

    // Read out: in the accessibility tree (not display:none or aria-hidden), visually hidden allowed
    $page->assertScript("[...document.querySelectorAll('h1')].filter((h) => h.getClientRects().length && !h.closest('[aria-hidden=true]')).length === 1");
})->with([
    'home' => ['/', false], 'pricing' => ['/pricing', false], 'sign in' => ['/login', false], 'privacy' => ['/privacy', false],
    'client invoice' => ['{doc}', false], 'dashboard' => ['/dashboard', true], 'invoices' => ['/invoices', true], 'profile' => ['/profile', true],
])->with(['desktop', 'mobile']);

it('gives every top bar button its full width beside a long name', function (int $width) {
    $user = User::factory()->create();
    $client = Client::factory()->create(['team_id' => $user->currentTeam->id, 'name' => 'Northern Lights Property Management and Restoration']);
    $this->actingAs($user);

    foreach (['/settings/billing', "/clients/{$client->id}"] as $url) {
        $page = visit($url)->resize($width, 900);
        expect($page->script(<<<'JS'
            [...document.querySelectorAll('header > *')].filter((e) => e.offsetWidth)
                .filter((e) => (e.matches('.btn-icon') && e.offsetWidth < 40) || [e, ...e.querySelectorAll('.truncate')].some((x) => x.matches('.btn-primary, .hdr-search .truncate') && x.scrollWidth > x.clientWidth)
                    || e.getBoundingClientRect().right > innerWidth)
                .map((e) => e.getAttribute('aria-label') ?? e.textContent.trim())
            JS))->toBe([], $url);
        $page->screenshot(filename: 'topbar-'.basename($url)."-{$width}");
    }
})->with([320, 390, 768, 1024, 1280]);

it('keeps the footer at the bottom of the screen when a page is short', function (int $width, int $height) {
    $doc = Invoice::where('status', 'sent')->firstOrFail();

    foreach (['/no-such-page', '/terms', '/pricing', '/login', $doc->publicUrl(), $doc->client->portalUrl()] as $i => $url) {
        $page = visit($url)->resize($width, $height);
        // The sign-in page keeps its own margin under the links
        expect($page->script("Math.round(document.querySelector('footer').getBoundingClientRect().bottom - innerHeight)"))->toBeGreaterThanOrEqual($url === '/login' ? -24 : 0, $url);
        $page->screenshot(filename: "footer-{$i}-{$width}");
    }
})->with([[320, 900], [390, 1400], [768, 1600], [1920, 2600]]);
