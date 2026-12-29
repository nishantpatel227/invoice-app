{{-- An invoice, estimate, reminder or statement to the business's client, in the business's own layout (#103).
     Order: message, amount, button, how to pay, sign-off. The number, amount and date are said once, in the box. --}}
<x-mail::client :business="$business" :message="$message ?? null" :preview="$preview ?? null">
{!! nl2br(e(\App\Support\EmailText::plain($lead))) !!}

<x-mail::panel>
{{ $label }} {{ \App\Support\EmailText::plain($number) }}<br>
{{ $amountLabel }}<br>
<strong class="amount">{{ $amount }}</strong><br>
@if ($date){{ $dateLabel }} {{ $date }}@if (! empty($late)) · **{{ $late }}**@endif<br>@endif
@if (! empty($soFar)){{ $soFar }}<br>@endif
@if (! empty($later))Balance due later: {{ $later }}@endif

</x-mail::panel>

<x-mail::button :url="$url">
{{ $button }}
</x-mail::button>

@if (! empty($viewUrl))
<small>Or [view the invoice online]({{ $viewUrl }}) first. Paying by card is handled securely by Stripe.</small>

@endif
@if (! empty($howToPay))
**How to pay**<br>
{!! nl2br(e(\App\Support\EmailText::plain($howToPay))) !!}

@endif
<small>@if ($attached ?? true)The PDF is attached. @endif This link is private to you.</small>

@if (! empty($signOff))
{!! nl2br(e(\App\Support\EmailText::plain($signOff))) !!}
@endif
</x-mail::client>
