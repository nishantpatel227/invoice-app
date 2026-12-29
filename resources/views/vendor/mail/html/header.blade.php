@props(['url', 'message' => null])
{{-- InvoLeaf's own emails: the logo as PNG (email apps don't show SVG), with a white version for night mode (#103). It travels inside the
     email, so it shows even when the email app can't reach the site; only a preview without a message links to it. --}}
@php
    $src = fn (string $file) => $message ? $message->embed(public_path("images/email/{$file}")) : asset("images/email/{$file}");
@endphp
<tr>
<td class="header">
<a href="{{ $url }}" style="display: inline-block;">
<img src="{{ $src('logo.png') }}" class="logo-light" width="137" height="28" alt="{{ config('app.name') }}" style="display: inline-block; height: 28px; width: 137px; border: 0;">
<img src="{{ $src('logo-on-dark.png') }}" class="logo-dark" width="137" height="28" alt="{{ config('app.name') }}" style="height: 28px; width: 137px; border: 0;">
</a>
</td>
</tr>
