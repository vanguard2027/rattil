@extends('layouts.dashboard')
@section('title', 'خطة الحفظ الأسبوعية')
@section('content')
<div class="page-heading">
    <div>
        <h2>خطة الحفظ الأسبوعية</h2>
        <p>أسبوع {{ $currentWeek->week_start->format('Y-m-d') }} إلى {{ $currentWeek->week_end->format('Y-m-d') }} · تسير خطة الحفظ عكسيًا: تبدأ من سورة الناس حتى إكمال الجزء 30، ثم الجزء 29، ثم 28 وهكذا.</p>
    </div>
    <a href="{{ route('student.dashboard') }}" class="btn btn-outline-secondary">رجوع للوحة الطالب</a>
</div>

@if(! $student->weekly_minimum_pages)
    <div class="alert alert-info" role="status">لم يحدد المحفّظ حدّك الأدنى الأسبوعي بعد. ستظهر هنا خطتك فور تحديده.</div>
@endif

<div class="row g-3 mb-4">
    <div class="col-md-3"><div class="data-panel h-100"><h3 class="h6 text-muted">موضع البداية</h3><p class="mb-0">{{ $currentWeek->start_surah ? $currentWeek->start_surah.': '.$currentWeek->start_ayah.' (صفحة '.$currentWeek->start_page.'، الجزء '.$currentWeek->start_juz.')' : 'أنجزت المسار كاملًا' }}</p></div></div>
    <div class="col-md-3"><div class="data-panel h-100"><h3 class="h6 text-muted">الهدف الأسبوعي</h3><p class="mb-0">{{ $currentWeek->target_surah ? $currentWeek->target_surah.': '.$currentWeek->target_ayah.' (صفحة '.$currentWeek->target_page.'، الجزء '.$currentWeek->target_juz.')' : '—' }}</p><small class="text-muted">{{ $currentWeek->target_page_count }} صفحة مطلوبة للحد الأدنى</small></div></div>
    <div class="col-md-3"><div class="data-panel h-100"><h3 class="h6 text-muted">إنجازي هذا الأسبوع</h3><p class="fs-4 mb-0">{{ $currentWeek->completed_page_count }} / {{ $currentWeek->minimum_pages }} صفحة</p><small class="text-muted">{{ number_format($currentWeek->progress_percent, 1) }}% · المتبقي {{ $currentWeek->remaining_pages }} صفحة</small></div></div>
    <div class="col-md-3"><div class="data-panel h-100"><h3 class="h6 text-muted">نتيجة الأسبوع والتقييم</h3><p class="mb-0"><span class="rt-badge {{ $currentWeek->week_result === 'below_minimum' ? 'no' : 'ok' }}">{{ $currentWeek->week_result_label }}</span></p><small class="text-muted">الحضور {{ $currentWeek->attendance_present_days }} · الغياب {{ $currentWeek->attendance_absent_days }} · الالتزام: {{ $currentWeek->commitment_label }}</small></div></div>
</div>

<section class="data-panel">
    <h3>تقاريري السابقة</h3>
    <div class="table-responsive">
        <table class="table align-middle">
            <thead><tr><th>الأسبوع</th><th>البداية</th><th>الهدف</th><th>المنجز</th><th>النسبة</th><th>النتيجة</th><th>الالتزام</th><th>ملاحظات المحفّظ</th><th>الحالة</th></tr></thead>
            <tbody>
            @forelse($history as $report)
                <tr>
                    <td>{{ $report->week_start->format('Y-m-d') }} – {{ $report->week_end->format('Y-m-d') }}</td>
                    <td>{{ $report->start_surah ? $report->start_surah.': '.$report->start_ayah : '—' }}</td>
                    <td>{{ $report->target_surah ? $report->target_surah.': '.$report->target_ayah : '—' }}</td>
                    <td>{{ $report->completed_page_count }} / {{ $report->minimum_pages }} صفحة</td>
                    <td>{{ number_format($report->progress_percent, 1) }}%</td>
                    <td><span class="rt-badge {{ $report->week_result === 'below_minimum' ? 'no' : 'ok' }}">{{ $report->week_result_label }}</span></td>
                    <td>حضور {{ $report->attendance_present_days }} · غياب {{ $report->attendance_absent_days }} · {{ $report->commitment_label }}</td>
                    <td>{{ $report->teacher_notes ?: '—' }}</td>
                    <td>{{ $report->status_label }}</td>
                </tr>
            @empty
                <tr><td colspan="9" class="empty-row">لا توجد تقارير سابقة بعد. ستظهر هنا تقاريرك الأسبوعية المعتمدة وغير المعتمدة.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</section>
@endsection
