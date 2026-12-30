@props(['business', 'message' => null, 'preview' => null])
{{-- What a business's client receives (invoice, reminder, estimate, statement, receipt): the business's own logo or name and
     contact details, no InvoLeaf header or "all rights reserved" (#103). $business is Team::businessProfile(). --}}
@php
    $contact = array_filter([$business['email'] ?? null, $business['phone'] ?? null, $business['website'] ?? null]);
    $logo = $message ? App\Support\EmailLogo::for($business['logo_path'] ?? null) : null;
@endphp
<x-mail::layout :title="$business['name'] ?? config('app.name')" :preview="$preview">
{{-- Header --}}
<x-slot:header>
<tr>
<td class="header">
@if ($logo)
<img src="{{ $message->embedData($logo['png'], 'logo.png', 'image/png') }}" class="client-logo" width="{{ $logo['width'] }}" height="{{ $logo['height'] }}" alt="{{ $business['name'] }}" style="width: {{ $logo['width'] }}px; height: {{ $logo['height'] }}px; border: 0;">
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
**{{ \App\Support\EmailText::plain($business['name']) }}**@if (! empty($business['address']))<br>{{ \App\Support\EmailText::plain(implode(', ', $business['address'])) }}@endif @if ($contact)<br>{{ \App\Support\EmailText::plain(implode(' · ', $contact)) }}@endif<br>
<span style="font-size: 12px;">Sent with {{ config('app.name') }}. Reply to this email to reach {{ \App\Support\EmailText::plain($business['name']) }}.</span>
</x-mail::footer>
</x-slot:footer>
</x-mail::layout>
