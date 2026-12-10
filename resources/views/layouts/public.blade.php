<!doctype html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'رَتِّل') | رَتِّل</title>
    <link rel="preconnect" href="https://fonts.bunny.net" crossorigin>
    <link href="https://fonts.bunny.net/css?family=ibm-plex-sans-arabic:400,500,600,700|amiri-quran:400&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.rtl.min.css" rel="stylesheet">
    <link href="{{ asset('assets/css/rattil.css') }}" rel="stylesheet">
    @stack('styles')
</head>
<body>
@hasSection('hide_nav')
@else
<header class="public-nav">
    <nav class="container navbar navbar-expand-lg py-3" aria-label="التنقل الرئيسي">
        <a class="navbar-brand brand-mark" href="{{ route('home') }}"><span class="brand-icon">ر</span> رَتِّل</a>
        <div class="d-flex align-items-center gap-3 me-auto">
            <a class="nav-link d-none d-sm-inline" href="#about">عن المركز</a>
            <a class="btn btn-brand btn-sm px-4" href="{{ route('login') }}">تسجيل الدخول</a>
        </div>
    </nav>
</header>
@endif
@if (session('status'))
    <div class="container flash-area">
        <div class="flash-notice flash-notice-success" role="status">
            <span class="flash-notice-icon" aria-hidden="true">✓</span>
            <span class="flash-notice-message">{{ session('status') }}</span>
            <button class="flash-notice-close" type="button" aria-label="إغلاق الإشعار" onclick="this.closest('.flash-notice').remove()">×</button>
        </div>
    </div>
@endif
<main>@yield('content')</main>
@hasSection('hide_footer')
@else
<footer class="site-footer"><div class="container d-flex flex-wrap justify-content-between gap-2"><span>رَتِّل — رحلتك في حفظ كتاب الله وإتقانه</span><span>© {{ date('Y') }} جميع الحقوق محفوظة</span></div></footer>
@endif
@stack('scripts')
</body>
</html>
