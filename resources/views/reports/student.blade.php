@extends('layouts.dashboard')
@section('title', 'تقرير الطالب الشهري')
@section('content')
@php
    $positionLabel = function (?array $position): string {
        if (! $position || empty($position['surah'])) {
            return '—';
        }
        return $position['surah'].': '.$position['ayah'].' (صفحة '.$position['page'].'، الجزء '.$position['juz'].')';
    };
    $monthNames = [1 => 'يناير', 2 => 'فبراير', 3 => 'مارس', 4 => 'أبريل', 5 => 'مايو', 6 => 'يونيو', 7 => 'يوليو', 8 => 'أغسطس', 9 => 'سبتمبر', 10 => 'أكتوبر', 11 => 'نوفمبر', 12 => 'ديسمبر'];
    $resultLabels = \App\Models\StudentWeeklyReport::RESULT_LABELS;
    $statusLabels = \App\Models\StudentWeeklyReport::STATUS_LABELS;
    $attendanceLabels = ['present' => 'حاضر', 'absent' => 'غائب', 'late' => 'متأخر'];
    $approvedThisMonth = $weeklyReports->filter(fn ($report) => $report->status === 'approved'
        && $report->week_start->toDateString() >= $monthly['month_start']
        && $report->week_start->toDateString() <= $monthly['month_end'])->count();
@endphp
<div class="page-heading">
    <div>
        <h2>تقرير {{ $student->short_name ?: 'الطالب' }} الشهري</h2>
        <p>{{ $monthNames[$filters['month']] ?? $filters['month'] }} {{ $filters['year'] }} ({{ $monthly['month_start'] }} إلى {{ $monthly['month_end'] }}) @if($monthly['circle_name']) · الحلقة: {{ $monthly['circle_name'] }} @endif @if($monthly['teacher_name']) · المحفّظ: {{ $monthly['teacher_name'] }} @endif</p>
    </div>
    <div class="d-flex gap-2 flex-wrap">
        <a href="{{ route('reports.export', ['format' => 'pdf', 'type' => 'student', 'student_id' => $student->id, 'year' => $filters['year'], 'month' => $filters['month']]) }}" class="btn btn-brand">تصدير PDF</a>
        <a href="{{ route('reports.index', $filters) }}" class="btn btn-outline-brand">عودة إلى التقارير الشهرية</a>
    </div>
</div>

<form class="data-panel mb-4" method="GET" action="{{ route('reports.student', $student) }}">
    <div class="row g-3 align-items-end">
        <div class="col-md-3">
            <label class="form-label" for="year">السنة</label>
            <input type="number" class="form-control" id="year" name="year" min="2000" max="2100" value="{{ $filters['year'] }}">
        </div>
        <div class="col-md-3">
            <label class="form-label" for="month">الشهر</label>
            <select class="form-select" id="month" name="month">
                @foreach($monthNames as $value => $label)
                    <option value="{{ $value }}" @selected($filters['month'] === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-md-2">
            <button class="btn btn-brand w-100" type="submit">عرض</button>
        </div>
    </div>
</form>

{{-- 1) Student summary --}}
<div class="data-panel mb-4">
    <h3 class="h5 mb-3">ملخص الطالب</h3>
    <div class="row g-3">
        <div class="col-md-3"><strong>الحلقة:</strong> {{ $monthly['circle_name'] ?? '—' }}</div>
        <div class="col-md-3"><strong>المحفّظ:</strong> {{ $monthly['teacher_name'] ?? '—' }}</div>
        <div class="col-md-3"><strong>الحضور:</strong> {{ $monthly['attendance_present'] }} يوم</div>
        <div class="col-md-3"><strong>الغياب:</strong> {{ $monthly['attendance_absent'] }} يوم</div>
        <div class="col-md-3"><strong>التأخر:</strong> {{ $monthly['attendance_late'] }} مرة</div>
        <div class="col-md-3"><strong>أيام مسجّلة:</strong> {{ $monthly['scheduled_days'] }}</div>
        <div class="col-md-3"><strong>نسبة الحضور:</strong> {{ $monthly['attendance_rate'] !== null ? number_format($monthly['attendance_rate'], 2).'%' : 'لا توجد سجلات' }}</div>
        <div class="col-md-3"><strong>التقييم:</strong> {{ $evaluations[$monthly['commitment_evaluation']] ?? $monthly['commitment_evaluation'] }}</div>
        <div class="col-md-3"><strong>جلسات التسميع:</strong> {{ $monthly['memorization_sessions'] }}</div>
        <div class="col-md-3"><strong>جلسات المراجعة:</strong> {{ $monthly['revision_sessions'] }}</div>
        <div class="col-md-3"><strong>الصفحات المكتملة:</strong> {{ $monthly['completed_page_count'] }}@if($monthly['completed_pages']) ({{ implode('، ', $monthly['completed_pages']) }})@endif</div>
        <div class="col-md-3"><strong>الهدف الشهري:</strong> {{ $monthly['goal_pages'] !== null ? $monthly['goal_pages'].' صفحة' : 'غير محدد' }}@if($monthly['goal_achievement_percent'] !== null) · {{ number_format($monthly['goal_achievement_percent'], 2).'%' }}@endif</div>
    </div>
