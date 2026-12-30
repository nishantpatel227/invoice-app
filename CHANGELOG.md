# Changelog

All notable changes to InvoLeaf (called InvoFlow before 1.0.0) are listed here. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and versions follow
[Semantic Versioning](https://semver.org/).

Versions before 1.0.0 are pre-launch builds. **1.0.0 is the public launch version.**






## Three small fixes (2026-12-30)

- **"Page not found" knows you're signed in.** It showed a Sign in button to people who already were. It now shows Dashboard.
- **An unsent draft always shows under Needs attention.** With several late invoices, a single draft dropped off the list.
- **Names with symbols read as typed** in the plain-text version of InvoLeaf's emails, without extra backslashes.

## Harder to break, and more consistent (2026-12-29)

- **Safer emails.** A team's or person's name, or a business's own message, can no longer hide a link in an email from InvoLeaf. It shows exactly as typed.
- **Password guessing stops sooner.** Sign-in tries are now limited per network, over all accounts, on top of the limit per account. Each signed-in account also has an overall limit, far above real use.
- **Clients aren't blocked from paying by mistake.** Opening an invoice or its files several times used up the tries for the Pay button.
- **Microsoft sign-ups confirm their email** like everyone else, because Microsoft doesn't promise the address is theirs.
- **Security updates** for three packages, and stricter browser rules on every page.
- **One look everywhere.** Cards have the same gaps, corners and title position on every page. A client's page on a phone puts New invoice first, like invoices and estimates. An empty list shows its New button once.

## Refunded receipts say so (2026-12-29)

- **Refunded, not Paid.** A Pro payment that was refunded still showed as Paid. The Billing page, the receipt, its PDF and the admin area now say Refunded, or Partly refunded, and the receipt shows how much went back.
- **Easier on a phone.** Each receipt on the Billing page fits the screen, so its status no longer hides off to the side.

## Tidier on tablets and short pages (2026-12-29)

- **New invoice keeps its full width.** On a tablet or a narrow window the button's text touched its edge, and the menu button beside it was squashed. Next to a page trail, search is now an icon, as on a phone.
- **Short pages fill the screen.** On a page with little on it, like Page not found, the footer sits at the bottom of the screen on every device, with no gap under it.

## Weekly backups in Google Drive, and fairer trials (2026-12-29)

- **A weekly copy in your Google Drive.** Admin has a Backups page: connect your Drive once, and a password-locked copy of everything goes there each week. The last 12 are kept. You can also download one at any time.
- **Never charged before the trial ends.** Subscribing in the last two days of a trial charged the card straight away, although the page said it wouldn't. The first payment now waits at least until the trial ends.
- **A note when free Pro ends.** Someone given Pro until a certain day now gets an email when it ends, with what they keep.
- **No trial emails to blocked accounts.**

## Free accounts save 3 clients and 1 product (2026-12-29)

- **Save the people you bill.** The free plan now saves up to 3 clients and 1 product or service, to pick on any invoice. Pro still has no limit.
- **Clear when it's full.** Adding one more opens a message that says what Free includes, without leaving the invoice you're on. Deleting one makes room.
- **Nothing is lost after a trial.** All clients and products are kept. New invoices use the 3 newest clients and the newest product. The others show as locked, and can still be found, opened, changed and deleted.

## Small fixes from the full test (2026-12-29)

- **Email an estimate straight from the editor.** Save & review email saves it and opens the email, as for invoices. It used to offer only "mark sent". You can still mark one sent without emailing from its page.
- **Nothing covers Send on a phone.** The "saved" message no longer sits on top of the email window.
- **No more dashes for empty details.** An invoice or estimate without terms, a due date or an expiry date leaves them out, in the preview, on the client's page and in the PDF.
- **The same initials everywhere.** A business without a logo shows the same two letters at the top of the client page as on the invoice.

## Manage your users (2026-12-29)

For the owner's private admin area (`/admin`, #201):

- **Solve support problems yourself.** Add, edit, block, unblock or delete a user, send a password reset or confirmation email, sign someone out everywhere, turn off two-factor sign-in for a lost phone, or change a role.
- **Manage membership.** Give Pro for free, with or without an end date, start or extend a trial, and cancel or resume a paid plan. Refunds stay in Stripe.
- **Safe by design.** Every change asks for your password. All but simple emails and new accounts ask why. Deleting also asks for the person's email and stops their subscription first; if Stripe doesn't answer, nothing is deleted. Admin accounts can't be blocked or deleted here.
- **A record of everything.** Changes shows who did what, when and why. When an account is deleted, the record stays without the person's email.
- **InvoLeaf's own emails carry their logo inside**, like the emails to your clients, so it never shows as a broken picture.

## One logo everywhere (2026-12-29)

- **The browser tab shows the real logo**, with its two written lines. They were missing.
- **The logo moves the same way on every page.** It draws itself when the site opens and its leaf sways when you point at it: in the side menu, the phone's top bar, the footer and your clients' pages too, not only on the home page.

## Clearer emails to your clients (2026-12-29)

- **In the order people read:** your message, the amount and due date, the button, how to pay, then your thank-you and name at the very end. If you wrote your own message, its closing line moves there too.
- **Said once.** The invoice number, amount and date appear only in the box.
- **More useful.** How to pay is in the email, a part-paid invoice says why the amount isn't the full total, and a reminder says how many days it's overdue.
- **A useful inbox preview.** The amount and due date show beside the subject.
- Invoices, reminders, estimates, statements and receipts now share one layout, and their plain-text versions read cleanly.

## Your logo always shows in emails (2026-12-29)

- **The logo travels inside the email** to your clients, so it no longer shows as a broken picture when the email app can't reach InvoLeaf, or after you change your logo.
- **Works in more email apps.** It's sent as a small PNG at a set size, and at night it sits on a white plate so a dark logo stays readable.

## A cleaner invoice page for clients (2026-12-29)

- **Logos show at night.** A dark logo sits on a white plate instead of disappearing into the dark page.
- **Said once.** The logo, the business name, the status and the payments no longer appear twice on the page.
- **How to pay makes sense.** "Copy payment details" shows only when there's an address or number to copy. Otherwise the client gets a link to email the business.
- **Easier on the eye at night.** The status has readable colours on the blue card, and the leaf behind the invoice is softer.
- **The day/night switch** no longer looks doubled on phones at night.

## A dashboard of charts, and dates on Invoices (2026-12-29)

- **Two boxes per row.** Money in sits beside Needs attention, now a short list, and Recent invoices beside Top clients. Nothing ends in empty space.
- **More charts.** Each card shows the shape of its number, Overdue shows how much of the unpaid money is late, and a new ring shows what you invoiced: paid, not due yet and overdue.
- **Everything opens something.** The cards, the ring and the points on the chart open the invoices behind them. Top clients opens your clients.
- **Top clients adds up.** Payments from anyone else are in an "Other" row, so the total matches Collected.
- **Shorter on phones.** The four cards sit two by two, and each list shows three rows with View all.
- **Invoices can be filtered by date:** this month, last month, the last 3 months, a year or your own dates. There's a new Unpaid tab, and "Sent" is now called "Not due yet", which is what it always listed.

## Line charts and a shorter dashboard (2026-12-29)

- Money in on the dashboard, Month by month in Reports, and the homepage's preview are line charts over soft gradients instead of bars. The lines stop at the current week or month, so what's still to come doesn't look like a drop to zero.
- The dashboard starts with the numbers (Collected, Outstanding, Overdue, Issued); Needs attention comes after them.
- Needs attention takes one short line per invoice on a computer, with the amounts lined up, and less height on a phone.
- Outstanding, Overdue and Issued are tinted cards: ice blue, red while something is late, and soft blue.

## The plan price says Canadian dollars (2026-12-29)

- Billing and the upgrade window show Pro as CA$5.99 and CA$59.00, not just "$". Stripe can show a visitor in the US the same price in US dollars.

## Send stays in view when emailing from a phone (2026-12-28)

- The email window for invoices, estimates, reminders and statements keeps Cancel and Send at the bottom while the message scrolls, so they are never below the screen.

## Fixes from checking on an iPhone (2026-12-27)

- Free generator: "Your invoices" and "New invoice" no longer appear above the form while the first invoice is being typed, which pushed the next field out from under your finger. They show after Save or Download, and on the next visit.
- After saving free invoices to an account, the "Save your invoice to your account?" box no longer opens again on the page you land on.
- Pricing: the browser tab says "Invoicing software pricing", the same title search engines get.

## The design canvas, built into the app (2026-12-27)

- One set of design rules on every page (`resources/css/foundation.css`): a type scale, an 8-point grid, white cards with glass for what floats, one soft light from the top right, and one main button per page. The invoice paper and PDF keep their sizes.
- Dashboard: Needs attention comes first. A draft's button is Send and opens the email, instead of marking it sent. Money collected is navy in every chart; gold only marks a choice.
- Dashboard and Reports show the currency switch only when the period has more than one currency. Totals, including what is owed now, are for the currency shown.
- Invoices and estimates show Sent, Viewed, then Paid (or Accepted), with dates. Payments come right after the amount on phones. The PDF button says "Download PDF" everywhere.
- Invoice form: your own details are one line with Edit, the dates share one row on computers, and Discount, Shipping and Deposit sit just above Total.
- Client pages: "How to pay" shows your payment details beside the amount, with a copy button. Accept is gold. Clients of a business on Pro no longer see "Sent with InvoLeaf" or a Pricing link.
- Client, business and profile forms use the full width on computers.
- Fixed: a client's page showed viewed invoices as Sent, and the wrong balance after a part payment.
- Home and Pricing: titles and descriptions use the words people search for, with two new questions about Canadian taxes and what an invoice needs.

## Public pages, from the notes on the design canvas (2026-12-26)

- Home: Discount, Shipping and Amount paid are added just above Total, "PO number" no longer says "(optional)", the three How it works steps are joined by a line, and Questions has a subtitle (on Pricing too).
- Pricing: "What Pro adds" is four groups with icons instead of a plain list: Get paid, Keep clients close, Stop retyping, Know your numbers. A test fails if a new feature isn't in a group.
- Sign-in, sign-up, password and setup pages: the leaf is in the panel, the logo is bigger and lines up with the form, and gold is its own small leaf. On computers the page is exactly one screen and never scrolls; only a form longer than the window scrolls, beside the panel.
- Phones: text links on the sign-in pages have a 44px tap area, and the quantity and rate arrows are 44px wide.
- Security updates for 15 packages, Laravel 13.49 among them (71 known advisories, none left).

## The trial starts when checkout is finished (2026-12-26)

- Choosing monthly or yearly without having had a trial no longer starts the 30 days when Stripe's page opens. Leaving that page changes nothing: the account stays free and keeps its one trial. Finishing it starts the trial, and the first payment is 30 days later. The "Start free trial" button still starts one at once, with no card.
- Just after checkout, Billing no longer says a payment went through (nothing is charged on a trial) or offers the trial and plans again while Stripe confirms.

## Phone save bar and the refresh loop (2026-12-26)

- The phone save bar always shows the whole total: estimates say "Mark sent" instead of "Mark sent (no email)", and on a small phone or with a big amount the buttons move to a second row.
- Refreshing a Pro page (such as New estimate) after the trial or plan ended goes to the dashboard with the upgrade message. It used to redirect to itself forever.

## Free generator form: one tax shows once (2026-12-25, #186)

- The free generator's form no longer repeats the invoice's one tax on every line: on phones "GST 5%" showed under each line, and on desktop a Tax column held the same tax on every row. A line shows its tax only when the lines' taxes differ, as on the invoice, the preview and the PDF. Checked on a phone: both PDFs download (one tax, and mixed taxes with a Tax column), and the preview matches.
## One tax shows once (2026-12-25, #183)

- On the client's invoice page, the invoice preview and the PDF, a tax for each line (and the Tax column) appears only when the lines' taxes differ: GST on some and none on others, or two rates. An invoice with one tax shows it once, in the totals. Checked: all 36 demo invoices and estimates render to PDF without error.
## Gold, and square-cornered small controls (2026-12-25, #177)

- The third colour is gold instead of teal (marigold by day, a lighter gold at night): selected tabs, filters, period, currency, ticked checkboxes, Collected in the charts, and the sign-in pages. The tokens are named for their job (--highlight), so the colour can change in one place.
- The period switch, filter chips, status labels, counts and the Me sheet's day/night switch are rounded rectangles; buttons stay round. Keyboard focus draws inside a choice, not a second ring around it.
- The same rules on every page (#179): switches are gold when on, the Pricing page's Monthly/Yearly switch matches the app's, and the sidebar and client-list overdue counts and the Pro badge are rounded rectangles.
## Design pass: colour, chips, buttons (2026-12-25, #173)

- A third colour, teal, beside navy and ice blue: it marks what's chosen (tabs, filters, the period, the currency, day/night) and money coming in (Collected in both charts, Top clients), so the blue is left for buttons.
- Five or more filters on a phone (invoice and estimate status, Activity, Trash) are chips that keep their width and scroll sideways, instead of a squeezed track that clipped and ran together. The dashboard period fits as Month · 3 months · Year · Custom.
- Buttons are 44px on phones and 40px from tablets (were 48); small buttons in rows are flat.
- Needs attention: the whole row opens the invoice, the amount sits level with the name, and phones drop the duplicate Follow up button (Mark sent stays).
- No footer at the end of signed-in pages: Pricing, Privacy, Terms and the version are at the foot of the account menu and the Me sheet, and the account menu has Day, Night and Match device.
- Profile no longer scrolls sideways when sign-in history holds a long IPv6 address; panels can always shrink.
- At night the Collected card's change is dark red or green, readable on its pale blue.
- Sign-in pages (#175): a ticked checkbox is teal (here and across the app), the backdrop turns from blue to teal beside the title, and "Paid on time." is teal on the computer panel, deep teal on its pale blue at night.
## No repeats on the dashboard and in emails (2026-12-25)

- Dashboard (#170): Recent invoices leaves out those already under Needs attention; no overdue count beside Needs attention (the Overdue card has it); no total under Money in (the Collected card has it); no lone "Dashboard" crumb above the Dashboard title.
- Client emails (#171): the default invoice, estimate, reminder and statement messages no longer repeat the amount and date shown in the box below them ({amount} and {due} still work in your own wording). Receipts say "Paid in full" or "Partly paid · balance due $X" in one line.
## [Unreleased]

Launch readiness (2026-12-24, see docs/launch-checklist.md):

- Server errors show a reference code on the error page and in the log, and email ALERT_EMAIL, at most once an hour for the same error (#160).
- The scheduler writes a heartbeat each minute. `/up/background` answers 503 when it stops, an email waits over 10 minutes, or a job failed in the last hour, for an uptime monitor. On shared hosting, `SCHEDULE_QUEUE_WORKER=true` sends emails from cron (#161).
- A nightly database backup, kept 14 days, with restore steps (#162).
- `php artisan launch:check` lists what production still needs (#163).
- The deploy check follows the `PRODUCTION_LIVE` repository variable at launch (#164).
- The home page footer has no empty band on phones (#165).

Phone editor feedback (2026-12-24):

- Free accounts can email invoices, up to 10 a day (#158). Pro and trials stay unlimited. Estimates, statements and the rest stay Pro. Pricing, Billing, the Terms and the trial emails say so.
- The phone top bar is one row: the page title sits beside the logo (#153).
- One tax for the invoice, chosen under the subtotal, like the free editor; "Tax per line" opens a choice on each line (#154). A product with its own tax opens it automatically.
- Quantity and rate have small up and down chevrons and take the arrow keys (Shift steps by 10), in both editors (#155). On phones each box is named above it like the other fields (Description, Qty or Hours, Rate, Amount), and the quantity's name is where you choose Qty, Hours or Days.
- The products & services list stays inside the screen and above the bottom bars on phones (#156).
- The phone bar says "Total" on one line, and the page ends just above it instead of leaving an empty band with the footer hidden behind the bar (#157).
- Dates, terms and PO number boxes line up when "PO number (optional)" wraps.
- The free editor's phone bar: Preview, Save and Download as three matching buttons.
- On phones the editor has one way into the preview, the bar's Total, so the form starts higher (#167).
- Payment terms are Due on receipt, Net 7, Net 14 and Net 30 in both editors (Net 45 and 60 removed; the home page had Net 15 instead of 14). A business default outside these still shows.
- Each detail shows once (#169): the due date is no longer repeated under the amount due on the invoice, the PDF or the free editor, and the client's invoice page doesn't repeat the business's email and phone or the payment details.

- New Privacy Policy and Terms: Alberta law, outside services and what we can't guarantee, security incidents, backups, and what happens if InvoLeaf closes. They cover deposits, late fees and attached files.
- Paid plan receipts say InvoLeaf and who operates it, without the old IF badge.
- Sign-up links to the Terms and Privacy Policy before the button.

New in the paid plan:

- Deposits (#85): ask for a percentage or an amount upfront. The invoice, PDF, client page, email and Pay now button ask for the deposit first, then the balance.
- Late fees (#86): add a one-time fee to an overdue invoice by hand, or automatically after a number of days you choose. Off until you turn it on.
- Automatic reminders can also go out once before the due date (#87). A reminder sent by hand before the due date no longer says the invoice is overdue.
- Client statements (#88): one PDF with everything a client owes, to download or email. Clients can download it from their own page.
- Files on invoices (#89): add up to 5 (10 MB together), such as a photo, contract or timesheet. They're emailed with the invoice, and clients can download them.

Also:

- Emails have two looks (#103): InvoLeaf's own, with the logo, for account, team and billing emails, and the business's own for everything its client receives (invoices, reminders, estimates, statements, receipts), with its logo or name and contact details and no InvoLeaf header or "all rights reserved". Night mode and phones are supported.
- A client's payment receipt comes from the business, and replies reach it (#98).
- Reset password and verify email say what happened in plain words, and every InvoLeaf email signs off "The InvoLeaf team" (#99).
- The day/night switch on the free invoice page is in the footer, so it never covers a field on phones (#100).
- Invoice fields have visible edges and a clear ring on the field being typed in (#101).
- One brand navy, #0f1f56, in the logo and everywhere else (#102).
- Phones: the invoice editor's save bar always sits above the tab bar, the round New button steps aside while editing, and Save and Review email are easier to tap (#104).
- A paid invoice says "Paid in full" on screen and on the client's page, as the PDF already did, instead of "Amount due $0.00" (#111).
- Statements and invoices call the tax number GST/HST only for Canadian businesses, and "Tax no." elsewhere (#112).
- The link preview picture shows the final navy logo (#110). The free invoice page's title is in sentence case (#114), and the app version no longer shows on public pages (#115).
- The app's fonts ship with it instead of loading from Google, so pages paint sooner and visitors' details aren't sent to Google (#117).
- One design system underneath every screen: named colours usable as classes, each written once (#118); one type scale with nothing under 12px and larger field errors (#119); one side column width and card spacing, tighter on phones (#120); and five corner radii, three button sizes, one modal backdrop and named layers (#121).
- A written brand guideline and a progress file for the design audit, in `docs/` (#123).
- Phones: everything you tap is at least 44px (#124); hover effects no longer stick after a tap (#125); every page shares one 16px edge, 32px from tablets up (#126).
- The day/night switch lives in the footer on every page, and in the Me menu on phones (#127). The logo draws itself once per visit, not on every page change (#128).
- Dashboard changes follow one colour rule: green when money in rises or money owed falls, red the other way; a first period says "New this period", and phones keep "vs last period" (#129).
- An invoice's status looks the same on screen, on the client's page and in the PDF, with the same names, and invoice numbers have no "#" in front (#130).
- The client's invoice fits a phone: line items stack, with quantity and rate under each description, and contact details are one per line (#131).
- Invoice, statement and receipt PDFs use the screen's paper colours; plan receipts have readable labels and match the invoice PDF; the business monogram is one size (#132).
- Money is written the same way in the app, emails and PDFs ("JP¥1,500", not "JPY 1,500.00"), and receipt emails no longer repeat the currency, as in "US$100.00 USD" (#133).
- Night mode: business monograms stay visible, buttons keep their edge, and the phone's browser bar matches the page (#134).
- The paid plan is called Pro everywhere (#137). Menu labels match the pages they open: Billing, Pricing, Recurring invoices, Products & services (#138).
- Optional fields say "(optional)" after the label (#139). Sign-in, the cancel-plan dialog ("Keep Pro" / "Cancel Pro"), expense trash and the email message example say what they do (#140).
- Buttons follow one rule: Save for something new, Save changes when editing (#141); New for records, Add line for lines, Choose for picks (#142).
- Wording polish: curly apostrophes (#143), Canadian -ize and contractions (#144), a full stop on every toast and clearer bulk and restore messages (#145).
- Dates read "Dec 24, 2026" everywhere, payment email subjects follow "Label: details", and chart amounts never show one decimal (#146).
- The phone editor's total says "Total · tap for details", and bill-to links say what they do (#147).
- Under the hood: four icon size classes (#148), every animation timing from the motion tokens (#149), and one h1 per page, including the client's invoice (#150).
- Day and night (#95): every page starts on the device's setting and changes with it. When signed in, tapping the switch saves Day or Night on the account, so it's the same on every phone and computer until "Match device" is picked again. Signed out, a tap only lasts for that visit and nothing is kept. Signing in uses the account's choice right away; signing out goes back to the device.
- The invoices report has a Late fee column.
- The "Your plan" label on Pricing is readable at night, and a wide invoice table can be scrolled with the keyboard.
- New invoice and New estimate look like the free invoice page and the PDF: you type straight onto the invoice, on phones
  and computers, with Preview and Save always in reach. The preview beside the form is now behind the Preview button.
- Invoices and estimates can have a "Ship to" address, and the due date can be typed directly. The "From" box is gone: it
  never showed, because invoices always use the business name.
- Easier with a keyboard or screen reader: Command or Control S saves the invoice or estimate you're editing, Command or
  Control / lists the shortcuts (also in the account menu), and the first Tab offers "Skip to content". Every page has one
  main heading with sections under it, a client's contact details are labelled, and pale numbers and links are easier to see.
- New blue look in day and night mode, light blue into dark blue, replacing leaf green, across the app, app icon, PDFs, receipts, payment emails and Stripe checkout.
- A day/night switch at the top of every signed-in page. "Match device" is in the account menu.
- Dashboard cards have icons. Collected is a blue card and the chart bars have a gradient.
- The free invoice page is now the invoice itself: type straight onto it, on phones and computers, with Preview, Save for later and Download PDF always at the bottom. Save for later leads to a free account or sign-in.
- Invoice PDFs use the same quiet labels as the invoice on screen, instead of small capitals.
- The top of the free invoice page is two soft blues, with the logo's leaf as one large shape and a large headline. Night swaps the logo's light and dark blue.
- The header logo on public pages draws itself once, like the loading logo. The browser tab icon has no background and turns white in dark browsers.
- The free invoice page says up front that we never keep a copy of the invoice. The link preview picture shows the new page.
- The free invoice form sits on one grid: every box is the same height and lines up, labels are bold, and the due date and PO number are always there. The preview and PDF match it and show the currency code.
- How it works is three short steps in a row. Home page sections sit closer together, and the footer is one line on computers and two on phones.
- The account section plays the app's dashboard live (a reminder goes out, the invoice is paid, the totals move) and says what the paid plan adds.
- The signed-in app has the home page's look too: dark blue menu, big headings, raised buttons, and panels without outlines.
- Night mode everywhere is dark slate instead of blue on blue; blue stays for the top bar, menu and main actions.
- Phones: Reports no longer runs off the side, product, expense and schedule rows line up, and tapping a field no longer zooms the page on iPhones.
- Every page outside the app now shares the home page's look: sign in, sign up, password and two-factor pages, pricing, privacy, terms, errors, and the pages clients see (invoice, estimate and their list). One header and footer for all of them.
- Pricing shows both plans, their prices and buttons on one laptop screen, with the paid features in their own section below. Sign-in, sign-up and password pages fit a laptop screen without scrolling.
- Questions open one at a time, with the open one highlighted.
- Larger section titles on the home page, and a light blue account section at night. Sections have even corners; the leaf shape stays at the top only.
- Buttons, menus and windows move the same way in the app and on the public pages.
- Forms: every mistake shows beside its box in plain words, including all client address boxes and invoice lines, and the page moves to the first one.
- Business settings no longer freezes when a very large number is typed in Digits.
- Saving a free invoice to a new account no longer fails when its discount or shipping box was left empty.
- The side menu has two groups, Sales and Business. Settings, profile and history are in the account menu, and the phone's Me sheet has the same groups.
- New invoice on phones: notes, terms, discount and shipping stay folded until tapped.
- Business settings are in four sections (Business, Invoices, Emails, Payments), with Save always in view.
- Form errors use plain wording, like "Enter the name."
- Dashboard: several drafts are one row under Needs attention, and charts start at the first month with money.
- Billing has one main button. Subscribing before the trial is folded under it.
- Tap a product or expense to edit it; delete is in its menu. Expense filters sit side by side on phones.
- Reports have one Download menu. Profile shows three signed-in devices, then Show all.
- The Privacy, Terms and Pricing pages show support@involeaf.com when `CONTACT_EMAIL` is blank, never the address that sends the mail.
- Dashboard on phones: Needs attention comes before the chart.
- Lists on phones: the Add button sits beside a short line, product and expense rows are shorter, the chosen filter tab stays in view and the edge fades when there are more.
- New invoice and estimate on phones: number and dates are one line until tapped.
- Invoice and estimate pages on phones: amount and status come before the paper, and PDF and Edit are named.
- Client page: delete is in the ⋯ menu, and phone numbers can be tapped to call. New client on phones folds the optional boxes.
- Profile: the password boxes open when you press Change password. Team: people and invites come before the team name.
- iPhone: the first tap on the example opens the field, the bottom bar steps aside while the keyboard is open, and an empty due date shows a hint.
- Free invoices start in Canadian dollars for everyone, and the currency is picked from a list.
- Floating two-colour buttons on the free invoice page: they lift, the second blue spreads from the pointer, and a press pushes them down.
- The free invoice page has a day/night switch at the bottom of the screen.
- The free invoice form is much shorter: optional fields such as address, due date, discount and notes open from small “+” buttons.
- The free invoice page types an example by itself until the visitor starts their own. The example is never saved.
- The invoice preview looks like the PDF: logo tile and dark blue Amount due card. Both lose the blue strip across the top.
- Loading: the logo draws itself while the app opens, its leaf sways while a page loads, buttons show a spinner while saving, and pages fade into each other. All of it is off when a device asks for less motion.
- The sign-in pages' side panel is blue.
- Invoice PDFs: two-tax labels, like GST 5% + QST 9.975%, no longer print over the rate.
- Deploys try the connection to the server 4 times.
- A fixed discount (like $50 off) shows and adds up the same everywhere: the invoice page and the client's page showed it as a percentage, and copies and converted estimates charged it as one.
- Turning an estimate into an invoice keeps the name, email and address typed on it.
- A sent invoice keeps its currency when the client's currency changes later, and an imported or copied invoice keeps its own.
- Monthly schedules on the 29th to 31st return to that day after a short month, and Make now no longer moves the later dates.
- Undoing a removed line puts it back in its place. Invoices whose client was deleted can still be edited.
- Marking several invoices at once says how many changed and how many were skipped. An expired estimate can't be accepted. Estimates and invoices with the same prefix no longer suggest a used number.
- The invoices download lists the discount in money.
- Dashboard and reports show one currency at a time, with a switch when a business invoices in more than one. They used to add them together.
- The owner gets an email when a client accepts or declines an estimate, with the client's comment.
- Dates follow the business's time zone, taken from its province or chosen in Business settings, so an invoice isn't overdue until the day ends there. Schedules and reminders run in the morning, Canadian time.
- Sales by client includes invoices with a typed name.
- A billed expense stays billed when its line is removed and brought back with Undo.
- When two people save the same suggested number at once, the second invoice or estimate gets the next number.

## [1.0.0] - 2026-12-23

The launch version: the free invoice generator, free accounts and the paid plan.

### Added
- `php artisan billing:setup` creates the paid plan prices and webhook in a Stripe account.
- Production at involeaf.com, deployed from `master`.
- The paid plan's Stripe checkout shows the InvoLeaf name, icon and green button.
- Choose Repeat on an expense to record it weekly, monthly, quarterly or yearly.
  Filter by Recurring to edit the original or stop future entries. Each entry
  keeps its own receipt and billing status. No payment is initiated. If the plan lapses
  or the billable client is gone, the schedule pauses until you save the expense again.
- "Charge by" on invoices and estimates (signed-in editor and the free generator):
  the quantity column can be called Qty, Hours or Days. The editor, live preview and
  PDF and the client's page all use it, and duplicates, recurring invoices and estimates turned into
  invoices keep it. Existing invoices stay on Qty. Quantity and rate already take
  two decimals (5.5 hours at $82.25).

### Changed
- InvoFlow is now InvoLeaf: new name, logo, tab and phone home screen icons, and link
  preview, with a green and sage look in day and night mode. Emails, the invoice and
  receipt PDFs and file names match. Browser settings saved under the old name (theme,
  guest invoice history) start fresh.
- Terms no longer say InvoLeaf is free during early access; the paid plan section covers prices.
- Pricing removes the lifetime promise. Profile explains which files to save separately
  before deletion.

### Fixed
- Recurring invoices stay in draft if the client has no email address.
- Privacy and Terms no longer fall back to a contact address on a domain we don't own;
  without `CONTACT_EMAIL` they show the address the app sends from.
- Phones: in the free generator a line's Qty and Rate boxes no longer shrink to
  nothing when the amount is long; on small screens the amount sits on its own line.
  Qty and Rate stop at their limits as you type (the iPhone keypad ignores them).
  The issue and due date boxes fit their columns on iPhone Safari. Very large
  amounts wrap in the editor, the preview and the totals instead of widening the page.
- The page a client opens from an invoice email no longer scrolls sideways on small
  phones when the payment instructions hold a long email address.
- A due date before the issue date is flagged in the free generator (the iPhone date
  picker ignores the minimum) and stops the download; picking a due date by hand
  sets Payment terms to match it, or back to None.
- An invoice over 99,999,999.99, or a line quantity or rate past what the database
  holds, gets a clear message instead of a server error, in the editor and when
  saving free-generator invoices to an account.

## [0.9.0] - 2026-12-16 - UAT through PR #67

### Added
- Confirmed Stripe invoice payments queue an owner email and a separate customer
  receipt with a PDF. Receipts use the invoice billing email and respect the
  saved client's email preference. Partial payments show the remaining balance.
- Paid plan receipts in InvoFlow: Settings › Billing lists each plan receipt with
  its status from Stripe (paid, due, payment failed, unpaid, void) and opens it in
  the app (number, date paid, period, monthly/yearly, amount, card) with a PDF in
  the invoice PDF's style. Fetched from Stripe when opened, owners only, and only
  for the team's own Stripe customer. They are never client invoices: not in the
  Invoices list, numbering or reports. The owner gets a "Payment received" email
  once per paid plan payment ($0 trial invoices send none). A switch that leaves
  money over (yearly → monthly) shows as a Credit note, not a payment, and sends no
  email. Negative amounts on emails and PDFs read -$53.02 instead of $-53.02.
- Expenses (paid plan): log what the business spent with date, vendor, category
  (close to the CRA's T2125 lines), amount before tax, tax paid, currency, a note
  and an optional receipt (photo or PDF up to 10 MB, kept on the private disk and
  only served to the team). Mark one billable to a client and it waits under
  "Ready to bill" until it goes on a new draft invoice or on a draft that client
  already has in the same currency: one line per expense at cost, before tax, with
  the tax of the client's province (or the draft's own). The line is a copy that
  remembers its expense; editing the expense later doesn't change the invoice.
  An expense is on one line at a time (rows locked, plus a unique link column), so
  two people billing it at once can't both succeed. Removing the line, or moving
  the invoice to the trash, makes the expense unbilled again; restoring the invoice
  takes back the ones nobody billed since. Billed expenses keep their client,
  billable setting and currency. Viewers see expenses; owners and accountants add,
  change and bill them. Deleted expenses go to the trash with their receipt, and
  expenses show in the activity history. On the free plan, expenses already
  logged can still be seen and deleted.
- Pay links on invoices: a stable link, `/i/{token}/pay`, goes straight to Stripe
  Checkout for what's owed at that moment. It's on the PDF ("Pay online · Pay $X by
  card at …"), the email's button ("Pay $X online", with the invoice page as a text
  link), and the invoice page in the app to copy. Paid invoices, businesses without
  Stripe or on the free plan get the invoice page with a note instead; drafts and
  deleted invoices aren't found. Each invoice keeps one open Checkout session (for
  23 hours), reused while the amount is the same and expired first when it changes,
  so a client can't pay twice through two sessions. Payments that arrive for an
  invoice moved to the trash are still recorded. Without online payments, the PDF
  says "View online" instead of "Pay online".
- Paid plan subscriptions with Stripe, on InvoFlow's own Stripe account
  (`STRIPE_SECRET`, `STRIPE_WEBHOOK_SECRET`, `STRIPE_PRICE_MONTHLY`,
  `STRIPE_PRICE_YEARLY`; with any missing, the paid plan can't be bought and the
  pages say so). Settings › Billing (owners only) shows the plan, renewal date and
  receipts; subscribes through Stripe Checkout (on a trial, the first charge waits
  until it ends); switches monthly ↔ yearly; cancels at the end of the paid period
  or takes that back; and opens Stripe's billing portal for the card. The webhook
  at `/stripe/billing-webhook` keeps the plan in step: started, renewed, payment
  failed, cancelled, ended. While Stripe retries a failed payment the plan stays
  paid, every page shows a banner and the owner is emailed once per attempt.
  Team deletion requests cancellation. If Stripe is unavailable, the operator
  must verify and complete cancellation separately.
- Pricing page at `/pricing`: free vs paid, monthly ($5.99) or yearly ($59, CAD),
  the 30-day trial and questions, linked from the home page header, the footer and
  the account menu ("Plan & pricing", or "Plan & billing" for owners). Owners
  upgrade from it straight to Stripe Checkout.
- Upgrade prompts: on the free plan, paid features in the sidebar carry a Pro
  badge, and using one opens a dialog with what the paid plan adds and its price
  instead of an error. Teammates who aren't the owner are asked to check with the
  owner.
- Trial banner with the days left (hidden until the next day when dismissed), and a
  one-time message when the trial has ended.
- Emails to the owner 3 days before the trial ends and once it has ended
  (`plans:send-trial-emails`, daily at 10:00), and a payment-failed email for the
  billing work in #39.
- Plans: every team is on the free or the paid plan (`config/plans.php`). New
  accounts start free and can opt into a 30-day trial on their first team.
  The free plan keeps unlimited invoices with a typed Bill to, PDFs,
  duplicating, recording payments, trash, history, business settings, search and
  data export. Saved clients and products, estimates, emailing, client portal
  links, online payments, recurring invoices, reminders, reports and teammates
  need the paid plan, checked on the server. When a trial ends nothing is deleted:
  clients and estimates already made can still be opened and deleted, links
  already sent to clients still open, and recurring schedules that come due are
  paused. The paid plan has up to 3 people; past the limit, the latest to join
  can't open the team until there's room, and they stay listed for the owner.
- Free invoice generator on the home page: make an invoice and download
  the PDF without an account, with a live preview, logo, Canadian or custom tax,
  discount, shipping, notes and payment instructions. The server renders the PDF
  without creating a saved account invoice.
- The free invoices are kept in the visitor's own browser, so they're still there
  after closing the tab. "Your invoices" lists up to 50 of them, newest first, to
  reopen, duplicate or delete. "New invoice" takes the next number (INV-001 →
  INV-002, keeping the visitor's prefix) and copies their business details. The logo
  is stored once for all of them. An invoice saved before the list existed is moved
  into it.
- Save free invoices to an account: after signing up or signing in (email, Google
  or Microsoft), InvoFlow offers to save the invoices kept in the browser to the
  account as drafts, with their payments, and the logo if the business has none yet.
  They're then removed from the browser. Numbers the account already uses are
  replaced with the next one. `php artisan stats:daily` also shows how many new
  accounts saved guest invoices each day (a daily total only).
- Home page rebuilt around the generator: the editor first, then how it works,
  Canadian tax rates, questions and what an account adds. Signed-in users go to
  their dashboard. The old `/free-invoice-generator` address redirects to it.
- Search and link previews: page title, description, canonical link and a social
  preview image rendered on the server, a sitemap at `/sitemap.xml` and a
  `/robots.txt` that keeps crawlers out of private client links. Pages other than
  the home page, Privacy and Terms are marked noindex.
- More fields in the free invoice editor: payment terms (Due on receipt, Net 7,
  15, 30, 60 or custom; picking one fills in the due date), amount paid with the
  balance due on the preview and PDF, and, under "More fields", a PO number and a
  ship-to address.
- Discounts can be a fixed amount as well as a percentage, in the free editor and
  the signed-in editor. The amount is spread across lines so each tax is worked out
  on the discounted price, and it never goes below zero.
- Daily count of guest PDFs downloaded (only the day and a number, nothing about
  the visitor). See it with `php artisan stats:daily`.
- `TRUSTED_PROXIES` setting so the app works through a tunnel (`herd share`,
  Tailscale Serve, Cloudflare Tunnel) or a load balancer: links, styles and
  forms use the tunnel's https address, and sign-in history and rate limits see
  the visitor's real address. Off by default.
- Browser tests for account, clients and settings, invoices, the client portal,
  and recurring invoices, reports and the dashboard.
- App version in the footer of signed-in and sign-in pages, read from
  `config('app.version')` (override with `APP_VERSION`).
- Error pages in the app's style for 403, 404, 419 (page expired), 429, 500 and
  503 (maintenance). With `APP_DEBUG` on, server errors still show the stack trace.
- Privacy Policy (PIPEDA) and Terms of Service pages at `/privacy` and `/terms`.
  Company name and contact email come from `LEGAL_NAME` and `CONTACT_EMAIL`.
- Footer with Privacy, Terms and the version on public, sign-in, portal and
  signed-in pages.
- "Download my data" on Profile: one JSON file with the account, sign-in history
  and records from teams you own. Save uploaded receipts and PDFs separately.
- Setup after sign-up: business name, province (or country, currency and tax
  outside Canada) and logo, then straight into the first invoice. Can be skipped.
- Duplicate an invoice or estimate from its page or the invoice list.
- Custom tax rate for businesses outside Canada (VAT, US sales tax…): a
  "Custom rate" line tax with its own name and rate, up to 3 decimals, with a
  default in Business settings.
- Bill someone without a saved client: type a name, email and address on the
  invoice. Emails, reminders, the PDF, the portal, search and reports use them.
- Bot check on sign-up (Cloudflare Turnstile). Usually invisible. Keys come from
  `TURNSTILE_SITE_KEY` and `TURNSTILE_SECRET_KEY`; leave them empty to turn it off.
- Daily email limit per team: 200 emails a day (invoices, estimates, reminders,
  invitations; a cc counts as one more), or 10 until the owner confirms their
  email. Automatic reminders over the limit go the next day; recurring invoices
  wait as drafts. Change with `DAILY_EMAIL_LIMIT` and `UNVERIFIED_DAILY_EMAIL_LIMIT`.
- Limits per network on sign-ups (10 an hour) and password reset emails
  (10 an hour).

### Changed
- Invoice creators with email access can save a draft and review the recipient,
  message and PDF before sending. Cancelling leaves the draft unsent. The manual
  status action remains available. Email confirmations now say “queued”.
- Stripe settings distinguish saved credentials from a verified payment. The
  webhook instructions include delayed payment success.
- Home page: one message, a clean invoice PDF in a minute. The "Canadian sales tax,
  already set up" section and the Canada tax questions are gone, the highlights are
  No sign-up · No watermark · Kept in your browser, and the page title and search
  description no longer mention Canada or GST/HST. The pricing page's free plan
  lists "Taxes, discounts and shipping" instead of Canadian tax names.
- Free invoice generator: a new invoice starts in the visitor's currency, from
  their browser's locale (en-CA → CAD, en-US → USD, en-GB → GBP, euro countries →
  EUR; USD otherwise). Canadian rates (GST, HST, PST, QST, RST) and the
  "GST/HST number" label only show on invoices in CAD; in other currencies the
  choices are No tax or a custom name and rate, the field is "Tax number", and the
  PDF says "Tax no.". Switching away from CAD clears a Canadian rate already
  picked. Saved guest invoices keep their currency.
- Simpler navigation. The sidebar shows only Dashboard, Invoices, Expenses and
  Clients. Estimates, Recurring, Reports and Products & services are at the top of
  the account menu; Profile, Plan & billing, Business settings, Team, Activity and
  Trash below them. On phones the tab bar is Home · Invoices · New · Expenses · Me,
  and the Me sheet lists everything else. It now scrolls when it's taller than the
  screen, and its page links show even for people with only one team (before,
  they were hidden with the team switcher).
- New accounts start on the free plan. The 30-day trial of the paid plan (no card)
  now starts when the owner asks for it: "Start 30-day free trial" in the upgrade
  prompt, on Billing and on the pricing page, or by signing up from the pricing
  page's paid plan (`/register?trial=1`). Subscribing without having tried it starts
  the trial too, so the first payment comes after the 30 days. Each account gets
  one trial, on the team made at sign-up, and not after a subscription. Accounts
  already on a trial keep it. The home page, pricing page and Terms say "try it
  free for 30 days" instead of "every new account gets it". In tests, a factory
  user's own team starts on the trial (`UserFactory::onFreePlan()` for a new
  sign-up).
- Dashboard for new accounts: the full-page welcome and its three steps are now
  one slim card ("Welcome, Jamie. Send your first invoice.") above the regular
  dashboard, with links to business details and an optional first client, a New
  invoice button and a close button. Closed, it stays closed for that person on
  that browser; it also goes away once the team has an invoice. Nothing has to be
  finished before the dashboard shows.
- Invoice and estimate PDF redesigned: Work Sans font embedded, brand accent bar,
  monogram when there's no logo, summary strip with bill-to, dates, terms and a
  highlighted amount due, aligned line-item columns, balance due shown when partly
  paid and amount paid shown on paid invoices.
- New home page: hero with a sample invoice, features, how it works and a
  call to action.
- Dashboard step 1 now opens the business setup instead of the profile, and
  its buttons go full width on phones.

### Fixed
- Checkout waits for Stripe to confirm that the previous session expired before
  replacing it. Retried payment webhooks do not duplicate payment records or receipts.
- The trial countdown counts calendar days to the end date, so it agrees with the
  date beside it: "29 days left (ends Jan 11)" on Dec 13, where it used to round
  the hours up and say 30. On the last day it says the trial ends today. The
  "trial ends in N days" email counts the same way.
- Signing in, signing up and asking for a password reset no longer fail when the
  email service does: the "confirm your email" and password reset messages, the
  new-device sign-in alert, team invitations, failed-payment, trial-ending and
  trial-ended emails are now sent by the queue worker instead of during the
  request. (Before, a mail error after signing up showed an error page even
  though the account had been made.)
- Sign-in page: "That passkey didn’t work" no longer shows as soon as the page
  loads in browsers that can't offer passkeys in autofill. It now only appears
  after "Sign in with a passkey" is pressed.
- Sending now needs a confirmed email address, as the banner says: invoices,
  estimates and reminders can't be emailed until the sender confirms theirs.
  Automatic reminders and recurring auto-sends wait until the team owner has
  confirmed theirs; until then recurring invoices are kept as drafts, with a note
  in the history. Unconfirmed accounts still get the smaller daily allowance for
  team invitations.
- The weekly activity-history cleanup (`activitylog:clean`) failed every time in
  production, because it stopped to ask for confirmation. It now runs with `--force`.
- Random test failures when running in parallel: one test turned on maintenance
  mode for every process. Maintenance mode is now kept in memory during tests.
- The full browser test suite now finishes and passes: animations are off while
  testing so buttons are still when clicked, and Playwright is pinned to 1.56.1
  (newer versions hang with the current Pest browser plugin).

### Security
- The forgot-password form gives the same answer whether or not an account uses
  that email, so it can't be used to find out who has an account.

## [0.8.0] - 2026-12-04 - Quality tooling

### Added
- TypeScript across the front end (strict `vue-tsc`), shared page types.
- Wayfinder typed routes, replacing Ziggy.
- Pest 4 unit, feature and Playwright browser tests; a totals fixture shared by
  the PHP and TypeScript tests so the live preview and saved invoice always match.
- Larastan (level 5), Pint, ESLint and Prettier.
- GitHub Actions running lint, types, static analysis, tests and browser tests.

### Fixed
- Reports CSV links pointed at a route helper that didn't exist.
- Invoice editor resize loop.
- Confirm dialogs (empty trash, delete for good) sent empty requests.

## [0.7.0] - 2026-12-04 - Business features

### Added
- Business settings: logo, address, GST/HST number, invoice defaults, numbering
  prefixes, email templates and reminder schedule.
- Canadian sales tax per line (GST, HST, QST, PST), defaulted from the client's province.
- Payments, including partial payments; partly paid, viewed and overdue statuses.
- Emailing invoices and estimates with the PDF and a private link; manual and
  automatic overdue reminders.
- Client portal: view, download, pay online, accept or decline estimates.
- Stripe Checkout using each business's own keys, with a signed webhook.
- Estimates that convert to invoices; products and services catalogue.
- Recurring invoices, optionally emailed.
- Reports: tax summary, aging and sales by client, with CSV export.

## [0.6.0] - 2026-12-04 - Sessions and history

### Added
- Team activity log and a history panel on each invoice.
- Sign-in history, including failed attempts and lockouts.
- Signed-in devices: sign out one device or all others; new-device email alert.
- Trash: invoices and clients can be restored for 30 days.
- Remembered list filters and dashboard range.

### Security
- Encrypted sessions, secure cookies, idle sign-out and security headers.

## [0.5.0] - 2026-12-04 - Sign-in and account security

### Added
- Two-factor sign-in with recovery codes, passkeys, and Google or Microsoft sign-in.
- Breached passwords refused.
- Teams with owner, accountant and viewer roles, invitations by email and a team switcher.

## [0.4.0] - 2026-12-04 - Design upgrade

### Added
- New design system and app shell: collapsible sidebar, phone tab bar,
  light/dark/device theme, toasts, confirm dialogs and a command palette.
- New dashboard (KPIs, chart, needs attention, top clients, onboarding).
- Invoice editor with live preview and draft autosave.
- Server-side search, filters, sorting, pagination and bulk actions on lists.
- Demo account seeder.

## [0.3.0] - 2026-12-04 - Fixes and upgrades

### Changed
- Upgraded to Laravel 13, Inertia 3, Vite 8 and Tailwind CSS 4.
- PDFs now made with DomPDF instead of wkhtmltopdf.

### Fixed
- Invoice and client access checks (policies and form requests).
- Client active and email status not saving; currency display.
- Duplicate client routes that broke `route:cache`.

### Added
- Email verification and a phone navigation drawer.

## [0.2.0] - 2025-08-02 - Dashboard

### Added
- Dashboard with date ranges.
- Vertical navigation bar.

### Fixed
- Users could reach other users' clients.

## [0.1.0] - 2025-07-24 - First working version

### Added
- Sign up and sign in.
- Create, edit, view and download invoices as PDF.
- Clients linked to invoices.
- Invoice list with pagination and sorting; form validation.
