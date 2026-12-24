<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Statement for {{ $client->name }}</title>
    @include('partials.print-styles')
</head>
<body>
@php
    $name = $business['name'];
    $initials = collect(preg_split('/\s+/', trim((string) $name)))->filter()->take(2)->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)))->implode('');
    $contact = collect([$business['email'], $business['phone'], $business['website']])->filter();
@endphp

<footer>
    <table>
        <tr>
            <td>{{ $name }}@if ($business['tax_number']) &middot; {{ $business['tax_label'] ?? 'GST/HST' }} {{ $business['tax_number'] }}@endif</td>
            <td class="r">Statement, {{ $today->format('M j, Y') }}</td>
        </tr>
    </table>
</footer>

<table>
    <tr>
        <td style="width: 483px;">
            @if ($logo)
                <img src="{{ $logo }}" style="max-height: 52px; max-width: 200px; margin-bottom: 12px;" alt="">
            @else
                <table class="monogram"><tr><td>{{ $initials ?: '•' }}</td></tr></table>
            @endif
            <div class="brand-name">{{ $name }}</div>
            @foreach ($business['address'] as $line)<div class="muted">{{ $line }}</div>@endforeach
            @if ($contact->isNotEmpty())<div class="muted">{{ $contact->implode('  ·  ') }}</div>@endif
        </td>
        <td class="r">
            <p class="doc-title">Statement</p>
            <div class="doc-number">{{ $today->format('M j, Y') }}</div>
        </td>
    </tr>
</table>

<div style="margin-top: 28px;">
    <div class="label">For</div>
    <div>{{ $client->name }}</div>
    @if ($client->company_name && $client->company_name !== $client->name)<div>{{ $client->company_name }}</div>@endif
    @if ($client->email)<div>{{ $client->email }}</div>@endif
</div>

@forelse ($groups as $currency => $group)
    @php $money = fn ($amount) => \App\Support\Money::format($amount, $currency); @endphp
    <table class="items">
        <thead>
            <tr>
                <th style="width: 23%;"><div class="bar"></div><span>Invoice</span></th>
                <th style="width: 15%;">Issued</th>
                <th style="width: 20%;">Due</th>
                <th class="r" style="width: 14%;">Total</th>
                <th class="r" style="width: 14%;">Paid</th>
                <th class="r" style="width: 14%;">Owed</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($group['invoices'] as $invoice)
                <tr>
                    <td><a href="{{ $invoice->publicUrl() }}" style="color: #2b59c3; text-decoration: none;">{{ $invoice->invoice_number }}</a></td>
                    <td>{{ $invoice->date?->format('M j, Y') ?? '—' }}</td>
                    <td>{{ $invoice->due_date?->format('M j, Y') ?? '—' }}@if ($invoice->display_status === 'overdue')<div style="color: #991b1b;">Overdue</div>@endif</td>
                    <td class="r">{{ $money($invoice->total) }}</td>
                    <td class="r">{{ $money($invoice->amount_paid) }}</td>
                    <td class="r">{{ $money($invoice->balance) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
    <table class="totals-wrap">
        <tr>
            <td style="width: 362px;"></td>
            <td>
                <table class="balance">
                    <tr><td>You owe ({{ $currency }})</td><td class="r">{{ $money($group['owed']) }}</td></tr>
                    @if ($group['overdue'] > 0)<tr><td class="later">Overdue</td><td class="r later">{{ $money($group['overdue']) }}</td></tr>@endif
                </table>
            </td>
        </tr>
    </table>
@empty
    <p style="margin-top: 28px;">Nothing owed. All paid up, thank you!</p>
@endforelse

<div class="pay">
    <span class="dark" style="font-weight: 600;">View online</span>
    <span class="muted">&nbsp;·&nbsp;See all your invoices at</span>
    <a href="{{ $url }}">{{ $url }}</a>
</div>
</body>
</html>
