<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $receipt['status'] === 'credit' ? 'Credit note' : 'Receipt' }} {{ $receipt['number'] }}</title>
    {{-- InvoLeaf's receipt for its Pro plan: the invoice PDF's look (invoices/print.blade.php), none of its data --}}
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
        .muted { color: #5b6b85; }
        .dark { color: #0f172a; }
        .label { color: #0f172a; font-size: 10px; font-weight: 600; margin-bottom: 2px; } /* as the invoice PDF (#132) */
        .gap { margin-top: 10px; }
        .accent { position: fixed; top: 0; left: 0; right: 0; height: 6px; background: #0f1f56; }
        .brand-name { font-size: 15px; font-weight: 700; color: #0f172a; margin-bottom: 4px; }
        .doc-title { font-size: 30px; font-weight: 700; color: #0f172a; letter-spacing: -0.5px; line-height: 1; margin: 0; }
        .doc-number { font-size: 11px; color: #5b6b85; margin-top: 6px; }
        .pill { display: inline-block; margin-top: 10px; padding: 1px 10px 5px; border-radius: 10px; font-size: 8px; font-weight: 600; text-transform: uppercase; letter-spacing: .8px; background: #eef2f9; color: #56607a; }
        .pill.paid { background: #d3f5de; color: #14613a; }
        .pill.failed, .pill.uncollectible { background: #fef2f2; color: #b91c1c; }
        .pill.open, .pill.credit { background: #e4e8f1; color: #0f1f56; }
        .summary { margin-top: 32px; background: #f8fafc; border-top: 1px solid #dbe3ef; border-bottom: 1px solid #dbe3ef; }
        .summary td.cell { padding: 16px 18px; }
        .due-card { background: #0f1f56; color: #fff; border-radius: 8px; padding: 14px 16px; margin: 10px 0; }
        .due-card .label { color: #fff; }
        .due-card .amount { font-size: 19px; font-weight: 700; line-height: 1.2; }
        .items { margin-top: 28px; }
        .items thead tr { background: #f1f4f9; }
        .items th { color: #0f172a; font-size: 10px; font-weight: 600; padding: 7px 12px 11px; text-align: left; }
        .items th.r { text-align: right; }
        .items td { padding: 11px 12px; border-bottom: 1px solid #f1f4f9; }
        .total td { padding: 10px 12px; font-size: 12px; font-weight: 700; color: #0f172a; }
        footer { position: fixed; bottom: 28px; left: 52px; right: 52px; border-top: 1px solid #dbe3ef; padding-top: 10px; color: #5b6b85; font-size: 9px; }
    </style>
</head>
<body>
@php
    $r = $receipt;
    $money = fn ($amount) => \App\Support\Money::format($amount, $r['currency']);
    $date = fn ($d) => $d ? \Illuminate\Support\Carbon::parse($d)->format('M j, Y') : '—';
    $credit = $r['status'] === 'credit';
    $paid = in_array($r['status'], ['paid', 'refunded', 'part_refunded'], true);
    $refunded = $r['refunded'] ?? 0;
    $statusLabel = ['paid' => 'Paid', 'refunded' => 'Refunded', 'part_refunded' => 'Partly refunded', 'credit' => 'Credit', 'open' => 'Due', 'failed' => 'Payment failed', 'uncollectible' => 'Unpaid', 'void' => 'Void'][$r['status']] ?? ucfirst($r['status']);
@endphp
<div class="accent"></div>
<footer>
    <table><tr><td>InvoLeaf{{ $seller === 'InvoLeaf' ? '' : ", operated by {$seller}" }} &middot; Pro</td><td class="r">{{ $credit ? 'Credit note' : 'Receipt' }} {{ $r['number'] }}</td></tr></table>
</footer>

<table>
    <tr>
        <td style="width: 58%;">
            <div class="brand-name">InvoLeaf</div>
            @if ($seller !== 'InvoLeaf')
                <div class="muted">Operated by {{ $seller }}</div>
            @endif
            <div class="muted">{{ config('app.url') }}</div>
        </td>
        <td class="r">
            <p class="doc-title">{{ $credit ? 'Credit note' : 'Receipt' }}</p>
            <div class="doc-number">{{ $r['number'] ?? $r['id'] }}</div>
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
            <div class="dark">Pro · {{ $r['interval'] === 'year' ? 'yearly' : 'monthly' }}</div>
        </td>
        <td class="cell" style="width: 18%;">
            <div class="label">Period</div>
            <div class="dark">{{ $date($r['periodStart']) }}</div>
            <div class="dark">to {{ $date($r['periodEnd']) }}</div>
        </td>
        <td style="width: 26%;">
            <div class="due-card">
                <div class="label">{{ $credit ? 'Credit to your account' : ($paid ? 'Amount paid' : 'Amount due') }}</div>
                <div class="amount">{{ $money($credit ? -$r['total'] : ($paid ? $r['amountPaid'] : $r['total'])) }}</div>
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
        @if ($refunded)
            <tr><td class="r dark">Refunded</td><td class="r dark">{{ $money(-$refunded) }}</td></tr>
        @endif
    </tbody>
</table>
</body>
</html>
