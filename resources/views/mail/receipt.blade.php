{{-- A card payment on an invoice (#103): the client's receipt in the business's layout with the PDF attached,
     or the owner's notice in InvoLeaf's layout with a button to the invoice. Figures were frozen when it was paid. --}}
@if ($owner)
<x-mail::message>
# Payment received

{{ $customer }} paid **{{ \App\Support\Money::label($amount, $currency) }}** on invoice {{ $number }}.

<x-mail::panel>
Receipt: {{ $receiptNumber }} · {{ $date }}<br>
Invoice total: {{ \App\Support\Money::label($total, $currency) }}<br>
{!! $paid ? 'Paid in full' : 'Partly paid · balance due **'.e(\App\Support\Money::label($balance, $currency)).'**' !!}
</x-mail::panel>

@if ($invoiceUrl)
<x-mail::button :url="$invoiceUrl">
Open invoice {{ $number }}
</x-mail::button>
@endif

The {{ config('app.name') }} team
</x-mail::message>
@else
<x-mail::client :business="$profile" :message="$message ?? null">
# Payment receipt

Thank you for your payment. Your PDF receipt is attached.

<x-mail::panel>
**{{ $receiptNumber }}** · {{ $date }}<br>
Paid: **{{ \App\Support\Money::label($amount, $currency) }}** on invoice {{ $number }}<br>
Invoice total: {{ \App\Support\Money::label($total, $currency) }}<br>
{{ $paid ? 'Paid in full' : 'Partly paid · balance due '.\App\Support\Money::label($balance, $currency) }}
</x-mail::panel>

@if ($publicUrl)
<x-mail::button :url="$publicUrl">
View invoice {{ $number }}
</x-mail::button>
@endif
</x-mail::client>
@endif
