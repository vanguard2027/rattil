@extends('layouts.dashboard')
@section('title', 'التقرير الأسبوعي')
@section('content')
<div class="page-heading">
    <div>
        <h2>التقرير الأسبوعي — {{ $report->student?->short_name ?: '—' }}</h2>
        <p>الأسبوع من {{ $report->week_start->format('Y-m-d') }} إلى {{ $report->week_end->format('Y-m-d') }} @if($report->circle) · {{ $report->circle->name }} @endif</p>
    </div>
    <a href="{{ route('weekly-reports.index', ['week_of' => $report->week_start->toDateString()]) }}" class="btn btn-outline-secondary">رجوع للوحة المتابعة</a>
</div>

<div class="row g-3 mb-4">
    <div class="col-md-3"><div class="data-panel h-100"><h3 class="h6 text-muted">الحد الأدنى المطلوب</h3><p class="fs-4 mb-0">{{ $report->minimum_pages }} صفحة</p></div></div>
    <div class="col-md-3"><div class="data-panel h-100"><h3 class="h6 text-muted">الصفحات المنجزة</h3><p class="fs-4 mb-0">{{ $report->completed_page_count }} صفحة</p><small class="text-muted">آيات جديدة: {{ $report->new_ayahs_count }}</small></div></div>
    <div class="col-md-3"><div class="data-panel h-100"><h3 class="h6 text-muted">نسبة الإنجاز</h3><p class="fs-4 mb-0">{{ number_format($report->progress_percent, 1) }}%</p><small class="text-muted">المتبقي: {{ $report->remaining_pages }} صفحة</small></div></div>
    <div class="col-md-3"><div class="data-panel h-100"><h3 class="h6 text-muted">نتيجة الأسبوع</h3><p class="mb-0"><span class="rt-badge {{ $report->week_result === 'below_minimum' ? 'no' : 'ok' }}">{{ $report->week_result_label }}</span></p><small class="text-muted">حالة التقرير: {{ $report->status_label }}</small></div></div>
</div>

