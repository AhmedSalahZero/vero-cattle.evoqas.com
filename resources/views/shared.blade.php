<!DOCTYPE html>
{{-- ══════════════════════════════════════════════════════════════
     Page shell for a Financial Study opened through a share link.
     No signed-in user is read here: the viewer has no account.
     Only the addresses of the share page are sent to the browser (config/ziggy.php, group "shared").
     ══════════════════════════════════════════════════════════════ --}}
<html lang="en" dir="ltr" data-theme="light">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="robots" content="noindex, nofollow, noarchive">
        <meta name="referrer" content="no-referrer">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title inertia>Financial Study</title>
        <link rel="icon" type="image/x-icon" href="/icon.ico">

        @routes('shared')
        @vite(['resources/css/financial-studio.css', 'resources/js/analysis.js'])
        @inertiaHead
    </head>
    <body>
        @inertia
    </body>
</html>
