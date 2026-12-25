# Design audit progress

Every finding from the December 24, 2026 design audit and where it was fixed. The full audit, with screenshots and reasoning, is the Claude Doc "InvoLeaf design audit". How things should look from now on is in [brand-guideline.md](brand-guideline.md).

Status: **Done** (merged into `uat`), **In progress**, **To do**. Everything reaches production in one release from `uat` to `master`.

## Batches

| Batch | Items | Tickets | PR | Status |
|---|---|---|---|---|
| Critical fixes | C1–C7 | #98–#104 | #105–#108, released in #109 | Done, on production |
| A. Quick wins | Link image, M8, M11, L7, L9, L14 | #110–#115 | #116 | Done |
| B. Foundations | M13–M17 | #117–#121 | #122 | Done |
| C. Brand guideline | Guideline and this file | #123 | #135 | Done |
| D. Mobile and screens | M1–M7, M9, M10, M12, M18 | #124–#134 | #136 | Done |
| E. Wording sweep | M19–M22, L1–L6, L8, L11–L13 | #137–#150 | #151 | Done |

## Critical

| ID | Finding | Ticket | Status |
|---|---|---|---|
| C1 | Emails used Laravel's stock layout; client emails were branded InvoLeaf | #103 | Done |
| C2 | Client receipt sent from InvoLeaf with no reply-to | #98 | Done |
| C3 | Reset and verify emails in Laravel's words | #99 | Done |
| C4 | Day/night switch floated over the free invoice | #100 | Done |
| C5 | Phone editor bars overlapped; 32px buttons | #104 | Done |
| C6 | Invoice field edges too faint; no focus ring | #101 | Done |
| C7 | Two navies; brand colour file out of date | #102 | Done |

## Medium

| ID | Finding | Ticket | Status |
|---|---|---|---|
| M1 | Phone controls under 44px | #124 | Done |
| M2 | Hover effects stick after a tap | #125 | Done |
| M3 | Phone side padding 12, 16 or 20px | #126 | Done |
| M4 | Day/night switch in four places (decision: footer; inside the menu on phones) | #127 | Done |
| M5 | Logo draws itself on every public page change | #128 | Done |
| M6 | Dashboard change arrows: unclear colour and wording | #129 | Done |
| M7 | Status shown three ways; "#INV-" prefix | #130 | Done |
| M8 | Paid invoice led with "Amount due $0.00" | #111 | Done |
| M9 | Client's invoice squeezed on phones | #131 | Done |
| M10 | PDF palette and monogram sizes differ from screen | #132 | Done |
| M11 | Statement always said GST/HST | #112 | Done |
| M12 | Three money formats | #133 | Done |
| M13 | Work Sans loaded from Google; fonts undocumented | #117 | Done |
| M14 | 24 one-off font sizes; 12px errors | #119 | Done |
| M15 | Side columns 300/320/360px; uneven card gaps | #120 | Done |
| M16 | 13 radii, 4 button heights, 3 backdrops, no z-index scale | #121 | Done |
| M17 | Colour tokens not usable as classes; navy with 7 names | #118 | Done |
| M18 | Night mode: monograms vanish, buttons lose shadow, browser bar colour | #134 | Done |
| M19 | Paid plan called Pro, Paid and "the paid plan" (decision: Pro) | #137 | Done |
| M20 | Menu labels don't match page titles | #138 | Done |
| M21 | Optional fields marked three ways | #139 | Done |
| M22 | Individual wording mistakes | #140 | Done |

## Low

| ID | Finding | Ticket | Status |
|---|---|---|---|
| L1 | Five kinds of Save button | #141 | Done |
| L2 | Different verbs for the same action | #142 | Done |
| L3 | Straight apostrophes | #143 | Done |
| L4 | British -ise; uncontracted errors | #144 | Done |
| L5 | Toast full stops and grammar | #145 | Done |
| L6 | Three date formats; "$532.5" | #146 | Done |
| L7 | Title Case browser tab | #114 | Done |
| L8 | "Total, tap to see"; two link styles | #147 | Done |
| L9 | Version shown to visitors | #115 | Done |
| L10 | Phone tab labels 11px (kept as the floor) | #119 | Done |
| L11 | Icon sizes written out | #148 | Done |
| L12 | Motion timings outside tokens; unused breakpoint | #149 | Done |
| L13 | Missing and duplicate h1s | #150 | Done |
| L14 | App name fell back to "Laravel" | #113 | Done |
| L15 | Plain-text emails messy | #103 | Done |

## Also needed before launch

- Production sends from a verified involeaf.com address, not the test sandbox.
- Rename the plan's product in Stripe to "InvoLeaf Pro": receipt lines show Stripe's product name.
- While involeaf.com is password-protected, the email logo can't load in inboxes. Allow `/images/email/` without the password, or wait for launch.
- Check every email in real Gmail and Outlook, on a phone and a computer.
