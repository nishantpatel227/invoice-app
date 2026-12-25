<?php

// One brand navy, and the brand colour file kept in step with the app (#102)

function tokens(string $css, string $selector): array
{
    $start = strpos($css, $selector.' {');
    $body = substr($css, $start, strpos($css, "\n}", $start) - $start);
    preg_match_all('/^\s*(--[\w-]+):\s*([^;]+);/m', $body, $m);

    return array_combine($m[1], $m[2]);
}

it('uses #0f1f56 as the one navy for text and the logo wordmark', function () {
    $app = file_get_contents(dirname(__DIR__, 2).'/resources/css/app.css');

    // The navy is written once, as --navy, and text points to it (#118)
    expect(tokens($app, ':root')['--navy'])->toBe('#0f1f56')
        ->and(tokens($app, ':root')['--foreground'])->toBe('var(--navy)')
        ->and(substr_count(strtolower($app), '#0f1f56'))->toBe(1)
        ->and(file_get_contents(dirname(__DIR__, 2).'/resources/js/Components/InvoLeafLogo.vue'))->toContain('fill-[#0f1f56]')
        ->and(strtolower(file_get_contents(dirname(__DIR__, 2).'/design/involeaf-logo/logo.svg')))->toContain('#0f1f56');
});

it('keeps design/involeaf-logo/colors.css in step with app.css', function () {
    $root = dirname(__DIR__, 2);
    $app = file_get_contents($root.'/resources/css/app.css');
    $brand = file_get_contents($root.'/design/involeaf-logo/colors.css');

    foreach ([':root', "[data-theme='dark']"] as $selector) {
        $appTokens = tokens($app, $selector);
        foreach (tokens($brand, $selector) as $name => $value) {
            expect($appTokens[$name] ?? null)->toBe($value, "$selector $name differs: run node design/involeaf-logo/build-colors.mjs");
        }
    }
});

it('has no trace of the old logo navy #232c42', function () {
    $root = dirname(__DIR__, 2);
    $files = [
        ...glob($root.'/resources/css/*.css'),
        ...glob($root.'/resources/js/Components/*.vue'),
        ...glob($root.'/resources/views/**/*.blade.php'),
        ...glob($root.'/design/involeaf-logo/*.{svg,css}', GLOB_BRACE),
    ];

    foreach ($files as $file) {
        expect(stripos(file_get_contents($file), '232c42'))->toBeFalse(basename($file).' still uses #232c42');
    }
});
