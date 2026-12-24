@props(['business'])
{{-- What a business's client receives (invoice, reminder, estimate, statement, receipt): the business's own logo or name and
     contact details, no InvoLeaf header or "all rights reserved" (#103). $business is Team::businessProfile(). --}}
@php
    $contact = array_filter([$business['email'] ?? null, $business['phone'] ?? null, $business['website'] ?? null]);
@endphp
<x-mail::layout :title="$business['name'] ?? config('app.name')">
{{-- Header --}}
<x-slot:header>
<tr>
<td class="header">
@if (! empty($business['logo_url']))
<img src="{{ $business['logo_url'] }}" alt="{{ $business['name'] }}" height="48" style="height: 48px; max-height: 48px; max-width: 220px; width: auto; border: 0;">
@else
<span class="header-name">{{ $business['name'] }}</span>
@endif
</td>
</tr>
</x-slot:header>

{{-- Body --}}
{!! $slot !!}

{{-- Subcopy --}}
@isset($subcopy)
<x-slot:subcopy>
<x-mail::subcopy>
{!! $subcopy !!}
</x-mail::subcopy>
</x-slot:subcopy>
@endisset

{{-- Footer: who sent it and how to reach them --}}
<x-slot:footer>
<x-mail::footer>
**{{ $business['name'] }}**@if (! empty($business['address']))<br>{{ implode(', ', $business['address']) }}@endif @if ($contact)<br>{{ implode(' · ', $contact) }}@endif<br>
<span style="font-size: 12px;">Sent with {{ config('app.name') }}. Reply to this email to reach {{ $business['name'] }}.</span>
</x-mail::footer>
</x-slot:footer>
</x-mail::layout>
