<?php

namespace App\Http\Controllers;

use Illuminate\Http\Response;

class SeoController extends Controller
{
    /** Public pages for search engines. */
    public const PUBLIC_PATHS = ['/', '/pricing', '/privacy', '/terms'];

    public function sitemap(): Response
    {
        $urls = collect(self::PUBLIC_PATHS)
            ->map(fn (string $path) => '  <url><loc>'.e(url($path)).'</loc></url>')
            ->implode("\n");

        return response(
            "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<urlset xmlns=\"http://www.sitemaps.org/schemas/sitemap/0.9\">\n{$urls}\n</urlset>\n",
            200,
            ['Content-Type' => 'application/xml; charset=UTF-8'],
        );
    }

    /**
     * Keep crawlers out of private links (invoice links sent to clients, invitations,
     * password resets). Signed-in pages need an account anyway and are marked noindex.
     */
    public function robots(): Response
    {
        $lines = [
            'User-agent: *',
            'Disallow: /i/',
            'Disallow: /portal/',
            'Disallow: /team-invitations/',
            'Disallow: /reset-password/',
            'Disallow: /email/',
            '',
            'Sitemap: '.url('/sitemap.xml'),
        ];

        return response(implode("\n", $lines)."\n", 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }
}
