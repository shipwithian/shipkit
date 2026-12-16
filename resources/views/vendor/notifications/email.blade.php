<x-mail::message :eyebrow="$eyebrow ?? null">
<h1>{{ $greeting ?: $subject }}</h1>

@foreach ($introLines as $line)
{{ $line }}

@endforeach
@isset($actionText)
<x-mail::button :url="$actionUrl" :color="$level === 'error' ? 'error' : 'primary'">
{{ $actionText }}
</x-mail::button>
@endisset

@foreach ($outroLines as $line)
<p class="muted">{{ $line }}</p>

@endforeach
@if (! empty($salutation))
{{ $salutation }}
@endif

@isset($actionText)
<x-slot:subcopy>
@lang('Button not working? Copy this link into your browser:')<br>
<span class="break-all">[{{ $displayableActionUrl }}]({{ $actionUrl }})</span>
</x-slot:subcopy>
@endisset

@isset($footer)
<x-slot:footer>
{{ $footer }}
</x-slot:footer>
@endisset
</x-mail::message>
