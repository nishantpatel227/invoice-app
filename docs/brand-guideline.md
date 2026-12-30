# InvoLeaf brand guideline

How InvoLeaf looks, sounds and is built. The code is the source of truth: colours, sizes and spacing live in `resources/css/app.css`, and this page explains them. If they disagree, fix the one that's wrong and update the other in the same change.

Last updated: December 29, 2026 (the motto: consistency, and what it means).

## The motto: consistency

The same thing looks, sits and behaves the same everywhere. Before adding something, find where the app already does it and do it that way.

- **Gaps:** cards are always `gap-stack` apart and pad with `p-card` / `px-card`, never a number of their own.
- **Hierarchy:** one page title, 20px card titles, one navy button per view. On phones that button comes first, full width, when a page has several.
- **Sizes and corners:** only the ones in sections 3 and 5, in `<style>` blocks too.
- **Motion:** only the shared speeds, and none with reduced motion.
- **Clicks:** as few as possible. No action shown twice (an empty list has its button in the empty box only), a second fast click never does it again, and tap targets don't overlap.
- **Simple:** if a screen works without it, leave it out.

`tests/Browser/ConsistencyTest.php`, `HeadingsTest.php`, `TapTargetsTest.php` and the `Unit` token tests check this on every signed-in page. Add new pages to them.

## 1. Logo

The logo is the leaf-and-page mark followed by the wordmark "InvoLeaf".

| Part | Colour (day) | Colour (night or on navy) |
|---|---|---|
| Page (mark) | `#2b59c3` | White |
| Leaf | Gradient `#7fdcff` → `#2e8be6` | Same gradient |
| Wordmark | Navy `#0f1f56` | White |

**Files.** `resources/js/Components/InvoLeafLogo.vue` (full logo) and `InvoLeafMark.vue` (mark only) in the app; SVGs in `design/involeaf-logo/`; PNGs for email in `public/images/email/` (`logo.png`, `logo-on-dark.png`, 274×56, shown at 137×28). Email apps don't show SVG, so emails always use the PNGs.

**Sizes.**

| Where | Size |
|---|---|
| Public header, app sidebar, public footer | Full logo, 28px tall |
| Sign-in, sign-up and password pages | Full logo, 36px tall on phones, 40px on computers, lined up with the form |
| App sidebar collapsed, phone top bar | Mark, 32px and 28px |
| Client page footer ("Sent with InvoLeaf", free plan only) | Mark, 16px |
| Emails | Full logo PNG, 28px tall |

**Motion.** The logo draws itself (`.logo-draw`) only in the public header, once per visit. Everywhere else it is still: the footer, the sidebar, emails. The leaf may sway on hover in the header. With reduced motion turned on, nothing moves.

**Don'ts.** Don't recolour the leaf, stretch or rotate the logo, put it on a busy photo, or use it on a business's own documents: invoices, estimates, statements, receipts and client emails carry the business's brand, not InvoLeaf's.

## 2. Colour

### Brand colours (the same day and night)

| Name | Value | Use |
|---|---|---|
| Navy | `#0f1f56` | Text, the wordmark, main buttons, the sidebar. **The one brand navy.** |
| Blue | `#2b63d9` | The second colour that spreads across a button on hover |
| Ice | `#a6d8ff` | Main buttons at night; accents on navy |
| Sky | `#d3eaff` | The light blue behind public pages and the top of app pages |
| Gold | `#f2b230` (night `#fbc54a`) | The third colour: what's chosen, and money coming in. Never a button |

