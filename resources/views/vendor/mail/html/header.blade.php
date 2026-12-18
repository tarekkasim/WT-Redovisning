@props(['url'])
{{-- PNG logos work in email clients that do not support SVG. The alt text remains readable with images blocked. --}}
<tr>
<td class="header">
<a href="{{ $url }}" style="display: inline-block;">
@if(config('app.brand_name') === 'WT Redovisning')
<img src="{{ asset('brand/wt-redovisning-mail.png') }}" width="240" height="40" style="width: 240px; height: auto; max-width: 100%; background: #ffffff;" alt="WT Redovisning">
@else
<img src="{{ asset('brand/nonox-mail.png') }}" class="logo" width="147" height="32" alt="{{ trim(strip_tags((string) $slot)) }}">
@endif
</a>
</td>
</tr>
