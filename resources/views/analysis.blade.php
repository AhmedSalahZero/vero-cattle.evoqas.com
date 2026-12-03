<!DOCTYPE html>
{{-- ══════════════════════════════════════════════════════════════
     Page shell for Cattle Analysis & Planning.
     It has its OWN look (resources/css/financial-studio.css) and its
     OWN script (resources/js/analysis.js). The ERP shell (app.blade.php)
     is not touched.
     ══════════════════════════════════════════════════════════════ --}}
@php
    $u    = auth()->user();
    $lang = $u->language ?? 'en';
@endphp
<html lang="{{ $lang }}" dir="{{ $lang === 'ar' ? 'rtl' : 'ltr' }}" data-theme="{{ $u->theme ?? 'dark' }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title inertia>{{ config('app.name') }}</title>
        <link rel="icon" type="image/x-icon" href="/icon.ico">

        @routes
        @vite(['resources/css/financial-studio.css', 'resources/js/analysis.js'])
        @inertiaHead
    </head>
    <body>
        @inertia
    </body>
</html>
