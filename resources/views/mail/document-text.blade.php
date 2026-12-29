{{-- The plain-text side of mail/document --}}
{!! $lead !!}

{!! $label !!} {!! $number !!}
{!! $amountLabel !!}: {!! $amount !!}
@if ($date)
{!! $dateLabel !!} {!! $date !!}{!! empty($late) ? '' : ' - '.$late !!}
@endif
@if (! empty($soFar))
{!! $soFar !!}
@endif
@if (! empty($later))
Balance due later: {!! $later !!}
@endif

{!! $button !!}: {!! $url !!}
@if (! empty($viewUrl))
See it first: {!! $viewUrl !!}
@endif
@if (! empty($howToPay))

How to pay
{!! $howToPay !!}
@endif

{!! ($attached ?? true) ? 'The PDF is attached. ' : '' !!}This link is private to you.
@if (! empty($signOff))

{!! $signOff !!}
@endif

@include('mail.footer-text', ['business' => $business])
