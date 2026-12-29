<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">

        {{-- Search engines and link previews read these from the server (see App\Support\PageMeta) --}}
        @php($meta = array_merge(\App\Support\PageMeta::defaults(), $meta ?? []))
        <title inertia>{{ $meta['title'] }}</title>
        <meta name="description" content="{{ $meta['description'] }}">
        <meta name="robots" content="{{ $meta['robots'] }}">
        <link rel="canonical" href="{{ $meta['url'] }}">
        <meta property="og:type" content="website">
        <meta property="og:site_name" content="{{ config('app.name') }}">
        <meta property="og:locale" content="en_CA">
        <meta property="og:title" content="{{ $meta['title'] }}">
        <meta property="og:description" content="{{ $meta['description'] }}">
        <meta property="og:url" content="{{ $meta['url'] }}">
        <meta property="og:image" content="{{ $meta['image'] }}">
        <meta property="og:image:width" content="1200">
        <meta property="og:image:height" content="630">
        <meta name="twitter:card" content="summary_large_image">
        <link rel="icon" type="image/png" sizes="64x64" href="/favicon.png?v=3">
        <link rel="icon" type="image/svg+xml" sizes="any" href="/favicon.svg?v=3">
        <link rel="apple-touch-icon" href="/apple-touch-icon.png">

        {{-- Day / Night / Match device, applied before paint so night mode never flashes white.
             Signed in: the choice saved on the account. Otherwise the device, or a tap during this visit (resources/js/lib/theme.ts). --}}
        <script>
            (function () {
                var saved = @json(auth()->user()?->themePreference());
                var pref = saved;
                try {
                    localStorage.removeItem('involeaf-theme'); // the old per-browser choice
                    if (!pref) pref = sessionStorage.getItem('involeaf-theme');
                } catch (e) {}
                if (pref !== 'light' && pref !== 'dark') pref = 'system';
                var dark = pref === 'dark' || (pref === 'system' && matchMedia('(prefers-color-scheme: dark)').matches);
                var root = document.documentElement;
                root.dataset.theme = dark ? 'dark' : 'light';
                root.dataset.themePref = pref;
                root.dataset.themeStore = saved ? 'account' : 'visit';
                // The phone browser bar starts as the page's sky; the app refines it once the page paints (#134)
                var bar = document.createElement('meta');
                bar.name = 'theme-color';
                bar.content = dark ? '#1a2138' : '#d3eaff';
                document.head.appendChild(bar);
            })();
        </script>

        @vite(['resources/js/app.ts', "resources/js/Pages/{$page['component']}.vue"])
        @inertiaHead
        @env('testing')
            {{-- Browser tests: no motion, so elements are still when they get clicked --}}
            <style>*,*::before,*::after{transition:none!important;animation:none!important}::view-transition-group(*),::view-transition-old(*),::view-transition-new(*){animation:none!important}</style>
        @endenv
    </head>
    <body class="font-sans antialiased">
        @inertia
        @include('partials.boot')
    </body>
</html>