</div>

{{-- 2) Quran journey --}}
<div class="data-panel mb-4">
    <h3 class="h5 mb-3">المسيرة القرآنية</h3>
    <div class="row g-3 mb-3">
        <div class="col-md-4"><strong>موضع الحفظ في بداية الشهر:</strong> {{ $positionLabel($monthly['start_position'] ?? null) }}</div>
        <div class="col-md-4"><strong>موضع الحفظ الحالي:</strong> {{ $positionLabel($monthly['end_position'] ?? null) }}</div>
        <div class="col-md-4"><strong>الآيات الجديدة:</strong> {{ $monthly['new_ayahs_count'] }} آيات · <strong>الصفحات المكتملة:</strong> {{ $monthly['completed_page_count'] }}</div>
    </div>

    <h4 class="h6 mt-3">جلسات التسميع (الحفظ الجديد)</h4>
    <div class="table-responsive">
        <table class="table align-middle">
            <thead><tr><th>التاريخ</th><th>السورة</th><th>الآيات</th><th>ملاحظات</th></tr></thead>
            <tbody>
            @forelse ($memorizationSessions as $session)
                <tr>
                    <td>{{ $session->recited_at?->format('Y-m-d') }}</td>
                    <td>{{ $session->surah }}</td>
                    <td>{{ $session->from_ayah }} – {{ $session->to_ayah }}</td>
                    <td>{{ $session->notes ?: '—' }}</td>
                </tr>
            @empty
                <tr><td colspan="4" class="empty-row">لا توجد جلسات تسميع مسجّلة هذا الشهر.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>

    <h4 class="h6 mt-3">جلسات المراجعة</h4>
    <div class="table-responsive">
        <table class="table align-middle">
            <thead><tr><th>التاريخ</th><th>السورة</th><th>الآيات</th><th>ملاحظات</th></tr></thead>
            <tbody>
            @forelse ($revisionSessions as $session)
                <tr>
                    <td>{{ $session->recited_at?->format('Y-m-d') }}</td>
                    <td>{{ $session->surah }}</td>
                    <td>{{ $session->from_ayah }} – {{ $session->to_ayah }}</td>
                    <td>{{ $session->notes ?: '—' }}</td>
                </tr>
            @empty
                <tr><td colspan="4" class="empty-row">لا توجد جلسات مراجعة مسجّلة هذا الشهر.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>

{{-- 3) Attendance log --}}
<div class="data-panel mb-4">
    <h3 class="h5 mb-3">سجل الحضور</h3>
    <p class="text-muted small">إجمالي الحضور: {{ $monthly['attendance_present'] }} · الغياب: {{ $monthly['attendance_absent'] }} · التأخر: {{ $monthly['attendance_late'] }} · الأيام غير المسجّلة لا تُحتسب غيابًا.</p>
    <div class="table-responsive">
        <table class="table align-middle">
            <thead><tr><th>التاريخ</th><th>الحالة</th><th>ملاحظات</th></tr></thead>
            <tbody>
            @forelse ($attendanceLog as $record)
                <tr>
                    <td>{{ $record->session_date instanceof \Carbon\Carbon ? $record->session_date->format('Y-m-d') : $record->session_date }}</td>
                    <td><span class="rt-badge {{ $record->status === 'present' ? 'ok' : ($record->status === 'absent' ? 'no' : 'info') }}">{{ $attendanceLabels[$record->status] ?? $record->status }}</span></td>
                    <td>{{ $record->note ?: '—' }}</td>
                </tr>
            @empty
                <tr><td colspan="3" class="empty-row">لا توجد سجلات حضور هذا الشهر.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>

