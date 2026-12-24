// Writes colors.css from the day and night tokens in resources/css/app.css, the source of truth (#102).
// Run from the repo root: node design/involeaf-logo/build-colors.mjs
import { readFileSync, writeFileSync } from 'node:fs';

const css = readFileSync('resources/css/app.css', 'utf8');
const block = (selector) => {
    const start = css.indexOf(`${selector} {`);
    if (start < 0) throw new Error(`No ${selector} block in app.css`);
    const body = css.slice(start + selector.length + 2, css.indexOf('\n}', start));
    // Colour tokens only: shadows, fonts, sizes and timings stay in app.css
    return body
        .split('\n')
        .filter((line) => /^\s*--[\w-]+:\s*(#|rgb|hsl|oklch|linear-gradient|radial-gradient|color-mix|var\(--|transparent|white|black)/.test(line))
        .map((line) => '    ' + line.trim())
        .join('\n');
};

writeFileSync(
    'design/involeaf-logo/colors.css',
    `/* InvoLeaf colours, generated from resources/css/app.css (the source of truth). Do not edit by hand:
   change app.css, then run: node design/involeaf-logo/build-colors.mjs
   Brand navy: #0f1f56 (text, logo wordmark, main buttons). The logo's leaf runs from #7fdcff to #2e8be6. */
:root {
${block(':root')}
}

[data-theme='dark'] {
${block("[data-theme='dark']")}
}
`,
);
console.log('colors.css written');
