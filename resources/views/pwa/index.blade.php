<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title>Absensi - {{ config('app.name') }}</title>
    <meta name="theme-color" content="#1b1b26">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-title" content="Absensi">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <link rel="manifest" href="/absen/manifest.webmanifest">
    <link rel="icon" type="image/png" href="/pwa/icons/icon-192.png">
    <link rel="apple-touch-icon" href="/pwa/icons/apple-touch-icon.png">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="/pwa/theme.css?v={{ $versi }}">
    <link rel="stylesheet" href="/pwa/style.css?v={{ $versi }}">
    @vite('resources/js/alerts.js')
    <link rel="stylesheet" href="/password-visibility.css">
    <script defer src="/password-visibility.js"></script>
</head>
<body>
    <main id="app">
        <noscript><p style="padding:24px">Aplikasi absensi membutuhkan JavaScript.</p></noscript>
    </main>
    <div id="toast" aria-live="polite"></div>
    <script type="module" src="/pwa/app.js?v={{ $versi }}"></script>
</body>
</html>
