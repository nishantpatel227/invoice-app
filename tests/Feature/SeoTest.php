<?php

use App\Models\User;

// What search engines and link previews see: page tags, sitemap and robots.txt

it('gives the home page a title, description and social preview on the server', function () {
    $html = $this->get('/')->assertOk()->getContent();

    expect($html)
        ->toContain('<title inertia>Free Invoice Generator for Canada · InvoFlow</title>')
        ->toContain('<meta name="description" content="Make a professional invoice')
        ->toContain('<meta name="robots" content="index, follow">')
        ->toContain('<link rel="canonical" href="'.url('/').'">')
        ->toContain('<meta property="og:image" content="'.asset('images/og-image.png').'">')
        ->toContain('<meta name="twitter:card" content="summary_large_image">');
});

it('lets search engines index the legal pages', function (string $path, string $title) {
    expect($this->get($path)->getContent())
        ->toContain("<title inertia>{$title} · InvoFlow</title>")
        ->toContain('<meta name="robots" content="index, follow">');
})->with([
    ['/privacy', 'Privacy Policy'],
    ['/terms', 'Terms of Service'],
]);

it('keeps sign-in and signed-in pages out of search results', function () {
    expect($this->get('/login')->getContent())->toContain('<meta name="robots" content="noindex">');
    expect($this->actingAs(User::factory()->create())->get('/dashboard')->getContent())
        ->toContain('<meta name="robots" content="noindex">');
});

it('lists the public pages in the sitemap', function () {
    $this->get('/sitemap.xml')
        ->assertOk()
        ->assertHeader('Content-Type', 'application/xml; charset=UTF-8')
        ->assertSee('<loc>'.url('/').'</loc>', false)
        ->assertSee('<loc>'.url('/privacy').'</loc>', false)
        ->assertSee('<loc>'.url('/terms').'</loc>', false)
        ->assertDontSee('/dashboard', false);
});

it('keeps crawlers out of private links and points them to the sitemap', function () {
    $robots = $this->get('/robots.txt')->assertOk()->assertHeader('Content-Type', 'text/plain; charset=UTF-8')->getContent();

    expect($robots)
        ->toContain('Disallow: /i/')
        ->toContain('Disallow: /portal/')
        ->toContain('Disallow: /team-invitations/')
        ->toContain('Sitemap: '.url('/sitemap.xml'))
        ->not->toContain("Disallow: /\n");
});

it('has a social preview image of the right size', function () {
    [$width, $height] = getimagesize(public_path('images/og-image.png'));

    expect([$width, $height])->toBe([1200, 630]);
});
