<?php

/*
 * Only what differs from inertia-laravel's defaults: the pages live in
 * resources/js/Pages (capital P). macOS doesn't mind the case; Linux (CI, servers) does.
 */
return [
    'pages' => [
        'ensure_pages_exist' => false,
        'paths' => [resource_path('js/Pages')],
        'extensions' => ['js', 'jsx', 'svelte', 'ts', 'tsx', 'vue'],
    ],
];
