@extends('layouts.dashboard')

@section('title', 'لوحة المحفّظ')

@section('content')
<div class="rt-dash">
    <div class="welcome-panel">
        <div>
            <span class="eyebrow">مساحة المحفّظ</span>
            <h2>أهلًا بك، {{ auth()->user()->name }}</h2>
            <p>حلقاتك وطلابك وسجلات الحضور والتسميع.</p>
        </div>
    </div>

    <div class="rt-actions">
        <a href="{{ route('attendance.create') }}" class="btn btn-brand">فتح سجل حصة</a>
        <a href="{{ route('memorization.create') }}" class="btn btn-outline-brand">تسجيل تسميع</a>
        <a href="{{ route('weekly-reports.index') }}" class="btn btn-outline-brand">المتابعة الأسبوعية</a>
    </div>

    <h3 class="rt-sec-title">حلقاتك</h3>
    <div class="row g-3">
        @forelse ($circles as $circle)
            <div class="col-md-6">
                <a class="module-card" href="{{ route('teacher.circles.show', $circle) }}">
                    <span class="module-icon ic-pine"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 21h18M5 21V8l7-4 7 4v13M9 21v-6h6v6"/></svg></span>
                    <div>
                        <h3>{{ $circle->name }}</h3>
                        <p><span class="status-pill status-on">{{ $circle->education_stage_label }}</span> · {{ $circle->students_count }} طالب · {{ $circle->study_days ?: 'أيام التحفيظ غير محددة' }}</p>
                    </div>
                    <span class="rt-go" aria-hidden="true">←</span>
                </a>
            </div>
        @empty
            <div class="col-12">
                <div class="empty-state">
                    <h3>لا توجد حلقات مسندة حاليًا</h3>
                    <p>ستظهر الحلقات هنا بعد أن يسندها مدير المركز إلى حسابك.</p>
                </div>
            </div>
        @endforelse
    </div>
</div>
@endsection
