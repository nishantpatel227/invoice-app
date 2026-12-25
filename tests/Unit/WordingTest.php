<?php

use Symfony\Component\Finder\Finder;

// Wording rules from docs/brand-guideline.md (Voice), checked in the text people see: Vue templates and strings,
// Blade views and PHP strings. Comments are left out.

/** Every non-comment line of the app's own Vue, TS, Blade and PHP files: [file:line => text] */
function shownLines(): array
{
    static $lines;
    if ($lines !== null) {
        return $lines;
    }
    $lines = [];
    $finder = Finder::create()->files()->in([resource_path('js'), resource_path('views'), app_path()])
        ->name(['*.vue', '*.ts', '*.php'])->notPath(['__tests__', 'actions', 'routes', 'wayfinder']);
    foreach ($finder as $file) {
        $text = $file->getContents();
        // Drop block comments (/* */, <!-- -->, {{-- --}}) but keep line numbers
        $text = preg_replace_callback('#/\*.*?\*/|<!--.*?-->|\{\{--.*?--\}\}#s', fn ($m) => str_repeat("\n", substr_count($m[0], "\n")), $text);
        foreach (explode("\n", $text) as $i => $line) {
            if (preg_match('#^\s*(//|\*|\#)#', $line)) {
                continue;
            }
            $lines[$file->getRelativePathname().':'.($i + 1)] = preg_replace('#\s//\s.*$#', '', $line);
        }
    }

    return $lines;
}

function linesMatching(string $pattern): array
{
    return array_keys(array_filter(shownLines(), fn ($line) => preg_match($pattern, $line)));
}

it('calls the paid plan Pro (#137)', function () {
    expect(linesMatching('/\b[Pp]aid plan\b/'))->toBe([]);
});

it('names pages the same in the menu, the page title and messages (#138)', function () {
    expect(linesMatching('/\b[Cc]atalogue\b|Plan & (billing|pricing)|label: \'Waiting\'/'))->toBe([]);
});

it('marks optional fields one way: "(optional)" after the label (#139)', function () {
    expect(linesMatching('/(placeholder|hint)="Optional/'))->toBe([]);
});

it('uses one verb per action: New for records, Add line for lines, Choose for picks (#142)', function () {
    expect(linesMatching('/Add your first|Add line item|Add item\b|Add (an )?expense\b|Pick a |Create your first|Add a product/'))->toBe([]);
});

it('uses curly apostrophes in shown text (#143)', function () {
    $straight = "[A-Za-z]'(s|t|re|ll|ve|d|m)\\b";
    expect(linesMatching("/\"[^\"]*{$straight}[^\"]*\"|`[^`]*{$straight}[^`]*`|>[^<>{}]*{$straight}[^<>{}]*</"))->toBe([]);
});

it('spells the Canadian way and contracts, as the rest of the app does (#144)', function () {
    expect(linesMatching('/\b(recognis|organis|authoris|customis|summaris|finalis|prioritis|categoris|apologis|realis|minimis|maximis|optimis|utilis)(e|ed|es|ing|ation)\b/i'))->toBe([])
        ->and(linesMatching("/['\"`>][^'\"`<]*\\b(did not|could not|does not|do not|is not|was not|are not|will not|has not|have not)\\b/"))->toBe([]);
});

it('ends every toast with a full stop (#145)', function () {
    // A whole message in one string; messages built from parts are checked in their tests
    expect(linesMatching("/\\btoast\\((['\"`])[^'\"`]*[^.!?…'\"`]\\1\\s*[,)]/"))->toBe([]);
});

it('sizes icons with the icon classes, not written-out sizes (#148)', function () {
    // An icon component (lucide, <component :is>) with h-N w-N or size-N
    $hits = collect(linesMatching('/<(?:[A-Z][A-Za-z0-9]*|component)\b[^>]*class="[^"]*(?<![\w:-])(h-(3\.5|4|5|6) w-(3\.5|4|5|6)|size-(4|5|6))(?![\w-])/'))
        ->reject(fn ($at) => str_contains(shownLines()[$at], 'InvoLeafMark') || str_contains(shownLines()[$at], '<Link') || str_contains(shownLines()[$at], '<Modal'))
        ->values()->all();

    expect($hits)->toBe([]);
});
