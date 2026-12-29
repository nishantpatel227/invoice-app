<?php

use App\Models\User;
use Database\Seeders\DemoSeeder;

// One logo everywhere: the same drawing on load and the same leaf sway on hover, wherever it's shown.

beforeEach(function () {
    $this->seed(DemoSeeder::class);
    $this->user = User::where('email', 'demo@involeaf.test')->first();
});

/** Point at a logo and read its leaf's animation, with the motion that tests switch off back on. */
function leafOnHover($page, string $logo): string
{
    $page->script("document.querySelectorAll('style').forEach(s => s.textContent.startsWith('*,*::before') && s.remove())");
    $page->hover($logo);

    return $page->script("getComputedStyle(document.querySelector('{$logo} .leaf')).animationName");
}

it('draws on load and sways on hover in the side menu, open and collapsed', function () {
    $this->actingAs($this->user);
    $page = visit('/dashboard')->resize(1280, 900);
    $page->assertScript("!document.querySelector('aside .logo-draw').classList.contains('drawn')");
    expect(leafOnHover($page, 'aside .logo-draw'))->toContain('sway');

    $page->click('[aria-label="Collapse sidebar"]')->assertPresent('aside .logo-draw[viewBox="8 3 51 57"]');
    expect(leafOnHover($page, 'aside .logo-draw'))->toContain('sway');
    // Once per visit: moving to another page doesn't draw it again
    $page->click('aside a[href$="/invoices"]')->assertPathIs('/invoices')
        ->assertScript("document.querySelector('aside .logo-draw').classList.contains('drawn')")
        ->assertNoJavaScriptErrors();
});

it('draws in the top bar on a phone', function () {
    $this->actingAs($this->user);
    visit('/dashboard')->resize(390, 844)
        ->assertVisible('header .logo-draw')
        ->assertScript("!document.querySelector('header .logo-draw').classList.contains('drawn')")
        ->assertScript('document.documentElement.scrollWidth <= innerWidth');
});

it('sways in the footers and headers of public and client pages', function () {
    $home = visit('/')->resize(1280, 900);
    expect(leafOnHover($home, 'header .logo-draw'))->toContain('sway')
        ->and(leafOnHover($home, 'footer .logo-draw'))->toContain('sway');
    $home->assertNoJavaScriptErrors();

    expect(leafOnHover(visit('/login')->resize(1280, 900), 'header .logo-draw'))->toContain('sway');
});

it('shows the same logo in the browser tab', function () {
    preg_match('/fill-rule="evenodd"\s+class="[^"]+"\s+d="([^"]+)"/', file_get_contents(resource_path('js/Components/InvoLeafMark.vue')), $m);
    expect($m[1])->not->toBeEmpty()
        ->and(file_get_contents(public_path('favicon.svg')))->toContain($m[1])
        ->and(file_get_contents(resource_path('js/Components/InvoLeafLogo.vue')))->toContain($m[1]);
});
