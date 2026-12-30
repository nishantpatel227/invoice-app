{{-- A card payment on an invoice (#103): the client's receipt in the business's layout with the PDF attached,
     or the owner's notice in InvoLeaf's layout with a button to the invoice. Figures were frozen when it was paid. --}}
@if ($owner)
<x-mail::message>
# Payment received

{{ \App\Support\EmailText::plain($customer) }} paid **{{ \App\Support\Money::label($amount, $currency) }}** on invoice {{ \App\Support\EmailText::plain($number) }}.

<x-mail::panel>
Receipt: {{ $receiptNumber }} · {{ $date }}<br>
Invoice total: {{ \App\Support\Money::label($total, $currency) }}<br>
{!! $paid ? 'Paid in full' : 'Partly paid · balance due **'.e(\App\Support\Money::label($balance, $currency)).'**' !!}
</x-mail::panel>

@if ($invoiceUrl)
<x-mail::button :url="$invoiceUrl">
Open invoice
</x-mail::button>
@endif

The {{ config('app.name') }} team
</x-mail::message>
@else
<x-mail::client :business="$profile" :message="$message ?? null" :preview="\App\Support\Money::label($amount, $currency).($paid ? ', paid in full' : ' received')">
# Payment receipt

Your payment went through. The PDF receipt is attached.

<x-mail::panel>
Receipt {{ $receiptNumber }}<br>
Paid {{ $date }}<br>
<strong class="amount">{{ \App\Support\Money::label($amount, $currency) }}</strong><br>
Invoice {{ \App\Support\EmailText::plain($number) }}<br>
{{ $paid ? 'Paid in full' : 'Balance due '.\App\Support\Money::label($balance, $currency) }}
</x-mail::panel>

@if ($publicUrl)
<x-mail::button :url="$publicUrl">
View invoice
</x-mail::button>
@endif

Thank you,<br>
{{ \App\Support\EmailText::plain($profile['name']) }}
</x-mail::client>
@endif
