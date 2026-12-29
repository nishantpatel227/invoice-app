{{-- The plain-text side of mail/receipt --}}
@php($money = fn ($value) => \App\Support\Money::label($value, $currency))
@if ($owner)
Payment received

{!! $customer !!} paid {!! $money($amount) !!} on invoice {!! $number !!}.

Receipt: {!! $receiptNumber !!}, {!! $date !!}
Invoice total: {!! $money($total) !!}
{!! $paid ? 'Paid in full' : 'Partly paid, balance due '.$money($balance) !!}
@if ($invoiceUrl)

Open invoice: {!! $invoiceUrl !!}
@endif

The {!! config('app.name') !!} team
@else
Payment receipt

Your payment went through. The PDF receipt is attached.

Receipt {!! $receiptNumber !!}
Paid {!! $date !!}: {!! $money($amount) !!}
Invoice {!! $number !!}
{!! $paid ? 'Paid in full' : 'Balance due '.$money($balance) !!}
@if ($publicUrl)

View invoice: {!! $publicUrl !!}
@endif

Thank you,
{!! $profile['name'] !!}

@include('mail.footer-text', ['business' => $profile])
@endif
