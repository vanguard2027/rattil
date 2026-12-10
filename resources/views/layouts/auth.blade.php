<!doctype html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'تسجيل الدخول') | رَتِّل</title>
    <link rel="preconnect" href="https://fonts.bunny.net" crossorigin>
    <link href="https://fonts.bunny.net/css?family=ibm-plex-sans-arabic:400,500,600,700|amiri-quran:400&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.rtl.min.css" rel="stylesheet">
    <link href="{{ asset('assets/css/rattil.css') }}" rel="stylesheet">
    @stack('styles')
</head>
<body class="auth-page">
<main class="auth-shell">
    <a class="brand-mark auth-brand" href="{{ route('home') }}"><span class="brand-icon">ر</span> رَتِّل</a>
    @yield('content')
    <a href="{{ route('home') }}" class="back-link">العودة إلى الصفحة الرئيسية</a>
</main>
@stack('scripts')
</body>
</html>
