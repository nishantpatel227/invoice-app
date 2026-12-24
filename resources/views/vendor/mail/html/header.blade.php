@props(['url'])
{{-- InvoLeaf's own emails: the logo as PNG (email apps don't show SVG), with a white version for night mode (#103) --}}
<tr>
<td class="header">
<a href="{{ $url }}" style="display: inline-block;">
<img src="{{ asset('images/email/logo.png') }}" class="logo-light" width="137" height="28" alt="{{ config('app.name') }}" style="display: inline-block; height: 28px; width: 137px; border: 0;">
<img src="{{ asset('images/email/logo-on-dark.png') }}" class="logo-dark" width="137" height="28" alt="{{ config('app.name') }}" style="height: 28px; width: 137px; border: 0;">
</a>
</td>
</tr>
