@props(['title' => config('app.name'), 'preview' => null])
{{-- The base of every email (#103): InvoLeaf's account emails (message) and the business's client emails (client) --}}
<!DOCTYPE html PUBLIC "-//W3C//DTD XHTML 1.0 Transitional//EN" "http://www.w3.org/TR/xhtml1/DTD/xhtml1-transitional.dtd">
<html xmlns="http://www.w3.org/1999/xhtml" lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
<title>{{ $title }}</title>
<meta name="viewport" content="width=device-width, initial-scale=1.0" />
<meta http-equiv="Content-Type" content="text/html; charset=UTF-8" />
<meta name="color-scheme" content="light dark">
<meta name="supported-color-schemes" content="light dark">
<style>
@media only screen and (max-width: 600px) {
.inner-body,
.footer {
width: 100% !important;
}
.content-cell {
padding: 24px 20px !important;
}
}

@media only screen and (max-width: 500px) {
.button {
display: block !important;
text-align: center !important;
}
}

/* Night mode in Apple Mail, iOS and Outlook apps that honour it; Gmail keeps the day colours */
.logo-dark {
display: none !important;
}
@media (prefers-color-scheme: dark) {
body, .wrapper, .body {
background-color: #141926 !important;
}
.inner-body {
background-color: #20273a !important;
border-color: #343d52 !important;
}
p, li, td, .panel-content p, .table td {
color: #e6eaf2 !important;
}
h1, h2, h3, strong, .header a, .header-name {
color: #ffffff !important;
}
a {
color: #a6d8ff !important;
}
.footer p, .footer a, .subcopy p, p.sub, small, .muted {
color: #c4cbd9 !important;
}
.panel-content {
background-color: #2d364c !important;
}
.button-primary, .button-blue {
background-color: #a6d8ff !important;
border-color: #a6d8ff !important;
color: #0f1f56 !important;
}
.client-logo {
box-sizing: content-box !important;
background-color: #ffffff !important;
border-radius: 8px !important;
padding: 8px 12px !important;
}
.logo-light {
display: none !important;
}
.logo-dark {
display: inline-block !important;
}
}
</style>
{!! $head ?? '' !!}
</head>
<body>
@if (! empty($preview))
{{-- Shown beside the subject in the inbox, never in the email; the blanks keep the next words out of that line --}}
<div style="display: none; max-height: 0; overflow: hidden; mso-hide: all;">{{ $preview }}{!! str_repeat('&#847;&zwnj;&nbsp;', 60) !!}</div>
@endif

<table class="wrapper" width="100%" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td align="center">
<table class="content" width="100%" cellpadding="0" cellspacing="0" role="presentation">
{!! $header ?? '' !!}

<!-- Email Body -->
<tr>
<td class="body" width="100%" cellpadding="0" cellspacing="0" style="border: hidden !important;">
<table class="inner-body" align="center" width="570" cellpadding="0" cellspacing="0" role="presentation">
<!-- Body content -->
<tr>
<td class="content-cell">
{!! Illuminate\Mail\Markdown::parse($slot) !!}

{!! $subcopy ?? '' !!}
</td>
</tr>
</table>
</td>
</tr>

{!! $footer ?? '' !!}
</table>
</td>
</tr>
</table>
</body>
</html>
