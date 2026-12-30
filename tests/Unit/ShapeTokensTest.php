<?php

// Five radii, named layers, one backdrop and three button sizes (#121)

function markup(): array
{
    $files = [];
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(dirname(__DIR__, 2).'/resources/js')) as $f) {
        if (in_array($f->getExtension(), ['vue', 'ts'])) {
            $files[basename($f)] = file_get_contents($f);
        }
    }

    return $files;
}

it('uses only the five radii, the named layers and the one backdrop', function () {
    $bad = [];
    foreach (markup() as $name => $code) {
        preg_match_all('/(?<![\w-])(rounded(?:-[trblse]{1,2})?-(?:2xl|3xl|4xl|xs|\[[^\]]+\])|rounded(?=[\s"\'])|z-(?:\d+|\[[^\]]+\])|bg-black\/\d+|backdrop:bg-(?!backdrop)\S+)/', $code, $m);
        // The large corners hand-written in a <style> too: one-off 20, 22 and 28px crept in there
        preg_match_all('/border-radius: (?:1[7-9]|2[0-35-9]|3\d)px;/', $code, $css);
        foreach ([...$m[1], ...$css[0]] as $class) {
            $bad[] = "$name: $class";
        }
    }

    expect($bad)->toBe([]);
});

it('has no !important size overrides on buttons', function () {
    $bad = [];
    foreach (markup() as $name => $code) {
        if (preg_match_all('/btn-[a-z]+[^"]*?\b((?:h|min-h|px|text|rounded)-[^\s"]+!)/', $code, $m)) {
            foreach ($m[1] as $class) {
                $bad[] = "$name: $class";
            }
        }
    }

    expect($bad)->toBe([]);
});

it('uses the one side column width (#120)', function () {
    $bad = [];
    foreach (markup() as $name => $code) {
        // A page split into main and a fixed-width side column, either way round
        if (preg_match_all('/grid-cols-\[(?:\d+px_minmax\(0,1fr\)|minmax\(0,1fr\)_\d+px)\]/', $code, $m)) {
            foreach ($m[0] as $class) {
                $bad[] = "$name: $class";
            }
        }
    }

    expect($bad)->toBe([]);
});

it('takes every animation timing from the motion tokens, and has no unused breakpoint (#149)', function () {
    $css = file_get_contents(resource_path('css/app.css'))."\n".file_get_contents(resource_path('js/Components/invoice/paper.css'));
    foreach (glob(resource_path('js/{Components,Components/*,Layouts,Pages,Pages/*}/*.vue'), GLOB_BRACE) as $vue) {
        $css .= "\n".(preg_match('#<style[^>]*>(.*?)</style>#s', file_get_contents($vue), $m) ? $m[1] : '');
    }
    preg_match_all('/animation:[^;]*;/', $css, $rules);
    $raw = array_values(array_filter($rules[0], fn ($r) => preg_match('/(?<![\w-])\d*\.?\d+m?s\b/', preg_replace('/var\([^)]*\)/', '', $r))));

    expect($raw)->toBe([])
        ->and($css)->not->toContain('--breakpoint-xs');
});
