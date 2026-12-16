@props(['url'])
<tr>
<td class="header gutter">
<table class="header-inner" align="center" width="570" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td class="header-logo" width="40">
<a href="{{ $url }}"><img src="{{ App\Support\AppDomains::publicUrl('apple-touch-icon.png') }}" class="logo" width="40" height="40" alt=""></a>
</td>
<td class="header-name">
<a href="{{ $url }}">{!! $slot !!}</a>
</td>
</tr>
</table>
</td>
</tr>
