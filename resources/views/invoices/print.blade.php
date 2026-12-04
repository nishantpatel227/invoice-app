<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Invoice #{{ $invoice->invoice_number }}</title>
    <style>
        body {
            font-family: sans-serif;
            color: #333;
            font-size: 14px;
            line-height: 1.6;
            margin: 40px;
        }
        h2 {
            margin-bottom: 5px;
        }
        .notes-terms {
            margin-top: 30px;
        }
        .header, .addresses, .billing-shipping, .notes-terms {
            margin-bottom: 30px;
        }
        .row {
            display: table;
            width: 100%;
            table-layout: fixed;
        }
        .col {
            display: table-cell;
            width: 50%;
            vertical-align: top;
            padding-right: 30px;
        }
        .meta p, .address-block p {
            margin: 0 0 4px;
        }
        table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 30px;
        }
        th, td {
            border: 1px solid #ccc;
            padding: 8px;
            text-align: left;
        }
        th {
            background-color: #f9f9f9;
        }
        .totals {
            margin-top: 20px;
            width: 100%;
            border: none;
        }
        .totals td {
            text-align: right;
            padding: 6px 8px;
        }
        .totals tr td:first-child {
            text-align: left;
        }
        .notes-terms .col {
            vertical-align: top;
        }
    </style>
</head>
<body>
    @php
        $money = fn ($amount) => \Illuminate\Support\Number::currency((float) $amount, in: $invoice->currency ?: 'CAD', locale: 'en_CA');
        $address = fn (string $type) => collect([
            $invoice->client?->{$type.'_address_line1'},
            $invoice->client?->{$type.'_address_line2'},
            collect([$invoice->client?->{$type.'_city'}, $invoice->client?->{$type.'_state'}, $invoice->client?->{$type.'_postal_code'}])->filter()->implode(', '),
            $invoice->client?->{$type.'_country'},
        ])->filter()->implode("\n");
        $billing = $address('billing');
        $shipping = $address('shipping');
    @endphp
    <div class="header">
        <h2>Invoice #{{ $invoice->invoice_number }}</h2>
        <div class="meta">
            <p><strong>Date:</strong> {{ $invoice->date }}</p>
            <p><strong>Due Date:</strong> {{ $invoice->due_date }}</p>
            <p><strong>Status:</strong> {{ ucfirst($invoice->status) }}</p>
        </div>
    </div>

    <div class="addresses row">
        <div class="address-block col">
            <strong>From:</strong><br>
            <p>{{ $invoice->from_name }}</p>
            {{-- Add your own address or company details here --}}
        </div>
        <div class="address-block col">
            <strong>To:</strong><br>
            <p>{{ $invoice->client->name ?? $invoice->to_name }}</p>
            @if (!empty($invoice->client?->company_name))
                <p>{{ $invoice->client->company_name }}</p>
            @endif
            @if (!empty($invoice->client?->email))
                <p>{{ $invoice->client->email }}</p>
            @endif
            @if (!empty($invoice->client?->phone_personal))
                <p>{{ $invoice->client->phone_personal }}</p>
            @endif
        </div>
    </div>

    @if ($billing || $shipping)
        <div class="billing-shipping row">
            <div class="col">
                <strong>Billing Address:</strong><br>
                <p>{!! nl2br(e($billing ?: 'N/A')) !!}</p>
            </div>
            <div class="col">
                <strong>Shipping Address:</strong><br>
                <p>{!! nl2br(e($shipping ?: 'N/A')) !!}</p>
            </div>
        </div>
    @endif

    <table>
        <thead>
            <tr>
                <th>Description</th>
                <th>Qty</th>
                <th>Rate</th>
                <th>Amount</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($invoice->items as $item)
                <tr>
                    <td>{{ $item->description }}</td>
                    <td>{{ $item->quantity }}</td>
                    <td>{{ $money($item->rate) }}</td>
                    <td>{{ $money($item->amount) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <table class="totals">
        <tr>
            <td>Subtotal:</td>
            <td>{{ $money($invoice->subtotal) }}</td>
        </tr>
        <tr>
            <td>Tax ({{ $invoice->tax_percent }}%):</td>
            <td>{{ $money($invoice->subtotal * $invoice->tax_percent / 100) }}</td>
        </tr>
        <tr>
            <td>Discount ({{ $invoice->discount }}%):</td>
            <td>-{{ $money($invoice->subtotal * $invoice->discount / 100) }}</td>
        </tr>
        <tr>
            <td>Shipping:</td>
            <td>{{ $money($invoice->shipping) }}</td>
        </tr>
        <tr>
            <td><strong>Total:</strong></td>
            <td><strong>{{ $money($invoice->total) }}</strong></td>
        </tr>
    </table>

    @if (!empty($invoice->notes) || !empty($invoice->terms))
        <div class="notes-terms row">
            @if (!empty($invoice->notes))
                <div class="col">
                    <strong>Notes:</strong>
                    <p>{{ $invoice->notes }}</p>
                </div>
            @endif
            @if (!empty($invoice->terms))
                <div class="col">
                    <strong>Terms:</strong>
                    <p>{{ $invoice->terms }}</p>
                </div>
            @endif
        </div>
    @endif
</body>
</html>
