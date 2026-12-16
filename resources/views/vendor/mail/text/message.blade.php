@props(['eyebrow' => null])
{{-- Without the subcopy: it repeats the button's address, which plain text already shows. --}}
<x-mail::layout>
<x-slot:header>
<x-mail::header :url="App\Support\AppDomains::publicUrl()">
{{ config('app.name') }}
</x-mail::header>
</x-slot:header>

@if (filled($eyebrow))
{{ Str::upper($eyebrow) }}

@endif
{{ $slot }}

<x-slot:footer>
<x-mail::footer>
{{ $footer ?? '' }}

© {{ date('Y') }} {{ config('app.name') }}
</x-mail::footer>
</x-slot:footer>
</x-mail::layout>
