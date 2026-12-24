<!doctype html>
<html lang="en">
<head><meta charset="utf-8"></head>
<body style="font:15px/1.5 'DejaVu Sans', Arial, sans-serif;color:#0f1f56">
<div style="max-width:560px;margin:auto;padding:24px;border-top:5px solid #2b59c3;overflow-wrap:break-word">
    <strong>{{ $business }}</strong>
    <h1 style="font-size:25px">{{ $owner ? 'Payment received' : 'Payment receipt' }}</h1>
    <p style="color:#56607a">{{ $receiptNumber }} · {{ $date }}</p>
    @if(!$pdf && !$owner)
        <p>Thank you for your payment. Your PDF receipt is attached.</p>
    @endif
    <table style="width:100%;border-collapse:collapse;table-layout:fixed" cellpadding="10">
        <tr><td>Received from</td><td align="right">{{ $customer }}</td></tr>
        <tr><td>Invoice</td><td align="right">{{ $number }}</td></tr>
        <tr><td>Invoice total</td><td align="right">{{ $total }} {{ $currency }}</td></tr>
        <tr style="background:#eef2f9;color:#2149a5;font-weight:bold"><td>Payment via Stripe</td><td align="right">{{ $amount }} {{ $currency }}</td></tr>
        <tr><td>Remaining balance</td><td align="right">{{ $balance }} {{ $currency }}</td></tr>
        <tr><td>Invoice status</td><td align="right">{{ $paid ? 'Paid in full' : 'Partial payment' }}</td></tr>
    </table>
</div>
</body>
</html>
