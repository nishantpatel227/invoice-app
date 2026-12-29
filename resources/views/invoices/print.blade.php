<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $invoice->label() }} {{ $invoice->invoice_number }}</title>
    @include('partials.print-styles')
</head>
<body>
@php
    $money = fn ($amount) => \App\Support\Money::format($amount, $invoice->currency);
    $qty = fn ($q) => rtrim(rtrim(number_format((float) $q, 2), '0'), '.');
    $billTo = $invoice->billTo();
    $isEstimate = $invoice::TYPE === 'estimate';
    $status = $invoice->display_status;
    $statusLabel = ['draft' => 'Draft', 'sent' => 'Sent', 'viewed' => 'Viewed', 'partial' => 'Partly paid', 'paid' => 'Paid', 'overdue' => 'Overdue',
        'accepted' => 'Accepted', 'declined' => 'Declined', 'expired' => 'Expired', 'converted' => 'Invoiced', 'void' => 'Void'][$status] ?? ucfirst($status);
    // A Tax column only when the lines' taxes differ; one tax for the whole invoice shows once, in the totals (#183)
    $showTax = $invoice->items->map(fn ($i) => $i->tax_code && $i->tax_code !== 'none' ? $i->tax_code : 'none')->unique()->count() > 1;
    $name = $business['name'] ?: $invoice->from_name;
    $initials = collect(preg_split('/\s+/', trim((string) $name)))->filter()->take(2)->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)))->implode('');
    $contact = collect([$business['email'] ?? null, $business['phone'] ?? null, $business['website'] ?? null])->filter();
    $deposit = $isEstimate ? 0 : $invoice->deposit_due;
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
        <td style="width: 483px;">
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
            <div class="doc-number">{{ $invoice->invoice_number }}</div>
            @unless ($guest ?? false)<span class="pill {{ $status }}">{{ $statusLabel }}</span>@endunless
        </td>
    </tr>
</table>

{{-- Who it's for, the dates, and the number that matters. Empty dates and terms are left out; with no terms or PO number,
     the end date takes their column (same as InvoicePaper.vue). --}}
@php
    $endDate = $isEstimate ? $invoice->valid_until : $invoice->due_date;
    $endLabel = $isEstimate ? 'Valid until' : 'Due';
    $terms = $isEstimate ? null : $invoice->payment_terms;
    $hasDetails = $terms || $invoice->po_number;
@endphp
<table class="summary">
    <tr>
        <td class="cell first" style="width: 35.9%;">
            <div class="label">Bill to</div>
            <div>{{ $billTo['name'] ?: '—' }}</div>
            @foreach ($billTo['lines'] as $line)<div>{{ $line }}</div>@endforeach
            @if ($billTo['email'])<div>{{ $billTo['email'] }}</div>@endif
            @if ($invoice->ship_to)
                <div class="label gap">Ship to</div>
                @foreach (preg_split('/\R/', $invoice->ship_to, -1, PREG_SPLIT_NO_EMPTY) as $line)<div>{{ $line }}</div>@endforeach
            @endif
        </td>
        <td class="cell" style="width: 14.8%;">
            <div class="label">Issued</div>
            <div>{{ $invoice->date?->format('M j, Y') ?? '—' }}</div>
            @if ($endDate && $hasDetails)
                <div class="label gap">{{ $endLabel }}</div>
                <div>{{ $endDate->format('M j, Y') }}</div>
            @endif
        </td>
        <td class="cell" style="width: 14.8%;">
            @if ($endDate && ! $hasDetails)
                <div class="label">{{ $endLabel }}</div>
                <div>{{ $endDate->format('M j, Y') }}</div>
            @endif
            @if ($terms)
                <div class="label">Terms</div>
                <div>{{ $terms }}</div>
            @endif
            @if ($invoice->po_number)
                <div class="label {{ $terms ? 'gap' : '' }}">PO number</div>
                <div>{{ $invoice->po_number }}</div>
            @endif
        </td>
        <td style="width: 34.5%; padding-right: 52px;">
            <div class="due-card">
                <table class="label"><tr>
                    <td>{{ $isEstimate ? 'Estimate total' : ($status === 'paid' ? 'Paid in full' : ($deposit > 0 ? 'Deposit due now' : 'Amount due')) }}</td>
                    <td class="r" style="font-weight: 600;">{{ strtoupper($invoice->currency ?: 'CAD') }}</td>
                </tr></table>
                <div class="amount">{{ $money($isEstimate || $status === 'paid' ? $invoice->total : $invoice->amountDueNow()) }}</div>
                @if ($deposit > 0)
                    <div class="sub">Balance {{ $money($invoice->balance - $deposit) }}{{ $invoice->due_date ? ' due '.$invoice->due_date->format('M j, Y') : ' due later' }}</div>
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
                    <div>{{ $title !== '' ? $title : '—' }}</div>
                    @if (count($lines))<div class="item-more">{!! nl2br(e(implode("\n", $lines))) !!}</div>@endif
                </td>
                <td class="r">{{ $qty($item->quantity) }}</td>
                <td class="r">{{ $money($item->rate) }}</td>
                @if ($showTax)
                    <td class="r tax-tag">{{ $item->tax_code && $item->tax_code !== 'none' ? \Illuminate\Support\Str::before($taxLabels[$item->tax_code] ?? '', ' (') : '—' }}</td>
                @endif
                <td class="r">{{ $money($item->amount) }}</td>
            </tr>
        @endforeach
    </tbody>
