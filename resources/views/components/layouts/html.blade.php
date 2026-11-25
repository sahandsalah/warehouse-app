{{-- Shared <html> shell: language, text direction (RTL for Kurdish), fonts and CSS. --}}
@props(['title' => null])
@php
    $locale = app()->getLocale();
    $dir = in_array($locale, config('app.rtl_locales'), true) ? 'rtl' : 'ltr';
@endphp
<!DOCTYPE html>
<html lang="{{ $locale }}" dir="{{ $dir }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#0f766e">
    {{-- Installable app (PWA): home-screen icon on Android and iPhone. --}}
    <link rel="manifest" href="/manifest.webmanifest">
    <link rel="icon" type="image/png" sizes="32x32" href="/icons/favicon-32.png">
    <link rel="apple-touch-icon" href="/icons/apple-touch-icon.png">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-title" content="Warehouse">
    <meta name="apple-mobile-web-app-status-bar-style" content="default">
    <title>{{ $title ? $title.' · ' : '' }}{{ __('app.name') }}</title>
    @livewireStyles
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body {{ $attributes->merge(['class' => 'min-h-dvh font-sans']) }}>
    {{ $slot }}
    @livewireScriptConfig
</body>
</html>
