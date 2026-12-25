<?php

// Hover effects only on devices that hover, so they never stick after a tap on a phone (#125)

it('keeps hand-written :hover rules inside @media (hover: hover)', function () {
    $root = dirname(__DIR__, 2);
    $files = [$root.'/resources/css/app.css', $root.'/resources/js/Components/invoice/paper.css'];
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/resources/js')) as $f) {
        if ($f->getExtension() === 'vue' && str_contains(file_get_contents($f), '<style')) {
            $files[] = (string) $f;
        }
    }

    // Allowed: undoing hover for reduced motion, a paired field raised while hovered or focused, and options in an open list
    $allowed = ['.fab:hover', '.paper .pair .field:is(:hover, :focus)', '.paper option:is(:hover, :focus)'];
    $bad = [];
    foreach ($files as $file) {
        $stack = [];
        $buffer = '';
        foreach (str_split(file_get_contents($file)) as $ch) {
            if ($ch === '{') {
                $selector = trim(substr($buffer, strrpos($buffer, ';') === false ? 0 : strrpos($buffer, ';') + 1));
                $selector = trim(preg_replace('/^.*}\s*/s', '', $selector));
                $inHover = in_array(true, array_map(fn ($s) => str_contains($s, '(hover: hover)'), $stack), true);
                if (str_contains($selector, ':hover') && ! $inHover && ! in_array($selector, $allowed, true)) {
                    $bad[] = basename($file).': '.$selector;
                }
                $stack[] = $selector;
                $buffer = '';
            } elseif ($ch === '}') {
                array_pop($stack);
                $buffer = '';
            } else {
                $buffer .= $ch;
            }
        }
    }

    expect($bad)->toBe([]);
});
