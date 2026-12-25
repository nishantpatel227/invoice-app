<?php

// One paper palette (#132): invoice, statement and receipt PDFs use only colours the app's paper uses (app.css),
// with readable labels and one monogram size

$templates = ['partials/print-styles', 'statements/print', 'invoices/print', 'billing/receipt'];

it('uses only app colours in PDFs', function (string $template) {
    $app = strtolower(file_get_contents(resource_path('css/app.css')));
    preg_match_all('/#[0-9a-f]{6}\b/i', file_get_contents(resource_path("views/{$template}.blade.php")), $m);

    $foreign = collect($m[0])->map(fn ($hex) => strtolower($hex))->unique()->reject(fn ($hex) => str_contains($app, $hex))->values()->all();

    expect($foreign)->toBe([]);
})->with($templates);

it('keeps PDF text at 8px or more, and labels at 9px or more', function (string $template) {
    $css = file_get_contents(resource_path("views/{$template}.blade.php"));
    preg_match_all('/font-size:\s*([\d.]+)px/', $css, $m);
    expect(min(array_map('floatval', $m[1] ?: [10])))->toBeGreaterThanOrEqual(8);

    if (preg_match('/\.label \{[^}]*font-size:\s*([\d.]+)px/', $css, $label)) {
        expect((float) $label[1])->toBeGreaterThanOrEqual(9);
    }
})->with($templates);

it('draws the business monogram at one size, 44px, on screen and in PDFs', function () {
    expect(file_get_contents(resource_path('views/partials/print-styles.blade.php')))->toContain('.monogram { width: 44px;')
        ->and(file_get_contents(resource_path('js/Components/invoice/InvoicePaper.vue')))->toContain('h-11 w-11 place-items-center rounded-md bg-navy')
        ->and(file_get_contents(resource_path('js/Components/invoice/paper.css')))->toContain("min-width: 44px;\n    height: 44px;");
});
