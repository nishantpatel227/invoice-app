<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">

        <title inertia>{{ config('app.name', 'InvoFlow') }}</title>
        <link rel="icon" type="image/png" href="/favicon.png">

        {{-- Day / Night / Match device, applied before paint so night mode never flashes white --}}
        <script>
            (function () {
                var pref = localStorage.getItem('invoflow-theme') || 'system';
                var dark = pref === 'dark' || (pref === 'system' && matchMedia('(prefers-color-scheme: dark)').matches);
                document.documentElement.dataset.theme = dark ? 'dark' : 'light';
            })();
        </script>

        @vite(['resources/js/app.ts', "resources/js/Pages/{$page['component']}.vue"])
        @inertiaHead
        @env('testing')
            {{-- Browser tests: no motion, so elements are still when they get clicked --}}
            <style>*,*::before,*::after{transition:none!important;animation:none!important}</style>
        @endenv
    </head>
    <body class="font-sans antialiased">
        @inertia
    </body>
</html>
