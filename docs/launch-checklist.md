# Launch checklist

What involeaf.com needs before the password comes off. Do it on UAT first (uat.aagnatech.com), where nothing is
password-protected, so each step can be checked from outside. Code that supports these steps: #160–#164.

`php artisan launch:check` on the server lists what's still missing, one line each, and ends with **Ready.** when
it's all done. Run it after each step.

## 1. The server (Hostinger hPanel)

**Cron.** hPanel → Advanced → Cron Jobs, every minute, in the folder the site runs from (PHP 8.3 is
`/opt/alt/php83/usr/bin/php` on this plan; the default `php` is older):

```
* * * * * cd /path/to/the/site && /opt/alt/php83/usr/bin/php artisan schedule:run >> /dev/null 2>&1
```

That runs recurring invoices, reminders, late fees, trial emails, the nightly backup, and (with
`SCHEDULE_QUEUE_WORKER=true` below) the emails themselves. Check it after a few minutes:
`https://<site>/up/background` says `ok  scheduler: last ran …s ago`.

**`.env`** (each site has its own; never in Git):

| Setting | Value | Why |
| --- | --- | --- |
| `APP_ENV` | `production` | |
| `APP_DEBUG` | `false` | `true` shows code and settings to visitors |
| `APP_URL` | `https://involeaf.com` | links in emails and PDFs |
| `LOG_CHANNEL` | `daily` | keeps 14 days instead of one file that grows forever |
| `SESSION_SECURE_COOKIE` | `true` | sign-in cookies only over https |
| `QUEUE_CONNECTION` | `database` | emails sent in the background |
| `SCHEDULE_QUEUE_WORKER` | `true` | shared hosting has no always-on worker; cron starts a short one each minute |
| `ALERT_EMAIL` | an inbox you watch | server errors arrive here with their reference code (#160) |
| `LEGAL_NAME` | the business that runs InvoLeaf | Terms, Privacy, receipts |
| `CONTACT_EMAIL` | an inbox you read | Privacy page, receipts |
| `MAIL_MAILER`, `MAIL_*` | the sending service's settings | |
| `MAIL_FROM_ADDRESS` | e.g. `hello@involeaf.com` | must be on the verified domain (step 2) |

After changing `.env`, run `php artisan config:clear` so the new values are read (and `config:cache` if the site caches its settings).

## 2. Email that lands in the inbox

1. In the sending service (local `.env` uses Resend), add and verify the domain **involeaf.com**.
2. Add the DNS records it gives you where involeaf.com's DNS lives: **SPF** (TXT), **DKIM** (TXT or CNAME), and a
   **DMARC** record. Start DMARC at `v=DMARC1; p=none; rua=mailto:<your inbox>` and move to `p=quarantine` after a
   few weeks of clean reports.
3. Send an invoice to a Gmail and an Outlook address. Both should arrive in the inbox, not spam, and
   "show original" should say SPF, DKIM and DMARC **pass**.

## 3. Stripe, live

1. In live mode, rename the product to **InvoLeaf Pro** (receipt lines show Stripe's product name).
2. On the server: `php artisan billing:setup` with the **live** secret key. It creates the prices and the webhook
   and saves the `STRIPE_*` settings.
3. Buy Pro with a real card, check the receipt email and Billing page, then refund it in Stripe.

## 4. Knowing when something breaks

- **Uptime monitor** (UptimeRobot or Better Stack, free): watch `https://involeaf.com/up` (the site answers) and
  `https://involeaf.com/up/background` (503 when cron stopped, an email waited over 10 minutes, or a job failed in
  the last hour). Alerts to your phone.
- **Server errors** email `ALERT_EMAIL`, at most once an hour for the same error. The visitor sees the same reference
  code; search `storage/logs` for it to find the full trace.

## 5. Backups

- `php artisan db:backup` runs every night at 02:30 UTC and keeps 14 days in `storage/app/backups` (#162). A failure
  emails `ALERT_EMAIL`. The deploy also backs up before every migration.
- Those copies sit on the same server, so a second one goes to the owner's **Google Drive** once a week (`backup:drive`):
  the database and uploaded files in a zip with a password, the last 12 kept. Set it up in **Admin → Backups**, which
  also downloads one by hand. Save the zip password in a password manager: it isn't in Google Drive. A failed copy emails
  `ALERT_EMAIL` and is tried again the next night. Open the zip with 7-Zip or Keka; the database is in `database/`.
- Keep a copy of the live `APP_KEY` in the password manager too. A new server needs the same key to read customers' saved
  Stripe keys and two-factor sign-ins.
- **Restore** (try it once on UAT before launch):

  ```
  gunzip -c storage/app/backups/mysql-YYYY-MM-DD-HHMMSS.sql.gz | mysql -h <host> -u <user> -p <database>
  ```

  For SQLite: `gunzip -c <file>.sqlite.gz > database/database.sqlite`.

## 6. Launch day

1. `php artisan launch:check` on production says **Ready.**
2. hPanel: remove the password protection from involeaf.com, and the `X-Robots-Tag: noindex` header if it's set there.
3. GitHub → Settings → Secrets and variables → Actions → Variables: add `PRODUCTION_LIVE` = `true`. From then on the
   deploy expects involeaf.com to answer 200 without noindex (#164).
4. Release (uat → master) and check the deploy goes green.
5. Google Search Console: add involeaf.com and submit `https://involeaf.com/sitemap.xml`.
6. Sign up as a new user on a phone, send yourself an invoice, and pay it.

## After launch

- Watch the `ALERT_EMAIL` inbox and the uptime monitor for the first week.
- `php artisan queue:failed` lists emails that failed; `php artisan queue:retry all` sends them again.
