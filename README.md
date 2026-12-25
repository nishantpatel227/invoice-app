# InvoLeaf

Invoicing for freelancers and small Canadian businesses: invoices and estimates with a live preview, per-line GST/HST/PST/QST, online payments through Stripe, a client portal, recurring invoices, reminders, reports and team roles.

## Stack

- Laravel 13 (PHP 8.3+), Inertia 3, Vue 3.5 with TypeScript, Tailwind CSS 4, Vite 8
- Wayfinder for typed routes in the front end (`@/routes/...`)
- Pest 4 (unit, feature and Playwright browser tests), Larastan, Pint, ESLint, Prettier, Vitest
- SQLite locally by default; MySQL works too

## Design

- [docs/brand-guideline.md](docs/brand-guideline.md): logo, colours, type, spacing, components, voice and emails. Tokens live in `resources/css/app.css`.
- [docs/design-audit.md](docs/design-audit.md): every design audit finding and where it was fixed.

## Local setup (Laravel Herd)

1. Install [Laravel Herd](https://herd.laravel.com) and Node 22. Park or link this folder in Herd; it is served at **https://invoice-app.test**.
2. Install and set up:

    ```bash
    composer install
    npm install
    cp .env.example .env
    php artisan key:generate
    touch database/database.sqlite
    php artisan migrate --seed
    php artisan storage:link
    npm run dev
    ```

3. Sign in as `demo@involeaf.test` (owner) or `sam@involeaf.test` (accountant). The password for both is `password`. Run `php artisan db:seed` any time to reset the demo data.

To use MySQL instead of SQLite (Herd Pro or DBngin), set the `DB_*` values in `.env` and run `php artisan migrate --seed`.

### Background work

Emails are queued, and recurring invoices, recurring expenses and overdue reminders run on the scheduler. Locally:

```bash
php artisan queue:work
php artisan schedule:work
```

The scheduler checks recurring invoices at 14:00, expenses at 14:05, late fees at 14:20 and reminders at 14:30 UTC (morning across Canada).
Expenses start with the next future occurrence and catch up at most 12 missed entries per run.
Scheduled entries repeat the saved amount and tax. Check them against actual charges.
Use the Recurring filter on Expenses to change or stop a schedule.
A due schedule pauses if the plan no longer includes expenses or the billable client is gone. Edit and save the expense to resume it.

In production, add the scheduler to cron: `* * * * * php /path/to/artisan schedule:run`. Where nothing keeps `queue:work` running (Hostinger shared hosting), set `SCHEDULE_QUEUE_WORKER=true` and the scheduler starts a short worker each minute. `/up/background` answers 503 when the scheduler or the queue stopped, for an uptime monitor. The scheduler also saves a nightly database backup (`php artisan db:backup`, 14 days in `storage/app/backups`).

Before launch, run `php artisan launch:check` on the server and follow [docs/launch-checklist.md](docs/launch-checklist.md).

### Open it on your phone

The `.test` address only works on your Mac. Run `npm run build` first, so the phone gets the latest front end.

- **Same Wi-Fi:** run `php artisan serve --host=0.0.0.0 --port=8010` and open `http://<your Mac's IP>:8010` (find the IP with `ipconfig getifaddr en0`).
- **Anywhere, temporary link:** set `TRUSTED_PROXIES=*` in `.env`, then run `herd share` and open the https link it prints.
- **Anywhere, only your devices:** install Tailscale on the Mac and phone, set `TRUSTED_PROXIES=*`, run `php artisan serve --port=8010` and `tailscale serve --bg 8010`, then open your `https://<mac>.<tailnet>.ts.net` address.

Passkeys and Google or Microsoft sign-in are tied to one address, so use email and password on these links. Set `TRUSTED_PROXIES` back to empty when you're done.

### Optional services

- **Google / Microsoft sign-in:** set `GOOGLE_*` and `MICROSOFT_*` in `.env`. The callback URLs are `APP_URL/auth/google/callback` and `APP_URL/auth/microsoft/callback`.
- **Stripe "Pay now" links:** each team adds its own keys under Settings → Business. The page shows the webhook URL to add in Stripe.
- **Invoice payment receipts:** Subscribe the team webhook to `checkout.session.completed`, `checkout.session.async_payment_succeeded` and `checkout.session.expired`. A confirmed payment queues an owner notice and a PDF receipt for the billing contact if email is enabled. Use the database queue on the application database to commit jobs together with payments. The worker must process the default queue. Monitor failed jobs and restart long-running workers after deployments.
- **Email:** `MAIL_MAILER=log` writes emails to `storage/logs`. Set real SMTP or another mailer to send them.
- **Privacy and Terms pages:** set `LEGAL_NAME` (who runs the service) and `CONTACT_EMAIL` (privacy contact, an inbox you own) in `.env`. A blank contact shows `support@involeaf.com`. Have the text reviewed before launch.

## Environments

| | Local | UAT | Production |
| --- | --- | --- | --- |
| Address | https://invoice-app.test | https://uat.aagnatech.com | https://involeaf.com |
| Updates from | your branch | `uat` | `master` |
| Database | SQLite | its own MySQL | its own MySQL |
| Stripe | its own sandbox | its own sandbox | live |

Open pull requests into `uat`, test there, then open one from `uat` into `master` to release. After CI passes, `.github/workflows/deploy.yml` backs up that site's database, runs migrations and updates it. To undo a release, revert its pull request; that doesn't undo migrations.

Each environment has its own `.env`, kept only on that machine. To set up the paid plan in one, run `php artisan billing:setup` there and paste that Stripe account's secret key. It creates the prices and the webhook and saves the `STRIPE_*` settings.

## Checks

| What | Command |
| --- | --- |
| Unit and feature tests | `composer test` |
| Browser tests (run `npm run build` and `npx playwright install chromium` first) | `composer test:browser` |
| PHP style (Pint) | `composer lint` |
| Static analysis (Larastan, level 5) | `composer analyse` |
| Front-end lint and format | `npm run lint` · `npm run format` |
| TypeScript | `npm run types` |
| Front-end unit tests (Vitest) | `npm test` |

GitHub Actions runs all of these on every pull request (`.github/workflows/ci.yml`).

`tests/fixtures/totals.json` is shared by the PHP and TypeScript totals tests, so the live preview and the saved invoice always add up the same. If you change how totals or taxes work, update both `app/Support/InvoiceTotals.php` and `resources/js/lib/totals.ts`, then regenerate the expected values. Lines with the `custom` tax code use the invoice's own `tax_percent` and `tax_name`.

Route helpers in `resources/js/routes` are generated by Wayfinder. Vite regenerates them while `npm run dev` or `npm run build` runs, or run `php artisan wayfinder:generate --skip-actions`. They are not committed.
