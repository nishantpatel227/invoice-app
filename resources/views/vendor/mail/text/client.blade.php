@props(['business'])
{{-- Plain-text version of a business's email to its client (#103) --}}
<x-mail::layout>
    <x-slot:header>
        {{ $business['name'] }}
    </x-slot:header>

    {{ $slot }}

    @isset($subcopy)
        <x-slot:subcopy>
            {{ $subcopy }}
        </x-slot:subcopy>
    @endisset

    <x-slot:footer>
        {{ $business['name'] }}
@if (! empty($business['address']))
{{ implode(', ', $business['address']) }}
@endif
{{ implode(' · ', array_filter([$business['email'] ?? null, $business['phone'] ?? null, $business['website'] ?? null])) }}
Sent with {{ config('app.name') }}
    </x-slot:footer>
</x-mail::layout>
