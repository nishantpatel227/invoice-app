<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $invoice->label() }} {{ $invoice->invoice_number }}</title>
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
        .muted { color: #64748b; }
        .dark { color: #0f172a; }
        .label { color: #5b6b85; font-size: 9px; font-weight: 500; margin-bottom: 2px; }

        /* DomPDF sets Work Sans low in its line, so boxes have less padding above the text than below it */

        /* Header */
        .brand-name { font-size: 15px; font-weight: 700; color: #0f172a; margin-bottom: 4px; }
        .monogram { width: 42px; margin-bottom: 12px; }
        .monogram td { width: 42px; height: 34.5px; padding-bottom: 7.5px; border-radius: 10px; background: #2b59c3; color: #fff; font-size: 15px; font-weight: 700; text-align: center; vertical-align: middle; }
        .doc-title { font-size: 30px; font-weight: 700; color: #0f172a; letter-spacing: -0.5px; line-height: 1; margin: 0; }
        .doc-number { font-size: 11px; color: #64748b; margin-top: 6px; }
        .pill { display: inline-block; margin-top: 10px; padding: 1px 10px 5px; border-radius: 10px; font-size: 8px; font-weight: 600; text-transform: uppercase; letter-spacing: .8px; background: #f1f5f9; color: #475569; }
        .pill.paid, .pill.accepted { background: #dcfce7; color: #166534; }
        .pill.overdue, .pill.declined { background: #fee2e2; color: #991b1b; }
        .pill.sent, .pill.viewed { background: #dfe8fb; color: #2149a5; }
        .pill.partial { background: #fef3c7; color: #92400e; }

        /* Summary strip */
        .summary { margin-top: 32px; background: #f8fafc; border-top: 1px solid #e2e8f0; border-bottom: 1px solid #e2e8f0; }
        .summary td.cell { padding: 16px 18px; }
        .summary td.cell.first { padding-left: 16px; }
        .summary .bill-name { font-size: 11.5px; font-weight: 600; color: #0f172a; }
        .summary .gap { margin-top: 10px; }
        .due-card { background: #2b59c3; color: #fff; border-radius: 8px; padding: 11px 16px 17px; margin: 10px 0; }
        .due-card .label { color: #eaf0fd; }
        .due-card .amount { font-size: 19px; font-weight: 700; line-height: 1.2; }
        .due-card .sub { color: #dfe8fb; font-size: 8.5px; margin-top: 2px; }

        /* Line items */
        .items { margin-top: 28px; table-layout: fixed; }
        /* One bar behind the headings: a background per cell shows pale seams between them */
        .items .bar { position: absolute; top: 0; left: 0; width: 712px; height: 30px; background: #0f1f56; border-radius: 6px; }
        .items th span { position: relative; }
        .items th { position: relative; height: 25px; vertical-align: middle; color: #fff; font-size: 9.5px; font-weight: 600; padding: 0 12px 5px; text-align: left; }
        .items th.r { text-align: right; }
        .items td { padding: 8.5px 12px 13.5px; border-bottom: 1px solid #eef2f7; }
        .items td.r { white-space: nowrap; }
        .item-title { font-weight: 600; color: #0f172a; }
        .item-more { color: #64748b; font-size: 9px; margin-top: 2px; }
        .items td.tax-tag { color: #64748b; white-space: normal; } /* two taxes, like GST + QST, need two lines */

        /* Totals */
        .totals-wrap { margin-top: 18px; }
        .totals { width: 100%; }
        .totals td { padding: 1.5px 12px 6.5px; }
        .totals .total td { border-top: 1px solid #e2e8f0; padding-top: 7.5px; font-size: 12px; font-weight: 700; color: #0f172a; }
        .balance { margin-top: 10px; background: #f1f4f9; border-radius: 8px; }
        .balance td { padding: 7px 12px 13px; font-weight: 700; color: #0f172a; font-size: 12px; }

        .pay { margin-top: 24px; border: 1px solid #dfe8fb; border-left: 3px solid #2b59c3; border-radius: 6px; padding: 10px 14px; background: #f8faff; }
        .pay a { color: #2b59c3; text-decoration: none; word-wrap: break-word; }

        .notes { margin-top: 32px; }
        .notes td { padding-right: 20px; }

        footer { position: fixed; bottom: 28px; left: 52px; right: 52px; border-top: 1px solid #e2e8f0; padding-top: 10px; color: #64748b; font-size: 8px; }
    </style>
</head>
<body>
@php
    $money = fn ($amount) => \App\Support\Money::format($amount, $invoice->currency);
    $qty = fn ($q) => rtrim(rtrim(number_format((float) $q, 2), '0'), '.');
    $billTo = $invoice->billTo();
    $isEstimate = $invoice::TYPE === 'estimate';
    $status = $invoice->display_status;
    $statusLabel = ['draft' => 'Draft', 'sent' => 'Sent', 'viewed' => 'Sent', 'partial' => 'Partly paid', 'paid' => 'Paid', 'overdue' => 'Overdue',
        'accepted' => 'Accepted', 'declined' => 'Declined', 'expired' => 'Expired', 'converted' => 'Accepted'][$status] ?? ucfirst($status);
    $showTax = $invoice->items->contains(fn ($i) => $i->tax_code && $i->tax_code !== 'none');
    $name = $business['name'] ?: $invoice->from_name;
    $initials = collect(preg_split('/\s+/', trim((string) $name)))->filter()->take(2)->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)))->implode('');
    $contact = collect([$business['email'] ?? null, $business['phone'] ?? null, $business['website'] ?? null])->filter();
    $paidSoFar = $invoice->payments->sum('amount');
    // Fixed column widths: DomPDF's automatic widths push right-aligned headings off their values
    $cols = $showTax ? ['item' => 44, 'qty' => 9, 'rate' => 16, 'tax' => 13, 'amount' => 18] : ['item' => 52, 'qty' => 10, 'rate' => 18, 'amount' => 20];
@endphp

<footer>
    <table>
        <tr>
            <td>{{ $name }}@if (! empty($business['tax_number'])) &middot; {{ $business['tax_label'] ?? 'GST/HST' }} {{ $business['tax_number'] }}@endif</td>
            <td class="r">{{ $invoice->label() }} {{ $invoice->invoice_number }}</td>
        </tr>
    </table>
</footer>

{{-- Header: who it's from, what it is --}}
<table>
    <tr>
        <td style="width: 58%;">
            @if ($logo)
                <img src="{{ $logo }}" style="max-height: 52px; max-width: 200px; margin-bottom: 12px;" alt="">
            @else
                <table class="monogram"><tr><td>{{ $initials ?: '•' }}</td></tr></table>
            @endif
            <div class="brand-name">{{ $name }}</div>
            @foreach ($business['address'] ?? [] as $line)<div class="muted">{{ $line }}</div>@endforeach
            @if ($contact->isNotEmpty())<div class="muted">{{ $contact->implode('  ·  ') }}</div>@endif
            @if (! empty($business['tax_number']))<div class="muted">{{ $business['tax_label'] ?? 'GST/HST' }} {{ $business['tax_number'] }}</div>@endif
        </td>
        <td class="r">
            <p class="doc-title">{{ $invoice->label() }}</p>
            <div class="doc-number">#{{ $invoice->invoice_number }}</div>
            @unless ($guest ?? false)<span class="pill {{ $status }}">{{ $statusLabel }}</span>@endunless
        </td>
    </tr>
</table>

{{-- Who it's for, the dates, and the number that matters --}}
<table class="summary">
    <tr>
        <td class="cell first" style="width: 36%;">
            <div class="label">Bill to</div>
            <div class="bill-name">{{ $billTo['name'] ?: '—' }}</div>
            @foreach ($billTo['lines'] as $line)<div class="muted">{{ $line }}</div>@endforeach
            @if ($billTo['email'])<div class="muted">{{ $billTo['email'] }}</div>@endif
            @if ($invoice->ship_to)
                <div class="label gap">Ship to</div>
                @foreach (preg_split('/\R/', $invoice->ship_to, -1, PREG_SPLIT_NO_EMPTY) as $line)<div class="muted">{{ $line }}</div>@endforeach
            @endif
        </td>
        <td class="cell" style="width: 20%;">
            <div class="label">Issued</div>
            <div class="dark">{{ $invoice->date?->format('M j, Y') ?? '—' }}</div>
            <div class="label gap">{{ $isEstimate ? 'Valid until' : 'Due' }}</div>
            <div class="dark">{{ ($isEstimate ? $invoice->valid_until : $invoice->due_date)?->format('M j, Y') ?? '—' }}</div>
        </td>
        <td class="cell" style="width: 18%;">
            @unless ($isEstimate)
                <div class="label">Terms</div>
                <div class="dark">{{ $invoice->payment_terms ?: '—' }}</div>
            @endunless
            @if ($invoice->po_number)
                <div class="label {{ $isEstimate ? '' : 'gap' }}">PO number</div>
                <div class="dark">{{ $invoice->po_number }}</div>
            @endif
        </td>
        <td style="width: 26%;">
            <div class="due-card">
                <table class="label"><tr>
                    <td>{{ $isEstimate ? 'Estimate total' : ($status === 'paid' ? 'Paid in full' : 'Amount due') }}</td>
                    <td class="r" style="font-weight: 600;">{{ strtoupper($invoice->currency ?: 'CAD') }}</td>
                </tr></table>
                <div class="amount">{{ $money($isEstimate || $status === 'paid' ? $invoice->total : $invoice->balance) }}</div>
                @if (! $isEstimate && $status !== 'paid' && $invoice->due_date)
                    <div class="sub">{{ $status === 'overdue' ? 'Was due' : 'Due' }} {{ $invoice->due_date->format('M j, Y') }}</div>
                @elseif ($status === 'paid')
                    <div class="sub">Thank you!</div>
                @endif
            </div>
        </td>
    </tr>
</table>

{{-- Line items --}}
<table class="items">
    <thead>
        <tr>
            <th style="width: {{ $cols['item'] }}%;"><div class="bar"></div><span>Description</span></th>
            <th class="r" style="width: {{ $cols['qty'] }}%;">{{ \App\Models\Invoice::QUANTITY_LABELS[$invoice->quantity_label ?? 'qty'] ?? 'Qty' }}</th>
            <th class="r" style="width: {{ $cols['rate'] }}%;">Rate</th>
            @if ($showTax)<th class="r" style="width: {{ $cols['tax'] }}%;">Tax</th>@endif
            <th class="r" style="width: {{ $cols['amount'] }}%;">Amount</th>
        </tr>
    </thead>
    <tbody>
        @foreach ($invoice->items as $item)
            @php
                $lines = preg_split('/\R/', trim((string) $item->description));
                $title = array_shift($lines);
            @endphp
            <tr>
                <td>
                    <div class="item-title">{{ $title !== '' ? $title : '—' }}</div>
                    @if (count($lines))<div class="item-more">{!! nl2br(e(implode("\n", $lines))) !!}</div>@endif
                </td>
                <td class="r">{{ $qty($item->quantity) }}</td>
                <td class="r">{{ $money($item->rate) }}</td>
                @if ($showTax)
                    <td class="r tax-tag">{{ $item->tax_code && $item->tax_code !== 'none' ? \Illuminate\Support\Str::before($taxLabels[$item->tax_code] ?? '', ' (') : '—' }}</td>
                @endif
                <td class="r dark" style="font-weight: 500;">{{ $money($item->amount) }}</td>
            </tr>
        @endforeach
    </tbody>
</table>

{{-- Totals, under the money columns --}}
<table class="totals-wrap">
    <tr>
        <td style="width: 55%;"></td>
        <td>
            <table class="totals">
                <tr><td class="muted">Subtotal</td><td class="r dark">{{ $money($invoice->subtotal) }}</td></tr>
                @if ($invoice->discount_amount > 0)
                    <tr><td class="muted">Discount{{ $invoice->discount_type === 'amount' ? '' : ' ('.$qty($invoice->discount).'%)' }}</td><td class="r dark">-{{ $money($invoice->discount_amount) }}</td></tr>
                @endif
                @foreach ($invoice->tax_breakdown ?? [] as $tax)
                    <tr><td class="muted">{{ $tax['label'] }}</td><td class="r dark">{{ $money($tax['amount']) }}</td></tr>
                @endforeach
                @if ($invoice->shipping > 0)
                    <tr><td class="muted">Shipping</td><td class="r dark">{{ $money($invoice->shipping) }}</td></tr>
                @endif
                <tr class="total"><td>Total</td><td class="r">{{ $money($invoice->total) }}</td></tr>
                @if (! $isEstimate)
                    @foreach ($invoice->payments as $payment)
                        <tr><td class="muted">{{ $payment->paid_at ? 'Paid '.$payment->paid_at->format('M j, Y') : 'Amount paid' }}</td><td class="r dark">-{{ $money($payment->amount) }}</td></tr>
                    @endforeach
                @endif
            </table>
            @if (! $isEstimate && $paidSoFar > 0 && $status !== 'paid')
                <table class="balance">
                    <tr><td>Balance due</td><td class="r">{{ $money($invoice->balance) }}</td></tr>
                </table>
            @endif
        </td>
    </tr>
</table>

@if ($link)
    <div class="pay">
        @if ($link['pay'])
            <span class="dark" style="font-weight: 600;">Pay online</span>
            <span class="muted">&nbsp;·&nbsp;Pay {{ $money($invoice->balance) }} by card at</span>
        @else
            <span class="dark" style="font-weight: 600;">View online</span>
            <span class="muted">&nbsp;·&nbsp;See this invoice and its payments at</span>
        @endif
        <a href="{{ $link['url'] }}">{{ $link['url'] }}</a>
    </div>
@endif

@if ($invoice->notes || $invoice->terms)
    <table class="notes">
        <tr>
            <td style="width: 50%;">@if ($invoice->notes)<div class="label">Notes</div><div>{!! nl2br(e($invoice->notes)) !!}</div>@endif</td>
            <td style="width: 50%;">@if ($invoice->terms)<div class="label">{{ $isEstimate ? 'Terms' : 'Payment details' }}</div><div>{!! nl2br(e($invoice->terms)) !!}</div>@endif</td>
        </tr>
    </table>
@endif
</body>
</html>