<div class="row g-3">
    <div class="col-lg-6">
        <section class="data-panel h-100">
            <h3>موضع البداية والهدف</h3>
            <ul class="list-unstyled mb-0">
                <li class="mb-2"><strong>موضع البداية:</strong> {{ $report->start_surah ? $report->start_surah.': الآية '.$report->start_ayah.' (صفحة '.$report->start_page.'، الجزء '.$report->start_juz.')' : 'لا يوجد — أنجز المسار كاملًا' }}</li>
                <li class="mb-2"><strong>الهدف الأسبوعي (نهاية):</strong> {{ $report->target_surah ? $report->target_surah.': الآية '.$report->target_ayah.' (صفحة '.$report->target_page.'، الجزء '.$report->target_juz.')' : '—' }}</li>
                <li class="mb-2"><strong>صفحات الهدف:</strong> {{ $report->target_page_count }} صفحة جديدة مطلوبة لإكمال الحد الأدنى</li>
                <li><strong>الصفحات المنجزة هذا الأسبوع:</strong>
                    @forelse($report->completed_pages ?? [] as $page)
                        <span class="quran-juz-chip">صفحة {{ $page }}</span>
                    @empty
                        <span class="text-muted">لا شيء بعد — الصفحة لا تُحتسب مكتملة إلا بعد إتمام تسميعها كاملة.</span>
                    @endforelse
                </li>
            </ul>
        </section>
    </div>
    <div class="col-lg-6">
        <section class="data-panel h-100">
            <h3>الحضور وتقييم الالتزام</h3>
            <ul class="list-unstyled mb-0">
                <li class="mb-2"><strong>أيام الدوام / اللقاءات المسجلة:</strong> {{ $expectedDays }}/{{ $registeredSessions }}</li>
                <li class="mb-2"><strong>أيام الحضور:</strong> {{ $report->attendance_present_days }}</li>
                <li class="mb-2"><strong>أيام الغياب:</strong> {{ $report->attendance_absent_days }}</li>
                <li><strong>تقييم الالتزام:</strong> {{ $report->commitment_label }}</li>
            </ul>
            <h4 class="h6 mt-3">الحضور حسب أيام دوام الحلقة</h4>
            @if($weekAttendanceDays)
            <div class="table-responsive">
                <table class="table align-middle mb-0">
                    <thead><tr><th>اليوم</th><th>التاريخ</th><th>الحالة</th></tr></thead>
                    <tbody>
                    @foreach($weekAttendanceDays as $scheduledDay)
                        <tr>
                            <td>{{ $scheduledDay['day_name'] }}</td>
                            <td>{{ $scheduledDay['date']->format('Y-m-d') }}</td>
                            <td>{{ ['present' => 'حاضر', 'absent' => 'غائب', 'late' => 'متأخر'][$scheduledDay['status']] ?? 'لم يُسجّل بعد' }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            @else
            <p class="text-muted small mb-0">لم تُحدد أيام دوام لهذه الحلقة بعد.</p>
            @endif
            @if($report->isApproved())
                <p class="text-muted mt-3 mb-0">اعتمد هذا التقرير @if($report->approver) بواسطة {{ $report->approver->name }} @endif في {{ $report->approved_at?->format('Y-m-d H:i') }}، وهو مجمّد ولا يُعاد حساب أرقامه.</p>
            @endif
        </section>
    </div>
</div>

<section class="data-panel mt-4">
    <h3>سجلات التسميع في هذا الأسبوع</h3>
    <div class="table-responsive">
        <table class="table align-middle">
            <thead><tr><th>التاريخ</th><th>النوع</th><th>السورة والآيات</th><th>مسار الحفظ</th><th>الحالة</th></tr></thead>
            <tbody>
            @forelse($weekRecords as $record)
                <tr>
                    <td>{{ $record->recited_at->format('Y-m-d') }}</td>
                    <td><span class="rt-badge {{ $record->record_type === 'revision' ? 'info' : 'ok' }}">{{ $record->record_type === 'revision' ? 'مراجعة (لا تُحتسب حفظًا جديدًا)' : 'حفظ جديد' }}</span></td>
                    <td>{{ $record->surah }}، {{ $record->from_ayah }}–{{ $record->to_ayah }}</td>
                    <td>
                        @php($catalog = app(\App\Services\QuranCatalog::class))
                        @php($num = $catalog->surahNumber($record->surah))
                        @if($num)
                            صفحة {{ $catalog->pageOf($num, (int) $record->from_ayah) }} – {{ $catalog->pageOf($num, (int) $record->to_ayah) }}، الجزء {{ $catalog->juzOf($num, (int) $record->from_ayah) }}
                        @else — @endif
                    </td>
                    <td>{{ ($record->status ?? 'approved') === 'approved' ? 'معتمد' : $record->status }}</td>
                </tr>
            @empty
                <tr><td colspan="5" class="empty-row">لا توجد سجلات تسميع في هذا الأسبوع.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</section>

<section class="data-panel mt-4">
    <h3>ملاحظات المحفّظ والاعتماد</h3>
    <form method="POST" action="{{ route('weekly-reports.update', $report) }}" class="mb-3">
        @csrf
        @method('PUT')
        <label class="form-label" for="teacher_notes">ملاحظات المحفّظ</label>
        <textarea class="form-control" id="teacher_notes" name="teacher_notes" rows="3" maxlength="5000">{{ old('teacher_notes', $report->teacher_notes) }}</textarea>
        <div class="form-actions"><button class="btn btn-outline-brand" type="submit">حفظ الملاحظات</button></div>
    </form>

    @unless($report->isApproved())
        <div class="d-flex flex-wrap gap-2">
            <form method="POST" action="{{ route('weekly-reports.refresh', $report) }}">
                @csrf
                <button class="btn btn-outline-secondary" type="submit">إعادة حساب التقرير من سجلات التسميع</button>
            </form>
            <form method="POST" action="{{ route('weekly-reports.approve', $report) }}">
                @csrf
                <input type="hidden" name="teacher_notes" value="{{ $report->teacher_notes }}">
                <button class="btn btn-brand" type="submit">اعتماد التقرير</button>
            </form>
        </div>
    @else
        <p class="text-muted mb-0">هذا التقرير معتمد ومجمّد؛ يمكن تعديل الملاحظات فقط دون تغيير الأرقام.</p>
    @endunless
</section>
@endsection
