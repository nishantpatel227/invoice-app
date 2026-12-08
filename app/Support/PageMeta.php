<?php

namespace App\Support;

/**
 * What search engines and link previews (Slack, LinkedIn, iMessage…) see for a page.
 * Rendered on the server in app.blade.php, because preview crawlers don't run JavaScript.
 * Pages without it get the defaults below and are marked noindex.
 */
class PageMeta
{
    /** @return array{title: string, description: string, url: string, image: string, robots: string} */
    public static function defaults(): array
    {
        return [
            'title' => (string) config('app.name'),
            'description' => 'Invoicing for freelancers and small businesses in Canada.',
            'url' => url()->current(),
            'image' => asset('images/og-image.png'),
            'robots' => 'noindex',
        ];
    }

    /**
     * A public page that search engines may index.
     *
     * @return array{title: string, description: string, url: string, image: string, robots: string}
     */
    public static function page(string $title, string $description, string $path): array
    {
        return [
            ...self::defaults(),
            'title' => $title.' · '.config('app.name'),
            'description' => $description,
            'url' => url($path),
            'robots' => 'index, follow',
        ];
    }
}
