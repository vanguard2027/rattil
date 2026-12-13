<!doctype html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}">
    <meta name="viewport" content="width=device-width, initial-scale=1"><meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title') | رَتِّل</title>
    <link rel="preconnect" href="https://fonts.bunny.net" crossorigin><link href="https://fonts.bunny.net/css?family=ibm-plex-sans-arabic:400,500,600,700|amiri-quran:400&display=swap" rel="stylesheet">
    <link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.rtl.min.css" rel="stylesheet"><link href="{{ asset('assets/css/rattil.css') }}" rel="stylesheet">
    <style>
        /* ===== Dashboard shell — same identity as the home page, static (no animation) ===== */
        body.dashboard-page {
            --ink: #10201a;
            --ink-soft: #41554b;
            --muted: #5f7268;
            --line: #dce6e0;
            --bg: #f3f7f4;
            --green: #166a4a;
            --green-light: #3cb887;
            --gold: #e8b84a;
            --gold-deep: #c99a2e;
            --side-w: 264px;

            display: block;
            margin: 0;
            font-family: 'Cairo', 'IBM Plex Sans Arabic', sans-serif;
            background: var(--bg);
            color: var(--ink);
            -webkit-font-smoothing: antialiased;
        }
        body.dashboard-page *:focus-visible { outline: 3px solid rgba(22, 106, 74, .5); outline-offset: 2px; }

        /* ---------- Sidebar ---------- */
        body.dashboard-page .sidebar {
            position: fixed; top: 0; bottom: 0; right: 0; left: auto;
            z-index: 30;
            display: flex; flex-direction: column;
            width: var(--side-w); height: auto;
            padding: 1.3rem 1rem;
            overflow-y: auto;
            color: rgba(255, 255, 255, .85);
            background: linear-gradient(180deg, #08170f 0%, #0f3d2c 100%);
            border: 0;
        }
        body.dashboard-page .sidebar-brand {
            display: flex; align-items: center; gap: 12px;
            margin: 0 .3rem 1.4rem; padding: 0;
            color: #fff; font-size: 1.45rem; font-weight: 800;
            text-decoration: none;
        }
        body.dashboard-page .sidebar-brand:hover { color: #fff; }
        body.dashboard-page .sidebar-brand .brand-icon {
            display: inline-flex; align-items: center; justify-content: center;
            width: 42px; height: 42px; flex: none;
            border-radius: 13px;
            background: linear-gradient(135deg, #f3cf72, var(--gold-deep));
            color: #3b2a05;
            box-shadow: 0 8px 18px rgba(201, 154, 46, .3);
        }
        body.dashboard-page .sidebar-brand .brand-icon svg { width: 24px; height: 24px; }
        body.dashboard-page .sidebar-caption {
            margin: 0 .5rem .6rem;
            color: rgba(255, 255, 255, .5);
            font-size: .8rem; font-weight: 700;
        }
        body.dashboard-page .sidebar-nav { display: flex; flex-direction: column; gap: 4px; }
        body.dashboard-page .side-link {
            position: relative;
            display: flex; align-items: center; gap: 12px;
            padding: .7rem 1rem;
            border-radius: 12px;
            color: rgba(255, 255, 255, .82);
            font-size: .98rem; font-weight: 600;
            text-decoration: none;
        }
        body.dashboard-page .side-link svg { width: 20px; height: 20px; flex: none; }
        body.dashboard-page .side-link:hover { background: rgba(255, 255, 255, .08); color: #fff; }
        body.dashboard-page .side-link.active { background: rgba(232, 184, 74, .16); color: #f6dd96; }
        body.dashboard-page .side-link.active::before {
            content: ""; position: absolute; right: 0; top: 22%; bottom: 22%;
            width: 3px; border-radius: 3px; background: var(--gold);
        }
        body.dashboard-page .sidebar-note {
            margin: auto .2rem 0; padding: .85rem 1rem;
            border-radius: 14px;
            background: rgba(255, 255, 255, .07);
            border: 1px solid rgba(255, 255, 255, .12);
            color: rgba(255, 255, 255, .78);
            font-size: .85rem; font-weight: 600; line-height: 1.8;
        }
        body.dashboard-page .sidebar-note::before {
            content: ""; display: inline-block; width: 8px; height: 8px; margin-left: 8px;
            border-radius: 50%; background: var(--gold);
        }

        /* ---------- Main area ---------- */
        body.dashboard-page .dashboard-main {
            display: flex; flex-direction: column;
            min-height: 100vh;
            margin: 0 var(--side-w) 0 0; width: auto; max-width: none;
            background: transparent;
        }
        body.dashboard-role-student .sidebar { display: none; }
        body.dashboard-role-student .dashboard-main { margin: 0; width: 100%; }
        body.dashboard-page .topbar {
            position: sticky; top: 0; z-index: 20;
            display: flex; align-items: center; justify-content: space-between; gap: 1rem;
            padding: .8rem 1.5rem;
            background: #fff;
            border-bottom: 1px solid var(--line);
            box-shadow: 0 4px 16px rgba(16, 32, 26, .04);
        }
        body.dashboard-page .topbar .small { color: var(--muted) !important; font-size: .8rem; font-weight: 600; }
        body.dashboard-page .topbar-title { margin: 0; font-size: 1.25rem; font-weight: 800; color: var(--ink); line-height: 1.5; }
        body.dashboard-page .user-menu { display: flex; align-items: center; gap: 10px; font-weight: 700; color: var(--ink-soft); }
        body.dashboard-page .user-avatar {
            display: inline-flex; align-items: center; justify-content: center;
            width: 38px; height: 38px;
            border-radius: 50%;
            background: linear-gradient(135deg, #f3cf72, var(--gold-deep));
            color: #3b2a05; font-weight: 800;
        }
        body.dashboard-page .user-menu form { margin: 0; }
        body.dashboard-page .user-menu .btn {
            padding: .35rem 1.1rem;
            font-family: inherit; font-weight: 700;
            color: var(--ink-soft); background: #fff;
            border: 1.5px solid var(--line); border-radius: 999px;
        }
        body.dashboard-page .user-menu .btn:hover { color: #be3f58; background: #fdecec; border-color: #f3c1c9; }

        body.dashboard-page .content-area { flex: 1; width: 100%; max-width: 1240px; margin: 0 auto; padding: 1.5rem; }
        body.dashboard-page .flash-area { width: 100%; max-width: 1240px; margin: 0 auto; padding: 1rem 1.5rem 0; }
        body.dashboard-page .flash-notice { width: 100%; margin: 0; }
        body.dashboard-page .alert { font-weight: 600; border: 0; }
        body.dashboard-page .alert-success { background: #e3f4ea; color: #166a4a; }
        body.dashboard-page .alert-danger { background: #fdecec; color: #9b1c1c; }
        body.dashboard-page .dashboard-footer {
            padding: 1.1rem 1.5rem;
            text-align: center; color: var(--muted); font-size: .85rem; font-weight: 600;
            border-top: 1px solid var(--line);
            background: transparent;
        }

        /* ---------- Tablet / phone: sidebar becomes a top strip ---------- */
        @media (max-width: 991px) {
            body.dashboard-page .sidebar {
                position: static; width: auto;
                padding: .9rem 1rem .7rem; overflow: visible;
            }
            body.dashboard-page .sidebar-brand { margin-bottom: .8rem; }
            body.dashboard-page .sidebar-caption, body.dashboard-page .sidebar-note { display: none; }
            body.dashboard-page .sidebar-nav { flex-direction: row; gap: 6px; overflow-x: auto; padding-bottom: .3rem; }
            body.dashboard-page .side-link { flex: none; padding: .55rem .95rem; white-space: nowrap; }
            body.dashboard-page .side-link.active::before { display: none; }
            body.dashboard-page .dashboard-main { margin: 0; min-height: 0; }
            body.dashboard-page .topbar { position: static; padding: .8rem 1rem; }
            body.dashboard-page .content-area { padding: 1.1rem 1rem; }
            body.dashboard-page .flash-area { padding: .85rem 1rem 0; }
        }
    </style>
    @stack('styles')
</head>
<body class="dashboard-page dashboard-role-{{ auth()->user()->role }}">
<aside class="sidebar">
    <a class="brand-mark sidebar-brand" href="{{ route(auth()->user()->role.'.dashboard') }}"><span class="brand-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 7v13M3 5.5C5 4.5 8 4.5 12 7c4-2.5 7-2.5 9-1.5V18c-2-1-5-1-9 1.5-4-2.5-7-2.5-9-1.5z"/></svg></span> رَتِّل</a>
    <div class="sidebar-caption">القائمة الرئيسية</div>
    <nav class="sidebar-nav">
        <a class="side-link {{ request()->routeIs('*.dashboard') ? 'active' : '' }}" href="{{ route(auth()->user()->role.'.dashboard') }}"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 4h7v7H4zM13 4h7v7h-7zM4 13h7v7H4zM13 13h7v7h-7z"/></svg> لوحة التحكم</a>
        @if (auth()->user()->role === 'admin')
            <a class="side-link {{ request()->routeIs('admin.students.*') ? 'active' : '' }}" href="{{ route('admin.students.index') }}"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M16 20v-1a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v1M10 11a3 3 0 1 0 0-6 3 3 0 0 0 0 6M20 20v-1a3 3 0 0 0-2.2-2.9M15.5 5.2a3 3 0 0 1 0 5.6"/></svg> الطلاب</a>
            <a class="side-link {{ request()->routeIs('admin.teachers.*') ? 'active' : '' }}" href="{{ route('admin.teachers.index') }}"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3l9 4.5-9 4.5-9-4.5zM6 10v5c0 1.7 2.7 3 6 3s6-1.3 6-3v-5"/></svg> المحفّظون</a>
            <a class="side-link {{ request()->routeIs('admin.circles.*') ? 'active' : '' }}" href="{{ route('admin.circles.index') }}"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 21h18M5 21V8l7-4 7 4v13M9 21v-6h6v6"/></svg> الحلقات</a>
            <a class="side-link {{ request()->routeIs('admin.courses.*') ? 'active' : '' }}" href="{{ route('admin.courses.index') }}"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 3h12v18l-6-4-6 4z"/></svg> الدورات</a>
        @endif
        @if (auth()->user()->role === 'teacher')
            <a class="side-link {{ request()->routeIs('teacher.circles.*') ? 'active' : '' }}" href="{{ route('teacher.circles.index') }}"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 21h18M5 21V8l7-4 7 4v13M9 21v-6h6v6"/></svg> حلقاتي</a>
        @endif
        @if (in_array(auth()->user()->role, ['admin', 'teacher'], true))
            <a class="side-link {{ request()->routeIs('attendance.*') ? 'active' : '' }}" href="{{ route('attendance.index') }}"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M7 5h10a3 3 0 0 1 3 3v9a3 3 0 0 1-3 3H7a3 3 0 0 1-3-3V8a3 3 0 0 1 3-3zM8 3v4M16 3v4M9 13l2.2 2.2L15.5 11"/></svg> الحضور والغياب</a>
            <a class="side-link {{ request()->routeIs('memorization.*') ? 'active' : '' }}" href="{{ route('memorization.index') }}"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 7v13M3 5.5C5 4.5 8 4.5 12 7c4-2.5 7-2.5 9-1.5V18c-2-1-5-1-9 1.5-4-2.5-7-2.5-9-1.5z"/></svg> الحفظ والمراجعة</a>
            <a class="side-link {{ request()->routeIs('weekly-reports.*', 'weekly-minimums.*') ? 'active' : '' }}" href="{{ route('weekly-reports.index') }}"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 4h16M4 10h16M4 16h10M6 3v3M18 3v3"/></svg> المتابعة الأسبوعية</a>
            <a class="side-link {{ request()->routeIs('reports.*') ? 'active' : '' }}" href="{{ route('reports.index') }}"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 20h18M6 16v-4M11 16V8M16 16v-6M20 7l-3 3"/></svg> التقارير الشاملة</a>
        @endif
        @if (auth()->user()->role === 'student')
            <a class="side-link {{ request()->routeIs('reports.*') ? 'active' : '' }}" href="{{ route('reports.index') }}"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 20h18M6 16v-4M11 16V8M16 16v-6M20 7l-3 3"/></svg> تقاريري</a>
        @endif
    </nav>
</aside>
<div class="dashboard-main">
    <header class="topbar"><div><span class="text-muted small">{{ auth()->user()->role === 'admin' ? 'إدارة المركز' : (auth()->user()->role === 'teacher' ? 'مساحة المحفّظ' : 'مساحة الطالب') }}</span><h1 class="topbar-title">@yield('title')</h1></div>
        <div class="user-menu">@php($accountDisplayName = auth()->user()->role === 'student' ? (auth()->user()->student?->short_name ?: auth()->user()->name) : auth()->user()->name)<span class="user-avatar">{{ mb_substr($accountDisplayName, 0, 1) }}</span><span class="d-none d-sm-inline">{{ $accountDisplayName }}</span><form method="POST" action="{{ route('logout') }}">@csrf<button class="btn btn-outline-secondary btn-sm" type="submit">خروج</button></form></div>
    </header>
    @if (session('status'))
        <div class="flash-area">
            <div class="flash-notice flash-notice-success" role="status">
                <span class="flash-notice-icon" aria-hidden="true">✓</span>
                <span class="flash-notice-message">{{ session('status') }}</span>
                <button class="flash-notice-close" type="button" aria-label="إغلاق الإشعار" onclick="this.closest('.flash-notice').remove()">×</button>
            </div>
        </div>
    @endif
    @if ($errors->any())
        <div class="flash-area">
            <div class="flash-notice flash-notice-error" role="alert">
                <span class="flash-notice-icon" aria-hidden="true">!</span>
                <span class="flash-notice-message">{{ $errors->first() }}</span>
                <button class="flash-notice-close" type="button" aria-label="إغلاق الإشعار" onclick="this.closest('.flash-notice').remove()">×</button>
            </div>
        </div>
    @endif
    <main class="content-area">@yield('content')</main>
    <footer class="dashboard-footer">رَتِّل · رحلتك في حفظ كتاب الله وإتقانه</footer>
</div>
<script src="{{ asset('assets/js/bulk-student-picker.js') }}" defer></script>
@stack('scripts')
</body>
</html>
