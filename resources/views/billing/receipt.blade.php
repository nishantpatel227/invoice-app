<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $receipt['status'] === 'credit' ? 'Credit note' : 'Receipt' }} {{ $receipt['number'] }}</title>
    {{-- InvoLeaf's receipt for its paid plan: the invoice PDF's look (invoices/print.blade.php), none of its data --}}
    <style>
        @font-face { font-family: 'Work Sans'; font-weight: 400; font-style: normal; src: url('{{ resource_path('fonts/WorkSans-Regular.ttf') }}') format('truetype'); }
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
        .label { color: #94a3b8; font-size: 7.5px; font-weight: 600; text-transform: uppercase; letter-spacing: 1px; margin-bottom: 4px; }
        .gap { margin-top: 10px; }
        .accent { position: fixed; top: 0; left: 0; right: 0; height: 6px; background: #1d7f53; }
        .monogram { width: 42px; margin-bottom: 12px; }
        .monogram td { width: 42px; height: 42px; border-radius: 10px; background: #1d7f53; color: #fff; font-size: 15px; font-weight: 700; text-align: center; vertical-align: middle; }
        .brand-name { font-size: 15px; font-weight: 700; color: #0f172a; margin-bottom: 4px; }
        .doc-title { font-size: 30px; font-weight: 700; color: #0f172a; letter-spacing: -0.5px; line-height: 1; margin: 0; }
        .doc-number { font-size: 11px; color: #64748b; margin-top: 6px; }
        .pill { display: inline-block; margin-top: 10px; padding: 3px 10px; border-radius: 10px; font-size: 8px; font-weight: 600; text-transform: uppercase; letter-spacing: .8px; background: #f1f5f9; color: #475569; }
        .pill.paid { background: #dcfce7; color: #166534; }
        .pill.failed, .pill.uncollectible { background: #fee2e2; color: #991b1b; }
        .pill.open, .pill.credit { background: #e3eee7; color: #14613a; }
        .summary { margin-top: 32px; background: #f8fafc; border-top: 1px solid #e2e8f0; border-bottom: 1px solid #e2e8f0; }
        .summary td.cell { padding: 16px 18px; }
        .due-card { background: #1d7f53; color: #fff; border-radius: 8px; padding: 14px 16px; margin: 10px 0; }
        .due-card .label { color: #e9f5ee; }
        .due-card .amount { font-size: 19px; font-weight: 700; line-height: 1.2; }
        .items { margin-top: 28px; }
        .items thead tr { background: #f1f5f9; }
        .items th { color: #475569; font-size: 7.5px; font-weight: 600; text-transform: uppercase; letter-spacing: 1px; padding: 9px 12px; text-align: left; }
        .items th.r { text-align: right; }
        .items td { padding: 11px 12px; border-bottom: 1px solid #eef2f7; }
        .total td { padding: 10px 12px; font-size: 12px; font-weight: 700; color: #0f172a; }
        footer { position: fixed; bottom: 28px; left: 52px; right: 52px; border-top: 1px solid #e2e8f0; padding-top: 10px; color: #94a3b8; font-size: 8px; }
    </style>
</head>
<body>
@php
    $r = $receipt;
    $money = fn ($amount) => \App\Support\Money::format($amount, $r['currency']);
    $date = fn ($d) => $d ? \Illuminate\Support\Carbon::parse($d)->format('M j, Y') : '—';
    $credit = $r['status'] === 'credit';
    $statusLabel = ['paid' => 'Paid', 'credit' => 'Credit', 'open' => 'Due', 'failed' => 'Payment failed', 'uncollectible' => 'Unpaid', 'void' => 'Void'][$r['status']] ?? ucfirst($r['status']);
@endphp
<div class="accent"></div>
<footer>
    <table><tr><td>{{ $seller }} &middot; Paid plan</td><td class="r">{{ $credit ? 'Credit note' : 'Receipt' }} {{ $r['number'] }}</td></tr></table>
</footer>

<table>
    <tr>
        <td style="width: 58%;">
            <table class="monogram"><tr><td>IF</td></tr></table>
            <div class="brand-name">{{ $seller }}</div>
            <div class="muted">{{ config('app.url') }}</div>
        </td>
        <td class="r">
            <p class="doc-title">{{ $credit ? 'Credit note' : 'Receipt' }}</p>
            <div class="doc-number">#{{ $r['number'] ?? $r['id'] }}</div>
            <span class="pill {{ $r['status'] }}">{{ $statusLabel }}</span>
        </td>
    </tr>
</table>

<table class="summary">
    <tr>
        <td class="cell" style="width: 36%;">
            <div class="label">Billed to</div>
            <div class="dark" style="font-weight: 600; font-size: 11.5px;">{{ $team->name }}</div>
            @if (($r['card'] ?? null) && ! $credit)
                <div class="label gap">Paid with</div>
                <div class="dark">{{ $r['card']['brand'] }} ending {{ $r['card']['last4'] }}</div>
            @endif
        </td>
        <td class="cell" style="width: 20%;">
            <div class="label">{{ $credit ? 'Issued' : ($r['paidAt'] ? 'Paid' : 'Issued') }}</div>
            <div class="dark">{{ $date($credit ? $r['date'] : ($r['paidAt'] ?? $r['date'])) }}</div>
            <div class="label gap">Plan</div>
            <div class="dark">Paid · {{ $r['interval'] === 'year' ? 'yearly' : 'monthly' }}</div>
        </td>
        <td class="cell" style="width: 18%;">
            <div class="label">Period</div>
            <div class="dark">{{ $date($r['periodStart']) }}</div>
            <div class="dark">to {{ $date($r['periodEnd']) }}</div>
        </td>
        <td style="width: 26%;">
            <div class="due-card">
                <div class="label">{{ $credit ? 'Credit to your account' : ($r['status'] === 'paid' ? 'Amount paid' : 'Amount due') }}</div>
                <div class="amount">{{ $money($credit ? -$r['total'] : ($r['status'] === 'paid' ? $r['amountPaid'] : $r['total'])) }}</div>
                <div class="label" style="margin: 2px 0 0;">{{ $r['currency'] }}</div>
            </div>
        </td>
    </tr>
</table>

<table class="items">
    <thead><tr><th>Description</th><th class="r" style="width: 22%;">Amount</th></tr></thead>
    <tbody>
        @foreach ($r['lines'] as $line)
            <tr><td class="dark">{{ $line['description'] }}</td><td class="r dark">{{ $money($line['amount']) }}</td></tr>
        @endforeach
        <tr class="total"><td class="r">Total</td><td class="r">{{ $money($r['total']) }}</td></tr>
    </tbody>
</table>
</body>
</html>
