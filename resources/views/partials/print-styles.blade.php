    <style>
        /* Work Sans, the app's font, embedded from resources/fonts (DomPDF can't load web fonts) */
        @font-face { font-family: 'Work Sans'; font-weight: 400; font-style: normal; src: url('{{ resource_path('fonts/WorkSans-Regular.ttf') }}') format('truetype'); }
        @font-face { font-family: 'Work Sans'; font-weight: 500; font-style: normal; src: url('{{ resource_path('fonts/WorkSans-Medium.ttf') }}') format('truetype'); }
        @font-face { font-family: 'Work Sans'; font-weight: 600; font-style: normal; src: url('{{ resource_path('fonts/WorkSans-SemiBold.ttf') }}') format('truetype'); }
        @font-face { font-family: 'Work Sans'; font-weight: 700; font-style: normal; src: url('{{ resource_path('fonts/WorkSans-Bold.ttf') }}') format('truetype'); }

        @page { margin: 0; }
        * { box-sizing: border-box; }
        body { font-family: 'Work Sans', DejaVu Sans, sans-serif; color: #334155; font-size: 10px; line-height: 1.5; margin: 0; padding: 52px 52px 72px; }
        table { width: 100%; border-collapse: collapse; }
        td, th { vertical-align: top; padding: 0; }
        .r { text-align: right; }
        .muted { color: #5b6b85; } /* the header's small print */
        /* Colours: the paper-* set in app.css, so screen and PDF match (#132). PdfPaletteTest keeps it that way. */
        .dark { color: #0f172a; }
        .label { color: #0f172a; font-size: 10px; font-weight: 600; margin-bottom: 2px; }

        /* DomPDF sets Work Sans low in its line, so boxes have less padding above the text than below it */

        /* Header */
        .brand-name { font-size: 15px; font-weight: 700; color: #0f172a; margin-bottom: 4px; }
        .monogram { width: 44px; margin-bottom: 12px; }
        .monogram td { width: 44px; height: 36.5px; padding-bottom: 7.5px; border-radius: 10px; background: #0f1f56; color: #fff; font-size: 15px; font-weight: 700; text-align: center; vertical-align: middle; }
        .doc-title { font-size: 30px; font-weight: 700; color: #0f172a; letter-spacing: -0.5px; line-height: 1; margin: 0; }
        .doc-number { font-size: 11px; color: #5b6b85; margin-top: 6px; }
        .pill { display: inline-block; margin-top: 10px; padding: 1px 10px 5px; border-radius: 10px; font-size: 8px; font-weight: 600; text-transform: uppercase; letter-spacing: .8px; background: #eef2f9; color: #56607a; }
        /* The app's day status colours (app.css --draft-bg … --overdue-fg), so the PDF matches the screen (#130) */
        .pill.sent { background: #e4e8f1; color: #0f1f56; }
        .pill.viewed { background: #e3eef2; color: #1c5468; }
        .pill.partial, .pill.expired { background: #fff3d6; color: #8a4b08; }
        .pill.paid, .pill.accepted, .pill.converted { background: #d3f5de; color: #14613a; }
        .pill.overdue, .pill.declined { background: #fef2f2; color: #b91c1c; }

        /* Summary strip */
        /* Edge to edge, with its columns on the same lines as everything else */
        .summary { width: 816px; margin: 28px -52px 0; table-layout: fixed; background: #f8fafc; border-top: 1px solid #dbe3ef; border-bottom: 1px solid #dbe3ef; }
        .summary td.cell { padding: 16px 12px 16px 0; }
        .summary td.cell.first { padding-left: 52px; }
                .summary .gap { margin-top: 10px; }
        .due-card { background: #0f1f56; color: #fff; border-radius: 8px; padding: 11px 16px 17px; margin: 16px 0; }
        .due-card .label { color: #fff; }
        .due-card .amount { font-size: 19px; font-weight: 700; line-height: 1.2; }
        .due-card .sub { color: #dfe8fb; font-size: 10px; margin-top: 2px; }

        /* Line items */
        .items { margin-top: 28px; table-layout: fixed; }
        /* One bar behind the headings: a background per cell shows pale seams between them */
        .items .bar { position: absolute; top: 0; left: 0; width: 712px; height: 30px; background: #0f1f56; border-radius: 6px; }
        .items th span { position: relative; }
        .items th { position: relative; height: 25px; vertical-align: middle; color: #fff; font-size: 10px; font-weight: 600; padding: 0 12px 5px; text-align: left; }
        .items th.r { text-align: right; }
        .items td { padding: 8.5px 12px 13.5px; border-bottom: 1px solid #f1f4f9; }
        .items td.r { white-space: nowrap; }
                .item-more { margin-top: 2px; }
        .items td.tax-tag { white-space: normal; } /* two taxes, like GST + QST, need two lines */

        /* Totals */
        .totals-wrap { margin-top: 18px; }
        .totals { width: 100%; }
        .totals td { padding: 1.5px 12px 6.5px; }
        .totals td.name { padding-left: 0; font-weight: 600; color: #0f172a; }
        .totals .total td { border-top: 1px solid #dbe3ef; padding-top: 7.5px; font-size: 12px; font-weight: 700; color: #0f172a; }
        .balance { margin-top: 10px; background: #f1f4f9; border-radius: 8px; }
        .balance td { padding: 7px 12px 13px; font-weight: 700; color: #0f172a; font-size: 12px; }

        .balance td.later { padding-top: 0; font-weight: 400; font-size: 10px; }

        .pay { margin-top: 24px; border: 1px solid #dbe3ef; border-left: 3px solid #2b59c3; border-radius: 6px; padding: 10px 14px; background: #eaf2fe; }
        .pay a { color: #2149a5; text-decoration: none; word-wrap: break-word; }

        .notes { margin-top: 32px; }
        .notes td { padding-right: 20px; }

        footer { position: fixed; bottom: 28px; left: 52px; right: 52px; border-top: 1px solid #dbe3ef; padding-top: 10px; color: #5b6b85; font-size: 9px; }
    </style>
