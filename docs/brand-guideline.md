# InvoLeaf brand guideline

How InvoLeaf looks, sounds and is built. The code is the source of truth: colours, sizes and spacing live in `resources/css/app.css`, and this page explains them. If they disagree, fix the one that's wrong and update the other in the same change.

Last updated: December 24, 2026 (design audit, #98–#121).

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
| Public header, sign-in, app sidebar, public footer | Full logo, 28px tall |
| App sidebar collapsed, phone top bar | Mark, 32px and 28px |
| Client page footer ("Sent with InvoLeaf") | Mark, 16px |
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
| `text-lg` | 18px | Lead lines |
| `text-xl` | 20px | Card titles that need weight |
| `text-2xl` | 24px | Big amounts in cards |
| `text-3xl` | 28px | Page totals, the "Invoice" title on paper |

Display headings have their own sizes in Mona Sans: `.hero-title` (home headline), `.home-title` (public page titles: Pricing, legal, errors), `.form-title` (beside a form, capped at 36px), `.app-title` (signed-in page titles).

**Rules.** Nothing under 12px, except the phone tab bar's labels and counts (11px). Fields are 16px on phones so iPhones don't zoom. Numbers use tabular figures (`.num`).

## 4. Space and layout

| Token | Phones | Tablet up | Use |
|---|---|---|---|
| `p-card` | 16px | 20px | Inside cards (`.panel`) |
| `gap-stack` | 16px | 24px | Between cards on a page |
| `--aside-w` | — | 320px | The side column on detail pages (`grid-cols-main-aside`) |

Design for a 390px phone first, then widen. No page scrolls sideways at any width.

## 5. Shape

**Corner radii.** Five: `rounded-sm` 6px (chips, checkboxes), `rounded-md` 12px (fields, menu items, small cards), `rounded-lg` 16px (cards), `rounded-xl` 24px (panels, sheets, modals), `rounded-full` (buttons, pills).

**Buttons.** Three sizes: `btn-sm` 32px, `btn-md` 40px (default), `btn-lg` 48px (default for the main public button, `.btn-duo`). On phones, anything you tap is at least 44px tall. Kinds: `btn-primary` (one per view, the main action), `btn-secondary`, `btn-ghost`, `btn-danger`, `btn-icon`.

**Layers.** `z-raised` 1 · `z-sticky` 10 · `z-bar` 20 · `z-nav` 30 · `z-overlay` 40 · `z-modal` 50 · `z-toast` 60. One backdrop colour, `bg-backdrop`, behind every modal and sheet.

**Motion.** Three speeds: `--dur-fast` 150ms (colour changes), `--dur-base` 250ms (moves), `--dur-slow` 450ms (entrances), with `--ease-out`. Everything respects reduced motion.

## 6. Components and patterns

- **Day/night switch:** in the footer on every page; on phones, inside the menu (the app's "Me" sheet). It follows the device until someone picks; signed-in choices are saved.
- **Fields:** label above, "(optional)" after the label for optional fields, hint below, error below in 14px red. Required fields carry no mark.
- **Status:** always a pill with the status colours above. A paid invoice says "Paid in full".
- **Money:** the currency's symbol and two decimals ("$1,234.50"); add the code where currencies mix ("$1,234.50 CAD").
- **Dates:** "Dec 24, 2026". Short forms ("Dec 24") only where the year is obvious.

## 7. Voice and wording

InvoLeaf talks like a capable friend who does the books: plain, warm, short.

- **Sentence case** everywhere: buttons, titles, tabs, emails, page titles ("Free invoice generator"). Document names (Privacy Policy, Terms of Service) keep capitals.
- **Canadian spelling with -ize:** "recognize", "colour", "cheque".
- **Contractions and curly apostrophes:** "it's", "can't", "you're".
- **Full stops** end sentences, including toasts ("Invoice sent."). Labels and buttons have none.
- **One name per thing:** the paid plan is **Pro**. A menu label, the page title it opens, search and toasts use the same words.
- **One verb per action:** "New invoice" to create, "Add line item" to add to something, "Save" on forms and "Save changes" when editing, "Move to trash" when it can be restored.
- **Say what happened and what to do next**, without blame: "That link has expired. Ask for a new one."

## 8. Emails

Two layouts, both 600px wide, with phone and night styles and plain-text versions.

- **InvoLeaf layout** (account, team, billing): InvoLeaf logo, navy buttons 48px tall, footer "InvoLeaf, operated by {legal name} · support address", signed "The InvoLeaf team".
- **Business layout** (everything a business's client receives): the business's logo or name at the top, its address and contact details in the footer, "Sent with InvoLeaf. Reply to this email to reach {business}." No InvoLeaf header. Sent from the business's name, replies go to the business.
- **Subjects:** "Invoice INV-00026 from Alex Martin Design".
