@extends('layouts.dashboard')

@section('title', 'لوحة المدير')

@section('content')
<div class="rt-dash">
    <div class="welcome-panel">
        <div>
            <span class="eyebrow">إدارة المركز</span>
            <h2>مرحبًا، {{ auth()->user()->name }}</h2>
            <p>نظرة سريعة على بيانات المركز وسجلاته التعليمية.</p>
        </div>
    </div>

    <div class="row g-3">
        @foreach ([
            ['الطلاب', $studentCount, 'M16 20v-1a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v1M10 11a3 3 0 1 0 0-6 3 3 0 0 0 0 6M20 20v-1a3 3 0 0 0-2.2-2.9M15.5 5.2a3 3 0 0 1 0 5.6', 'ic-pine'],
            ['المحفّظون', $teacherCount, 'M12 7v13M3 5.5C5 4.5 8 4.5 12 7c4-2.5 7-2.5 9-1.5V18c-2-1-5-1-9 1.5-4-2.5-7-2.5-9-1.5z', 'ic-violet'],
            ['الحلقات النشطة', $circleCount, 'M3 21h18M5 21V8l7-4 7 4v13M9 21v-6h6v6', 'ic-amber'],
            ['الدورات القائمة', $courseCount, 'M6 3h12v18l-6-4-6 4z', 'ic-rose'],
        ] as [$label, $count, $path, $tint])
            <div class="col-6 col-xl-3">
                <article class="stat-card">
                    <span class="module-icon {{ $tint }}"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $path }}"/></svg></span>
                    <div>
                        <div class="stat-value">{{ $count }}</div>
                        <div class="stat-label">{{ $label }}</div>
                    </div>
                </article>
            </div>
        @endforeach
    </div>

    <h3 class="rt-sec-title">وصول سريع</h3>
    <nav class="quick-links" aria-label="وصول سريع">
        <a href="{{ route('admin.students.index') }}">إدارة الطلاب <span>←</span></a>
        <a href="{{ route('admin.teachers.index') }}">إدارة المحفّظين <span>←</span></a>
        <a href="{{ route('admin.circles.index') }}">إدارة الحلقات <span>←</span></a>
        <a href="{{ route('attendance.index') }}">سجلات الحضور <span>←</span></a>
        <a href="{{ route('weekly-reports.index') }}">المتابعة الأسبوعية <span>←</span></a>
    </nav>
</div>
@endsection
