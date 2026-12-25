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
        foreach ($m[1] as $class) {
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
