# InvoFlow

Invoicing for freelancers and small Canadian businesses: invoices and estimates with a live preview, per-line GST/HST/PST/QST, online payments through Stripe, a client portal, recurring invoices, reminders, reports and team roles.

## Stack

- Laravel 13 (PHP 8.3+), Inertia 3, Vue 3.5 with TypeScript, Tailwind CSS 4, Vite 8
- Wayfinder for typed routes in the front end (`@/routes/...`)
- Pest 4 (unit, feature and Playwright browser tests), Larastan, Pint, ESLint, Prettier, Vitest
- SQLite locally by default; MySQL works too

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

3. Sign in as `demo@invoflow.test` (owner) or `sam@invoflow.test` (accountant). The password for both is `password`. Run `php artisan db:seed` any time to reset the demo data.

To use MySQL instead of SQLite (Herd Pro or DBngin), set the `DB_*` values in `.env` and run `php artisan migrate --seed`.

### Background work

Emails are queued, and recurring invoices, recurring expenses and overdue reminders run on the scheduler. Locally:

```bash
php artisan queue:work
php artisan schedule:work
```

The scheduler checks recurring invoices at 06:00 and expenses at 06:05 in the app timezone.
Expenses start with the next future occurrence and catch up at most 12 missed entries per run.
Scheduled entries repeat the saved amount and tax. Check them against actual charges.
Use the Recurring filter on Expenses to change or stop a schedule.
A due schedule stops if the plan no longer includes expenses or the billable client is gone.

In production, run a queue worker and add the scheduler to cron: `* * * * * php /path/to/artisan schedule:run`.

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
- **Privacy and Terms pages:** set `LEGAL_NAME` (who runs the service) and `CONTACT_EMAIL` (privacy contact) in `.env`. Have the text reviewed before launch.

## Privacy, incident response and service closure

### Before publishing revised terms

- Confirm the legal operator, province, mailing address, privacy officer and a monitored contact mailbox. Name an authorized backup operator who can reach hosting, billing, email and domain providers if the owner is unavailable. Test recovery without sharing personal credentials.
- Have Canadian counsel review the jurisdiction, liability limits, notice periods, unused prepaid fees, applicable markets and provider agreements. Check insurance coverage and incident notification deadlines with the insurer.
- Check every provider and subprocessor against actual production settings. Record countries, purpose, data categories, safeguards, retention and deletion procedures. Keep a copy available to requesters. Verify scheduled cleanup, backup rotation, access controls and a test restore.
- Archive the prior text and dates. The previous terms promise existing users at least 30 days’ email notice for material changes. Keep the prior version effective during notice. Document delivery, agreement where needed, and the policy version for each signup path. The signup notice alone does not record acceptance.

### If data may be compromised

1. Assign an incident lead. Record discovery time, affected systems, decisions and actions in a restricted incident log. Preserve evidence securely. Avoid copying personal records or secrets into GitHub.
2. Contain the exposure. Restrict affected access, invalidate compromised sessions, coordinate key rotation with affected businesses, and pause affected automations. Contact relevant providers, insurer and counsel promptly.
3. Identify the information involved, affected people and jurisdictions, who controls each record, sensitivity and likelihood of misuse. Notify affected businesses promptly. Document the decision even when individual notification is unnecessary.
4. Check [Alberta reporting requirements](https://oipc.ab.ca/) and [federal breach guidance](https://www.priv.gc.ca/en/privacy-topics/privacy-for-businesses/privacy-breaches-at-your-business/gd_pb_201810/). Where applicable, report real risks of significant harm to Alberta’s Commissioner without unreasonable delay. Under PIPEDA, report qualifying breaches and notify affected people as soon as feasible. Keep federal breach records for at least 24 months from determination. Track any other applicable deadlines separately.
5. Verify the fix and restore from known-good data. Reconcile payment events and queued mail before resuming jobs. Record follow-up actions and the date for reviewing retention.

### If maintenance ends or the owner cannot continue

1. Stop new signups and subscriptions. Set closure and export dates. For planned closure aim for at least 30 days’ notice. Explain what stops, how to save files, how to replace payment links and where to request help. If there is an emergency, restrict unsafe services first and document why.
2. Check subscriptions directly in the platform Stripe account, including trials and overdue plans. Confirm renewals stop and reconcile unused prepaid fees, credits and refunds. Team deletion can still succeed if Stripe cancellation fails. Do not rely on deleting the database or disconnecting webhooks to end billing.
3. Verify exports and separate downloads of PDFs, expense attachments and receipts. Allow safe access where feasible. Stop recurring jobs and reminders at cutoff, reconcile outstanding checkouts and retire links. Remind businesses to revoke their integration keys. Do not close their independent Stripe accounts.
4. Assign responsibility for privacy requests, dispute handling and refunds. Keep the contact mailbox and domain secured. Inventory legal holds, tax records, backups and vendor copies. Document destruction or anonymization when retention ends, including provider confirmations. Revoke unnecessary access and retire infrastructure only after verifying the handover.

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