</table>

{{-- Totals, under the money columns --}}
<table class="totals-wrap">
    <tr>
        <td style="width: 362px;"></td>
        <td>
            <table class="totals">
                <tr><td class="name">Subtotal</td><td class="r">{{ $money($invoice->subtotal) }}</td></tr>
                @if ($invoice->discount_amount > 0)
                    <tr><td class="name">Discount{{ $invoice->discount_type === 'amount' ? '' : ' ('.$qty($invoice->discount).'%)' }}</td><td class="r">-{{ $money($invoice->discount_amount) }}</td></tr>
                @endif
                @foreach ($invoice->tax_breakdown ?? [] as $tax)
                    <tr><td class="name">{{ $tax['label'] }}</td><td class="r">{{ $money($tax['amount']) }}</td></tr>
                @endforeach
                @if ($invoice->shipping > 0)
                    <tr><td class="name">Shipping</td><td class="r">{{ $money($invoice->shipping) }}</td></tr>
                @endif
                @if ($invoice->late_fee > 0)
                    <tr><td class="name">Late fee</td><td class="r">{{ $money($invoice->late_fee) }}</td></tr>
                @endif
                <tr class="total"><td class="name">Total</td><td class="r">{{ $money($invoice->total) }}</td></tr>
                @if (! $isEstimate)
                    @foreach ($invoice->payments as $payment)
                        <tr><td class="name">{{ $payment->paid_at ? 'Paid '.$payment->paid_at->format('M j, Y') : 'Amount paid' }}</td><td class="r">-{{ $money($payment->amount) }}</td></tr>
                    @endforeach
                @endif
            </table>
            @if (! $isEstimate && $paidSoFar > 0 && $status !== 'paid' && $deposit <= 0)
                <table class="balance">
                    <tr><td>Balance due</td><td class="r">{{ $money($invoice->balance) }}</td></tr>
                </table>
            @endif
            @if ($deposit > 0)
                <table class="balance">
                    <tr><td>Deposit due now</td><td class="r">{{ $money($deposit) }}</td></tr>
                    <tr><td class="later">Balance due later</td><td class="r later">{{ $money($invoice->balance - $deposit) }}</td></tr>
                </table>
            @endif
        </td>
    </tr>
</table>

@if ($link)
    <div class="pay">
        @if ($link['pay'])
            <span class="dark" style="font-weight: 600;">Pay online</span>
            <span class="muted">&nbsp;·&nbsp;Pay {{ $money($invoice->amountDueNow()) }} by card at</span>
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
