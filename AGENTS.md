# InvoFlow

InvoFlow is a Laravel 13 invoicing app with Inertia, Vue, TypeScript, and Vite. Develop in the Git checkout on each Mac and use GitHub feature branches to carry code between machines.

## Local environment

- Use Laravel Herd and link the checkout as `invoiceflow.test` on each Mac. Set the local `APP_URL` to match the Herd URL.
- The repo's CI uses PHP 8.3 and Node 22. Keep setup and application changes compatible with those versions.
- Use local SQLite by default. Open `database/database.sqlite` in TablePlus for inspection. Use migrations and seeders to reproduce the schema and demo data. Keep `.env`, local database files, and credentials out of Git.
- See `README.md` for installation, background workers, and the full test matrix.

## Verification

Run `php artisan test --testsuite=Unit,Feature` for backend changes and `npm test` for frontend logic. Run `npm run build` to verify the frontend build and generate Wayfinder route helpers.
