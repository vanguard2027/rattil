<!doctype html>
<html lang="ar" dir="rtl">
<head>
<meta charset="utf-8">
<title>التقرير التفصيلي للطالب</title>
<style>
    body { font-family: 'DejaVu Sans', sans-serif; color: #10201a; font-size: 10pt; }
    h1 { font-size: 16pt; margin: 0 0 4pt; text-align: center; }
    h2 { font-size: 12pt; margin: 12pt 0 4pt; color: #166a4a; }
    .center { text-align: center; color: #41554b; margin: 0 0 2pt; }
    table { width: 100%; border-collapse: collapse; margin-top: 4pt; }
    th, td { border: 1px solid #b9c9c0; padding: 4pt 5pt; text-align: right; word-wrap: break-word; }
    th { background: #166a4a; color: #fff; }
    tr:nth-child(even) td { background: #eef4f0; }
    .kv th { width: 28%; background: #e3efe7; color: #10201a; }
</style>
</head>
<body>
@php
    $positionLabel = function (?array $position): string {
        if (! $position || empty($position['surah'])) {
            return '—';
        }
        return $position['surah'].': '.$position['ayah'].' (صفحة '.$position['page'].'، الجزء '.$position['juz'].')';
    };
    $commitmentLabel = $evaluations[$monthly['commitment_evaluation']] ?? $monthly['commitment_evaluation'];
@endphp

<h1>التقرير التفصيلي للطالب</h1>
<p class="center">{{ $centerName }}</p>
<p class="center">الفترة: {{ $period }} · صُدِّر في: {{ $exportedAt }}</p>

<h2>بيانات الطالب</h2>
<table class="kv">
    <tr><th>الطالب</th><td>{{ $student->short_name ?: '—' }}</td></tr>
    <tr><th>الحلقة</th><td>{{ $monthly['circle_name'] ?? '—' }}</td></tr>
    <tr><th>المحفّظ</th><td>{{ $monthly['teacher_name'] ?? '—' }}</td></tr>
</table>

<h2>ملخص الشهر</h2>
<table class="kv">
    <tr><th>أيام الحضور</th><td>{{ $monthly['attendance_present'] }}</td></tr>
    <tr><th>أيام الغياب</th><td>{{ $monthly['attendance_absent'] }}</td></tr>
    <tr><th>مرات التأخر</th><td>{{ $monthly['attendance_late'] }}</td></tr>
    <tr><th>أيام مسجّلة</th><td>{{ $monthly['scheduled_days'] }}</td></tr>
    <tr><th>نسبة الالتزام</th><td>{{ $monthly['attendance_rate'] !== null ? number_format($monthly['attendance_rate'], 2).'%' : 'لا توجد سجلات' }}</td></tr>
    <tr><th>جلسات التسميع</th><td>{{ $monthly['memorization_sessions'] }}</td></tr>
    <tr><th>جلسات المراجعة</th><td>{{ $monthly['revision_sessions'] }}</td></tr>
    <tr><th>الصفحات المكتملة</th><td>{{ $monthly['completed_page_count'] }}@if($monthly['completed_pages']) ({{ implode('، ', $monthly['completed_pages']) }})@endif</td></tr>
    <tr><th>آيات جديدة</th><td>{{ $monthly['new_ayahs_count'] }}</td></tr>
    <tr><th>الهدف الشهري</th><td>{{ $monthly['goal_pages'] !== null ? $monthly['goal_pages'].' صفحة' : 'غير محدد' }}</td></tr>
    <tr><th>نسبة تحقيق الهدف</th><td>{{ $monthly['goal_achievement_percent'] !== null ? number_format($monthly['goal_achievement_percent'], 2).'%' : '—' }}</td></tr>
    <tr><th>التقييم</th><td>{{ $commitmentLabel }}</td></tr>
</table>

<h2>المسيرة القرآنية</h2>
<table class="kv">
    <tr><th>موضع بداية الشهر</th><td>{{ $positionLabel($monthly['start_position'] ?? null) }}</td></tr>
    <tr><th>موضع الحفظ الحالي</th><td>{{ $positionLabel($monthly['end_position'] ?? null) }}</td></tr>
</table>

<h2>الإنجاز الأسبوعي خلال الشهر (السبت–الجمعة)</h2>
<table>
    <thead>
        <tr><th>من</th><th>إلى</th><th>الحد الأدنى (صفحة)</th><th>المنجز (صفحة)</th><th>نسبة الإنجاز %</th><th>النتيجة</th><th>حالة الاعتماد</th></tr>
    </thead>
    <tbody>
        @forelse($monthly['weekly_breakdown'] ?? [] as $week)
            <tr>
                <td>{{ $week['week_start'] }}</td>
                <td>{{ $week['week_end'] }}</td>
                <td>{{ $week['minimum_pages'] ?? '—' }}</td>
                <td>{{ $week['completed_page_count'] }}</td>
                <td>{{ $week['progress_percent'] !== null ? number_format($week['progress_percent'], 1).'%' : '—' }}</td>
                <td>{{ $week['week_result'] ? ($results[$week['week_result']] ?? $week['week_result']) : '—' }}</td>
                <td>{{ $week['status'] ? ($statuses[$week['status']] ?? $week['status']) : '—' }}</td>
            </tr>
        @empty
            <tr><td colspan="7">لا توجد أسابيع في هذا الشهر.</td></tr>
        @endforelse
    </tbody>
</table>

<h2>تقييم المحفظ</h2>
<table class="kv">
    <tr><th>التقييم</th><td>{{ $commitmentLabel }}</td></tr>
    <tr><th>ملاحظات المحفظ</th><td>{{ $monthly['teacher_notes'] ?: 'لا توجد ملاحظات مسجلة' }}</td></tr>
    <tr><th>التقارير الأسبوعية المعتمدة هذا الشهر</th><td>{{ $weeklyReports->filter(fn ($report) => $report->status === 'approved' && $report->week_start->toDateString() >= $monthly['month_start'] && $report->week_start->toDateString() <= $monthly['month_end'])->count() }}</td></tr>
</table>

</body>
</html>
