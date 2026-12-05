<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $invoice->label() }} {{ $invoice->invoice_number }}</title>
    <style>
        @page { margin: 48px 48px 56px; }
        * { box-sizing: border-box; }
        body { font-family: DejaVu Sans, sans-serif; color: #334155; font-size: 10.5px; line-height: 1.5; margin: 0; }
        .muted { color: #64748b; }
        .label { color: #94a3b8; font-size: 8.5px; text-transform: uppercase; letter-spacing: .06em; margin-bottom: 2px; }
        .strong { color: #0f172a; font-weight: bold; }
        table { width: 100%; border-collapse: collapse; }
        .top td { vertical-align: top; }
        .title { font-size: 26px; color: #0f172a; font-weight: bold; margin: 0; }
        .badge { display: inline-block; padding: 2px 8px; border-radius: 10px; background: #f1f5f9; color: #475569; font-size: 9px; }
        .badge.paid { background: #dcfce7; color: #166534; }
        .badge.overdue { background: #fee2e2; color: #991b1b; }
        .meta { margin-top: 24px; border-top: 1px solid #e2e8f0; border-bottom: 1px solid #e2e8f0; }
        .meta td { padding: 12px 12px 12px 0; vertical-align: top; width: 33%; }
        .items { margin-top: 18px; }
        .items th { text-align: left; font-size: 8.5px; color: #94a3b8; text-transform: uppercase; letter-spacing: .06em; font-weight: normal; padding: 6px 0; border-bottom: 1px solid #e2e8f0; }
        .items td { padding: 8px 0; border-bottom: 1px solid #f1f5f9; vertical-align: top; }
        .r { text-align: right; }
        .items .r { padding-left: 12px; white-space: nowrap; }
        .totals { width: 260px; margin-left: auto; margin-top: 12px; }
        .totals td { padding: 3px 0; }
        .totals .grand td { border-top: 1px solid #e2e8f0; padding-top: 8px; font-size: 13px; color: #0f172a; font-weight: bold; }
        .due-box { margin-top: 10px; background: #eff6ff; border-radius: 6px; padding: 10px 12px; }
        .notes { margin-top: 28px; border-top: 1px solid #e2e8f0; padding-top: 12px; }
        .notes td { width: 50%; vertical-align: top; padding-right: 16px; }
        .pay { margin-top: 18px; padding: 10px 12px; border: 1px solid #bfdbfe; border-radius: 6px; }
        .pay a { color: #2563eb; }
        footer { position: fixed; bottom: -36px; left: 0; right: 0; color: #94a3b8; font-size: 8.5px; text-align: center; }
    </style>
</head>
<body>
@php
    $money = fn ($amount) => \App\Support\Money::format($amount, $invoice->currency);
    $c = $invoice->client;
    $billTo = collect([
        $c?->company_name && $c->company_name !== $c->name ? $c->company_name : null,
        $c?->billing_address_line1, $c?->billing_address_line2,
        trim(collect([$c?->billing_city, $c?->billing_state, $c?->billing_postal_code])->filter()->implode(' ')),
        $c?->billing_country,
    ])->filter();
    $isEstimate = $invoice::TYPE === 'estimate';
    $status = $invoice->display_status;
    $statusLabel = ['draft' => 'Draft', 'sent' => 'Sent', 'viewed' => 'Sent', 'partial' => 'Partly paid', 'paid' => 'Paid', 'overdue' => 'Overdue',
        'accepted' => 'Accepted', 'declined' => 'Declined', 'expired' => 'Expired', 'converted' => 'Accepted'][$status] ?? ucfirst($status);
    $showTaxColumn = $invoice->items->contains(fn ($i) => $i->tax_code && $i->tax_code !== 'none');
@endphp

<footer>{{ $business['name'] }}@if (! empty($business['tax_number'])) · GST/HST {{ $business['tax_number'] }}@endif · {{ $invoice->label() }} {{ $invoice->invoice_number }}</footer>

<table class="top">
    <tr>
        <td>
            @if ($logo)<img src="{{ $logo }}" style="max-height: 48px; max-width: 180px; margin-bottom: 10px;" alt="">@endif
            <div class="strong" style="font-size: 12px;">{{ $business['name'] ?: $invoice->from_name }}</div>
            @foreach ($business['address'] ?? [] as $line)<div class="muted">{{ $line }}</div>@endforeach
            @if (! empty($business['email']))<div class="muted">{{ $business['email'] }}</div>@endif
            @if (! empty($business['phone']))<div class="muted">{{ $business['phone'] }}</div>@endif
            @if (! empty($business['tax_number']))<div class="muted">GST/HST no. {{ $business['tax_number'] }}</div>@endif
        </td>
        <td class="r">
            <p class="title">{{ $invoice->label() }}</p>
            <div class="muted">{{ $invoice->invoice_number }}</div>
            <div style="margin-top: 8px;"><span class="badge {{ in_array($status, ['paid', 'overdue']) ? $status : '' }}">{{ $statusLabel }}</span></div>
            <div style="margin-top: 14px;" class="label">{{ $isEstimate ? 'Estimate total' : 'Amount due' }}</div>
            <div class="strong" style="font-size: 18px;">{{ $money($isEstimate ? $invoice->total : $invoice->balance) }}</div>
        </td>
    </tr>
</table>

<table class="meta">
    <tr>
        <td>
            <div class="label">Bill to</div>
            <div class="strong">{{ $c?->name ?? $invoice->to_name ?? '—' }}</div>
            @foreach ($billTo as $line)<div class="muted">{{ $line }}</div>@endforeach
            @if ($c?->email)<div class="muted">{{ $c->email }}</div>@endif
        </td>
        <td>
            <div class="label">Issued</div><div>{{ $invoice->date?->format('M j, Y') ?? '—' }}</div>
            @if ($isEstimate)
                <div class="label" style="margin-top: 8px;">Valid until</div><div>{{ $invoice->valid_until?->format('M j, Y') ?? '—' }}</div>
            @else
                <div class="label" style="margin-top: 8px;">Due</div><div>{{ $invoice->due_date?->format('M j, Y') ?? '—' }}</div>
            @endif
        </td>
        <td>
            @unless ($isEstimate)<div class="label">Terms</div><div>{{ $invoice->payment_terms ?: '—' }}</div>@endunless
            @if ($invoice->po_number)<div class="label" style="margin-top: 8px;">PO</div><div>{{ $invoice->po_number }}</div>@endif
        </td>
    </tr>
</table>

<table class="items">
    <thead>
        <tr>
            <th>Item</th>
            <th class="r">Qty</th>
            <th class="r">Rate</th>
            @if ($showTaxColumn)<th class="r">Tax</th>@endif
            <th class="r">Amount</th>
        </tr>
    </thead>
    <tbody>
        @foreach ($invoice->items as $item)
            <tr>
                <td>{!! nl2br(e($item->description)) !!}</td>
                <td class="r">{{ rtrim(rtrim(number_format($item->quantity, 2), '0'), '.') }}</td>
                <td class="r">{{ $money($item->rate) }}</td>
                @if ($showTaxColumn)<td class="r muted">{{ $item->tax_code && $item->tax_code !== 'none' ? \Illuminate\Support\Str::before($taxLabels[$item->tax_code] ?? '', ' (') : '—' }}</td>@endif
                <td class="r">{{ $money($item->amount) }}</td>
            </tr>
        @endforeach
    </tbody>
</table>

<table class="totals">
    <tr><td class="muted">Subtotal</td><td class="r">{{ $money($invoice->subtotal) }}</td></tr>
    @if ($invoice->discount > 0)
        <tr><td class="muted">Discount ({{ rtrim(rtrim(number_format($invoice->discount, 2), '0'), '.') }}%)</td><td class="r">−{{ $money(round($invoice->subtotal * $invoice->discount / 100, 2)) }}</td></tr>
    @endif
    @foreach ($invoice->tax_breakdown ?? [] as $tax)
        <tr><td class="muted">{{ $tax['label'] }}</td><td class="r">{{ $money($tax['amount']) }}</td></tr>
    @endforeach
    @if ($invoice->shipping > 0)
        <tr><td class="muted">Shipping</td><td class="r">{{ $money($invoice->shipping) }}</td></tr>
    @endif
    <tr class="grand"><td>Total</td><td class="r">{{ $money($invoice->total) }}</td></tr>
    @if (! $isEstimate && $invoice->payments->isNotEmpty())
        @foreach ($invoice->payments as $payment)
            <tr><td class="muted">Paid {{ $payment->paid_at->format('M j, Y') }}</td><td class="r">−{{ $money($payment->amount) }}</td></tr>
        @endforeach
        <tr class="grand"><td>Balance due</td><td class="r">{{ $money($invoice->balance) }}</td></tr>
    @endif
</table>

@if ($payUrl)
    <div class="pay">Pay or view this invoice online: <a href="{{ $payUrl }}">{{ $payUrl }}</a></div>
@endif

@if ($invoice->notes || $invoice->terms)
    <table class="notes">
        <tr>
            <td>@if ($invoice->notes)<div class="label">Notes</div><div>{!! nl2br(e($invoice->notes)) !!}</div>@endif</td>
            <td>@if ($invoice->terms)<div class="label">{{ $isEstimate ? 'Terms' : 'Payment' }}</div><div>{!! nl2br(e($invoice->terms)) !!}</div>@endif</td>
        </tr>
    </table>
@endif
</body>
</html>