**Gold marks a choice**: a selected tab, filter, period or currency, a ticked checkbox, a switch that's on, and a client's yes to an estimate. Money collected is navy, money still owed is ice blue; never gold. Money over time is a line over a soft gradient of its own colour (`--line-in`, and `--line-soft` for what it's compared with), stopping at today. On the sign-in pages it is a small leaf of its own in the panel, never blended into the blue: the mix turns grey. Text on gold is always navy. Gold on white is only 1.9:1, so never use it for text or for the only edge of something on white. In code it's `--highlight`, named for its job.

### Roles

Screens use roles, not raw colours. Each role is a Tailwind class (`bg-card`, `text-muted-foreground`, `bg-paid-bg` …). Night mode changes the role's value; the class stays the same.

| Role | Day | Night | Use |
|---|---|---|---|
| `foreground` | Navy | `#ffffff` | Main text |
| `background` / `page` | `#ffffff` / `#f4f7fb` | `#141926` | Page behind cards |
| `card` | `#ffffff` | `#20273a` | Cards, menus, fields |
| `muted` / `muted-foreground` | `#eef2f9` / `#56607a` | `#2d364c` / `#c4cbd9` | Quiet surfaces and secondary text |
| `border` / `input` | `#dde4ef` / `#8792ab` | `#343d52` / `#8490aa` | Dividers / field edges |
| `primary` | `#2b59c3` | `#cfdcff` | Links, focus rings, selected items |
| `button` / `button-foreground` | Navy / white | Ice / navy | Main buttons |
| `highlight` / `highlight-foreground` | `#f2b230` / navy | `#fbc54a` / navy | What's chosen |
| `highlight-soft` / `highlight-soft-foreground` | `#fdf1d4` / `#7a4a05` | `#4d3a12` / `#fde9b0` | Quiet gold surfaces |
| `destructive` | `#b91c1c` | `#ffd3cf` | Errors, delete |

### Status colours

Every invoice and estimate status has one pair, used in the app, on the client's page and in PDFs.

| Status | Day (text on fill) | Night |
|---|---|---|
| Draft, Void | `#56607a` on `#eef2f9` | `#d5dcec` on `#374056` |
| Sent | Navy on `#e4e8f1` | White on `#4a5878` |
| Viewed | `#1c5468` on `#e3eef2` | `#cdeaf5` on `#285366` |
| Partly paid | `#8a4b08` on `#fff3d6` | `#fde08a` on `#5f4a14` |
| Paid | `#14613a` on `#d3f5de` | `#c9f7da` on `#1f5a3f` |
| Overdue | `#b91c1c` on `#fef2f2` | `#ffd3cf` on `#6b2e2e` |

### Invoice paper

Invoices are white paper day and night, like the PDF, using the `paper-*` colours: ink `#0f172a`, text `#334155`, quiet `#5b6b85`, dividers `#dbe3ef`, field edges `#7a87a2`, links `#2149a5`.

### Contrast

Text must reach 4.5:1 against its background (3:1 for large text and field edges). Checked pairs:

| Pair | Day | Night |
|---|---|---|
| Text on page | 14.5:1 | 17.5:1 |
| Secondary text on card | 6.3:1 | 9.1:1 |
| Links on card | 6.3:1 | 10.9:1 |
| Button text on button | 15.5:1 | 10.3:1 |
| Error text on card | 6.5:1 | 11.0:1 |
| Navy on gold | 8.3:1 | 9.8:1 |
| Text on soft gold | 6.7:1 | 9.0:1 |
| Status pills (lowest: Draft) | 5.6:1 | 6.5:1 |
| Field edge on card (non-text, 3:1) | 3.1:1 | 4.6:1 |
| Paper field edge on paper | 3.6:1 | 3.6:1 |

`design/involeaf-logo/colors.css` is generated from `app.css` (`node design/involeaf-logo/build-colors.mjs`); a test fails if it drifts. Each colour value is written once in `app.css`: roles that share a colour point to it.

## 3. Type

**Typefaces.** Work Sans for all text. Mona Sans (wide, bold) only for display headings: the home page headline, page titles and big numbers. Both ship with the app; nothing loads from Google. PDFs embed Work Sans; emails fall back to the system font.

**Scale.** Seven steps. Don't add others.

| Class | Size | Use |
|---|---|---|
| `text-xs` | 12px | Captions, table headers, badges |
| `text-sm` | 14px | Most app text, buttons, field errors |
| `text-base` | 16px | Body text on public pages, fields on phones |
| `text-lg` | 20px | Lead lines |
| `text-xl` | 24px | Large titles |
| `text-2xl` | 24px | Big amounts in cards |
| `text-3xl` | 32px | Page totals (28px for the "Invoice" title on paper) |

Display headings have their own sizes in Mona Sans: `.hero-title` (home headline), `.home-title` (public page titles: Pricing, legal, errors), `.form-title` (beside a form), `.app-title` (signed-in page titles).

**Rules.** Nothing under 12px. Card titles use `.ct`: 20px with an icon. Fields are 16px on phones so iPhones don't zoom. Numbers use tabular figures (`.num`).

## 4. Space and layout

| Token | Phones | Tablet up | Use |
|---|---|---|---|
| `p-card` | 16px | 24px | Inside cards (`.panel`) |
| `gap-stack` | 16px | 24px | Between cards on a page |
| `--aside-w` | — | 320px | The side column on detail pages (`grid-cols-main-aside`) |

**8-point grid.** 8, 16, 24, 32 and 48px between things; 4 and 12px only inside a control or a row. The invoice paper keeps its own spacing, to match the PDF.

**Light and glass.** The page is near white with one soft light from the top right. Cards are white with a fine edge. Only what floats is glass: the switches, search, tab bar, save bar and menus.

Design for a 390px phone first, then widen. No page scrolls sideways at any width.

## 5. Shape

**Corner radii.** Five: `rounded-sm` 6px (chips, status labels, checkboxes, counts), `rounded-md` 12px (fields, menu items, small cards), `rounded-lg` 16px (cards), `rounded-xl` 24px (panels, sheets, modals), `rounded-full` (buttons only, plus avatars and the day/night switch).

**Round means button.** Buttons are round; small controls that hold a choice (tabs, filters, the period, status labels) are rounded rectangles, so the two are never confused. Up to four choices sit in one track (12px corners, 8px for the choice). Five or more become separate chips on phones and scroll sideways.

**Buttons.** Three sizes: `btn-sm` 32px (in rows and cards; flat, no shadow), `btn-md` 40px (default), `btn-lg` 48px (only where asked for). On phones buttons are 48px tall. The main public button, `.btn-duo`, is 48px on phones and 40px from tablets. On phones, anything you tap is at least 44px tall. Kinds: `btn-primary` (one per view, the main action), `btn-secondary`, `btn-ghost`, `btn-danger`, `btn-icon`.

**Layers.** `z-raised` 1 · `z-sticky` 10 · `z-bar` 20 · `z-nav` 30 · `z-overlay` 40 · `z-modal` 50 · `z-toast` 60. One backdrop colour, `bg-backdrop`, behind every modal and sheet.

**Motion.** Speeds: `--dur-fast` 150ms (colour changes), `--dur-base` 250ms (moves), `--dur-slow` 450ms (entrances), `--dur-long` 800ms (charts, counters, the logo drawing), `--stagger` 60ms between items, all with `--ease-out`. Things that repeat while you wait: `--dur-spin` 700ms, `--dur-sway` 900ms, `--dur-shimmer` 1.5s, `--dur-loop` 1.8s (the loading logo). No raw timings in CSS. Everything respects reduced motion.

**Icons.** Lucide, sized with `ic-sm` 14px, `ic` 16px (beside text), `ic-md` 20px, `ic-lg` 24px. Never written-out sizes.

**Breakpoints.** Tailwind's sm 640, md 768, lg 1024, xl 1280. Phones are below md.

## 6. Components and patterns

- **Day/night switch:** in the footer on public pages; signed in, in the account menu, or the "Me" sheet on phones. Signed-in pages have no footer. It follows the device until someone picks; signed-in choices are saved.
- **Fields:** label above, "(optional)" after the label for optional fields, hint below, error below in 14px red. Required fields carry no mark.
- **Status:** always a label with a dot, 6px corners and the status colours above. A paid invoice says "Paid in full".
- **Money:** as Intl writes it in English (Canada): "$1,234.50", "US$1,234.50", "€1,234.50", "JP¥1,500". Add the code only after a bare "$" where currencies mix or the reader is outside the app ("$1,234.50 CAD"), never twice. Chart axes may round ("$533", "$2.5k"), never one decimal.
- **Tax:** an invoice with one tax shows it once, in the totals. A tax on each line appears only when the lines differ.
- **No repeats:** a detail shows once per screen or email. If the box below has the amount and due date, the message above doesn't repeat them.
- **Dates:** "Dec 24, 2026", in lists, messages and emails alike. Short forms ("Dec 24") only on chart labels and in date ranges.
- **Headings:** one h1 per page. In the app it's the page title; on the client's invoice it's the sheet's "Invoice".

## 7. Voice and wording

InvoLeaf talks like a capable friend who does the books: plain, warm, short.

- **Sentence case** everywhere: buttons, titles, tabs, emails, page titles ("Free invoice generator"). Document names (Privacy Policy, Terms of Service) keep capitals.
- **Canadian spelling with -ize:** "recognize", "colour", "cheque".
- **Contractions and curly apostrophes:** "it's", "can't", "you're".
- **Full stops** end sentences, including every toast ("Invoice sent."). Labels and buttons have none.
- **Checked in code:** `tests/Unit/WordingTest.php` fails on "paid plan", old page names, "Optional" placeholders, straight apostrophes, British -ise, uncontracted errors, toasts without a full stop, and written-out icon sizes.
- **One name per thing:** the paid plan is **Pro**. A menu label, the page title it opens, search and toasts use the same words.
- **One verb per action:** "New …" to create a record (New invoice, New client, New expense, New product or service); "Add line" for lines; "Choose" to pick; "Save" for something new and "Save changes" when editing; "Move to trash" when it can be restored, "Delete for good" when it can't. A dialog's way out says what it keeps when "Cancel" would be confusing ("Keep Pro" next to "Cancel Pro").
- **Email subjects:** "Label: details" ("Reminder: Invoice INV-00041 is overdue", "Payment receipt: $500.00 CAD for INV-00041"), or "Invoice INV-00041 from Alex Martin Design".
- **Say what happened and what to do next**, without blame: "That link has expired. Ask for a new one."

## 8. Emails

Two layouts, both 600px wide, with phone and night styles and plain-text versions.

- **InvoLeaf layout** (account, team, billing): InvoLeaf logo, navy buttons 48px tall, footer "InvoLeaf, operated by {legal name} · support address", signed "The InvoLeaf team".
- **Business layout** (everything a business's client receives): the business's logo or name at the top, its address and contact details in the footer, "Sent with InvoLeaf. Reply to this email to reach {business}." No InvoLeaf header. Sent from the business's name, replies go to the business.
- **Subjects:** "Invoice INV-00026 from Alex Martin Design".

## 9. Phones: Safari and Chrome

Most people open InvoLeaf in a phone browser, so the browser's own bars take part of the screen. Design for what's left.

| Browser | Page area to check | Bars |
|---|---|---|
| Safari on iPhone | 393 × 659 | Address bar and home bar at the bottom |
| Chrome on Android | 412 × 783 | Address bar at the top |
| Smallest phones | 320 and 360 wide | Nothing scrolls sideways |

- **The first screen does the job.** The page's title, its main number or first field, and the main button are visible without scrolling on 393 × 659.
- **Bottom bars stack.** The tab bar allows for the iPhone home bar (`--tabbar-h`), and a save bar sits 12px above it. Nothing you need to read or tap may end up under the round New button when the page is scrolled to its end.
- **Fields are 16px** so Safari doesn't zoom in when one is tapped.
- **Use `dvh`, not `vh`,** because the bars shrink and grow while scrolling.
- **The browser's bar matches the page** by day and night (`theme-color`).
- **Check both engines.** Safari and Chrome draw date fields, selects and sticky bars differently. Chrome on an iPhone uses Safari's engine.

## 10. Marketing

Posts, ads, store pictures and landing pages live in [`marketing/`](../marketing/README.md). They follow this guide, plus:

- **Lead with the free invoice:** "Free invoice generator. No sign-up, no watermark, and we never keep a copy."
- **Show the real app** on a phone, from demo data. Never a drawn mock screen, and never a real customer's invoice.
- **Colour:** navy, white and sky lead; gold is one small accent. The leaf shape appears once per picture.
- **Type:** Mona Sans (wide, bold) for the headline, Work Sans for everything else.
- **Facts must match the app.** Prices and limits come from `config/plans.php` and the Pricing page. No invented reviews, customer numbers or awards.
