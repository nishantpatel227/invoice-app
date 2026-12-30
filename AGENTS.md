# InvoLeaf

InvoLeaf is a Laravel 13 invoicing app with Inertia, Vue, TypeScript, and Vite. Develop in the Git checkout on each Mac and use GitHub feature branches to carry code between machines.

## Local environment

- Use Laravel Herd and link the checkout as `invoice-app.test` on each Mac. Set the local `APP_URL` to match the Herd URL.
- The repo's CI uses PHP 8.3 and Node 22. Keep setup and application changes compatible with those versions.
- Use local SQLite by default. Open `database/database.sqlite` in TablePlus for inspection. Use migrations and seeders to reproduce the schema and demo data. Keep `.env`, local database files, and credentials out of Git.
- See `README.md` for installation, background workers, and the full test matrix.

## Invoice workflow changes

- Read README.md and the relevant changelog entries before changing invoice flows. Review the existing invoice model, writer, signed-in editor, preview, PDF template, and shared tax fixtures before adding new invoice behavior.
- Reuse the existing invoice representation and shared totals. Keep the preview and exported PDF in agreement, and distinguish optional fields from required fields in the editor.
- For quick invoices, start with one tax choice for the invoice and make line-specific overrides optional. Keep the guest flow free of account requirements, saved invoice history, and visitor tracking.
- Verify real invoice entry and PDF download at desktop and mobile widths when changing the editor.

## The motto is consistency

The same thing looks, sits and behaves the same everywhere: motion, gaps, hierarchy, sizes, clicks, and as simple as it can be. Reuse what the app already does before adding anything. The rules and the tests that check them are at the top of `docs/brand-guideline.md`.

## Before showing any screen, email or PDF

The owner should never have to point these out. Look at the real result (a picture, not only the code) and fix what you find as part of the work, on every similar page or email too:

- **Said once.** No number, amount, name, status, logo or label repeated where the reader already sees it.
- **In the order it's read.** What it is, the amount and date, the one main button, details, then the thank-you and name last.
- **Nothing broken.** Images load for someone who isn't signed in, and in an email app that can't reach the site. Links and buttons do something useful.
- **No waste.** No empty blocks, cut-off or needlessly wrapped text, or uneven boxes.
- **Every size and theme.** Phone (390 and 320 wide), tablet and computer, light and dark, with a dark logo, a long name, one item and many.
- **Common mistakes.** For something new, first look up how good products do it and what people get wrong, then suggest improvements before being asked.

## Releases go out as milestones

- Working functions come first: a broken function is fixed before any new feature or visual change.
- Collect changes on UAT and release them to involeaf.com together as a milestone, not one at a time. Only an urgent fix, such as something broken for customers, goes out alone, and only when the owner agrees.
- Before a milestone goes live, test every main function on UAT from start to finish and give the owner one list: what works, what doesn't, and what they should try. Then wait for their yes.

## Verification

Run `php artisan test --testsuite=Unit,Feature` for backend changes and `npm test` for frontend logic. Run `npm run build` to verify the frontend build and generate Wayfinder route helpers.
