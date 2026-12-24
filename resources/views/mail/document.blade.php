<x-mail::message>
@if (! empty($business['logo_url']))
<img src="{{ $business['logo_url'] }}" alt="{{ $business['name'] }}" style="max-height: 48px; max-width: 200px; margin-bottom: 16px;">
@endif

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

{{ $business['name'] }}@if (! empty($business['email']))<br>{{ $business['email'] }}@endif
</x-mail::message>
