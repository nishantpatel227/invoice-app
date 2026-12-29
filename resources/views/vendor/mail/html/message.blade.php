{{-- InvoLeaf's own emails to account holders, teammates and invitees (#103). Client emails use mail::client. --}}
<x-mail::layout>
{{-- Header --}}
<x-slot:header>
<x-mail::header :url="config('app.url')" :message="$message ?? null">
{{ config('app.name') }}
</x-mail::header>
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

{{-- Footer --}}
<x-slot:footer>
<x-mail::footer>
{{ config('app.name') }}@if (config('app.legal_name') && config('app.legal_name') !== config('app.name')), operated by {{ config('app.legal_name') }}@endif · [{{ config('app.contact_email') }}](mailto:{{ config('app.contact_email') }})<br>
You’re getting this because you have an {{ config('app.name') }} account or were invited to one.
</x-mail::footer>
</x-slot:footer>
</x-mail::layout>
