{{-- Plain-text version of InvoLeaf's own emails (#103) --}}
<x-mail::layout>
    <x-slot:header>
        <x-mail::header :url="config('app.url')">
            {{ config('app.name') }}
        </x-mail::header>
    </x-slot:header>

    {!! \App\Support\EmailText::unescape($slot) !!}

    @isset($subcopy)
        <x-slot:subcopy>
            <x-mail::subcopy>
                {{ $subcopy }}
            </x-mail::subcopy>
        </x-slot:subcopy>
    @endisset

    <x-slot:footer>
        <x-mail::footer>
            {{ config('app.name') }}@if (config('app.legal_name') && config('app.legal_name') !== config('app.name')), operated by {{ config('app.legal_name') }}@endif · {{ config('app.contact_email') }}
        </x-mail::footer>
    </x-slot:footer>
</x-mail::layout>
