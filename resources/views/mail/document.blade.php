{{-- An invoice, estimate, reminder or statement to the business's client, in the business's own layout (#103) --}}
<x-mail::client :business="$business" :message="$message ?? null">
{!! nl2br(e($body)) !!}

<x-mail::panel>
**{{ $label }} {{ $number }}**<br>
{{ $amountLabel }}: **{{ $amount }}**@if (! empty($later))<br>Balance due later: {{ $later }}@endif @if ($date)<br>{{ $dateLabel }}: {{ $date }}@endif
</x-mail::panel>

<x-mail::button :url="$url">
{{ $button }}
</x-mail::button>

@if (! empty($viewUrl))
<small>Or [view the invoice online]({{ $viewUrl }}) first. Paying by card is handled securely by Stripe.</small><br>
@endif
<small>This link is private to you.@if ($attached ?? true) The PDF is attached too.@endif</small>
</x-mail::client>
