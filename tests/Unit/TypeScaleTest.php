<?php

// One type scale (#119): no one-off pixel sizes in the markup, nothing under 12px but the phone tab bar

it('uses only the type scale in the markup', function () {
    $offenders = [];
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(dirname(__DIR__, 2).'/resources/js'));
    foreach ($it as $file) {
        if (! in_array($file->getExtension(), ['vue', 'ts'])) {
            continue;
        }
        preg_match_all('/\btext-\[(\d+(?:\.\d+)?)(px|rem)\]/', file_get_contents($file), $m, PREG_SET_ORDER);
        foreach ($m as [$class]) {
            // The phone tab bar's labels and counts are the one exception, at 11px
            if ($class === 'text-[11px]' && str_ends_with($file, 'AuthenticatedLayout.vue')) {
                continue;
            }
            $offenders[] = basename($file).': '.$class;
        }
    }

    expect($offenders)->toBe([]);
});

it('keeps field errors at 14px and caps the scale at 28px', function () {
    $css = file_get_contents(dirname(__DIR__, 2).'/resources/css/app.css');

    expect($css)->toMatch('/\.err \{\s*@apply mt-1\.5 text-sm/')
        ->toContain('--text-3xl: 1.75rem;')
        ->toContain('--text-4xl: initial;');
});
