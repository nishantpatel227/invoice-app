--
{!! $business['name'] !!}
@if (! empty($business['address']))
{!! implode(', ', $business['address']) !!}
@endif
{!! implode(' · ', array_filter([$business['email'] ?? null, $business['phone'] ?? null, $business['website'] ?? null])) !!}
Sent with {!! config('app.name') !!}. Reply to this email to reach {!! $business['name'] !!}.
