# InvoFlow

InvoFlow is a Laravel 13 invoicing app with Inertia, Vue, TypeScript, and Vite. Develop in the Git checkout on each Mac and use GitHub feature branches to carry code between machines.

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

## Verification

Run `php artisan test --testsuite=Unit,Feature` for backend changes and `npm test` for frontend logic. Run `npm run build` to verify the frontend build and generate Wayfinder route helpers.