{{-- 4) Weekly achievement inside the month (Saturday-Friday) --}}
<div class="data-panel mb-4">
    <h3 class="h5 mb-3">الإنجاز الأسبوعي خلال الشهر (السبت–الجمعة)</h3>
    <div class="table-responsive">
        <table class="table align-middle">
            <thead><tr><th>من</th><th>إلى</th><th>الحد الأسبوعي</th><th>الصفحات المنجزة</th><th>آيات جديدة</th><th>نسبة الإنجاز</th><th>النتيجة</th><th>حالة الاعتماد</th></tr></thead>
            <tbody>
            @forelse ($monthly['weekly_breakdown'] ?? [] as $week)
                <tr>
                    <td>{{ $week['week_start'] }}</td>
                    <td>{{ $week['week_end'] }}</td>
                    <td>{{ isset($week['minimum_pages']) && $week['minimum_pages'] !== null ? $week['minimum_pages'].' صفحة' : '—' }}</td>
                    <td>{{ $week['completed_page_count'] }}</td>
                    <td>{{ $week['new_ayahs_count'] }}</td>
                    <td>{{ isset($week['progress_percent']) && $week['progress_percent'] !== null ? number_format($week['progress_percent'], 1).'%' : '—' }}</td>
                    <td>{{ ! empty($week['week_result']) ? ($resultLabels[$week['week_result']] ?? $week['week_result']) : '—' }}</td>
                    <td>{{ ! empty($week['status']) ? ($statusLabels[$week['status']] ?? $week['status']) : '—' }}</td>
                </tr>
            @empty
                <tr><td colspan="8" class="empty-row">لا توجد أسابيع في هذا الشهر.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    @if(! empty($monthly['weekly_result_counts']))
        <p class="mt-2 mb-0"><strong>نتائج الأسابيع:</strong>
            @foreach($monthly['weekly_result_counts'] as $result => $count)
                {{ $resultLabels[$result] ?? $result }}: {{ $count }}@unless($loop->last) ·@endunless
            @endforeach
        </p>
    @endif
</div>

{{-- 5) Teacher evaluation --}}
<div class="data-panel mb-4">
    <h3 class="h5 mb-3">تقييم المحفظ</h3>
    <div class="row g-3">
        <div class="col-md-4"><strong>التقييم:</strong> {{ $evaluations[$monthly['commitment_evaluation']] ?? $monthly['commitment_evaluation'] }}</div>
        <div class="col-md-4"><strong>التقارير المعتمدة هذا الشهر:</strong> {{ $approvedThisMonth }}</div>
        <div class="col-md-4"><strong>حالة اعتماد التقرير:</strong> {{ $approvedThisMonth > 0 ? 'يوجد تقرير معتمد' : 'لا يوجد تقرير معتمد بعد' }}</div>
    </div>
    <p class="mt-3 mb-0"><strong>ملاحظات المحفظ:</strong> {{ $monthly['teacher_notes'] ?: 'لا توجد ملاحظات مسجلة' }}</p>
    <p class="mt-1 mb-0"><strong>توصيات المحفظ:</strong> {{ $monthly['teacher_notes'] ?: 'لا توجد توصيات مسجلة' }}</p>
</div>

<div class="data-panel">
    <h3 class="h5 mb-3">التقارير الأسبوعية المخزّنة</h3>
    <div class="table-responsive">
        <table class="table align-middle">
            <thead>
                <tr><th>الأسبوع</th><th>الحد الأدنى</th><th>المنجز</th><th>نسبة الإنجاز</th><th>المتبقي</th><th>النتيجة</th><th>الحضور / الغياب</th><th>الحالة</th><th>اعتمدها</th><th></th></tr>
            </thead>
            <tbody>
            @forelse ($weeklyReports as $report)
                <tr>
                    <td>{{ $report->week_start->format('Y-m-d') }} إلى {{ $report->week_end->format('Y-m-d') }}</td>
                    <td>{{ $report->minimum_pages > 0 ? $report->minimum_pages.' صفحة' : 'غير محدد' }}</td>
                    <td>{{ $report->completed_page_count }} صفحة</td>
                    <td>{{ number_format($report->progress_percent, 1) }}%</td>
                    <td>{{ $report->remaining_pages }} صفحة</td>
                    <td><span class="rt-badge {{ $report->week_result === 'below_minimum' ? 'no' : 'ok' }}">{{ $report->week_result_label }}</span></td>
                    <td>{{ $report->attendance_present_days }} / {{ $report->attendance_absent_days }}</td>
                    <td><span class="rt-badge {{ $report->status === 'approved' ? 'ok' : ($report->status === 'pending_approval' ? 'info' : '') }}">{{ $report->status_label }}</span></td>
                    <td>{{ $report->approver?->name ?? '—' }}</td>
                    <td class="text-nowrap">@if(auth()->user()->role !== 'student')<a href="{{ route('weekly-reports.show', $report) }}" class="btn btn-sm btn-outline-brand">التفاصيل</a>@endif</td>
                </tr>
            @empty
                <tr><td colspan="10" class="empty-row">لا توجد تقارير أسبوعية مخزّنة لهذا الطالب بعد.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
