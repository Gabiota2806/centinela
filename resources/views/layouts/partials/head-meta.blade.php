@php
    $appName = (string) config('app.name', 'Centinela');
    $pageTitle = filled($title ?? null) ? "{$title} · {$appName}" : $appName;
@endphp

<title>{{ $pageTitle }}</title>
<meta name="theme-color" content="#0B4F55">
<link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}">
<link rel="icon" href="{{ asset('favicon.ico') }}" sizes="any">
<link rel="apple-touch-icon" sizes="180x180" href="{{ asset('apple-touch-icon.png') }}">
<link rel="manifest" href="{{ asset('site.webmanifest') }}">
