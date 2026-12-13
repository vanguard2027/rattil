@extends('layouts.dashboard')
@section('title', 'المتابعة الأسبوعية')
@section('content')
<div class="page-heading">
    <div>
        <h2>لوحة المتابعة الأسبوعية</h2>
        <p>أسبوع {{ $weekStart->format('Y-m-d') }} إلى {{ $weekEnd->format('Y-m-d') }} · تُحسب الصفحات المنجزة من سجلات التسميع المعتمدة فقط، ولا تُحتسب المراجعة ضمن الحفظ الجديد.</p>
    </div>
    <a href="{{ route('weekly-minimums.index') }}" class="btn btn-outline-brand">إعداد الحد الأدنى لكل طالب</a>
</div>

<form class="data-panel mb-4" method="GET" action="{{ route('weekly-reports.index') }}">
    <div class="row g-3 align-items-end">
        <div class="col-md-4">
            <label class="form-label" for="week_of">أسبوع (اختر أي يوم منه)</label>
            <input type="date" class="form-control" id="week_of" name="week_of" value="{{ $anchor }}">
        </div>
        <div class="col-md-4">
            <label class="form-label" for="circle_id">الحلقة</label>
            <select class="form-select" id="circle_id" name="circle_id">
                <option value="">كل الحلقات</option>
                @foreach($circles as $circle)
                    <option value="{{ $circle->id }}" @selected((string) request('circle_id') === (string) $circle->id)>{{ $circle->name }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-md-3">
            <label class="form-label" for="status">حالة التقرير</label>
            <select class="form-select" id="status" name="status">
                <option value="">الكل</option>
                @foreach($statuses as $value => $label)
                    <option value="{{ $value }}" @selected(request('status') === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-md-1">
            <button class="btn btn-brand w-100" type="submit">عرض</button>
        </div>
    </div>
</form>

<div class="data-panel">
    <div class="table-responsive">
        <table class="table align-middle">
            <thead>
                <tr>
                    <th>الطالب</th><th>الحلقة</th><th>موضع البداية</th><th>الهدف الأسبوعي</th>
                    <th>الحد الأدنى</th><th>المنجز</th><th>نسبة الإنجاز</th><th>المتبقي</th>
                    <th>نتيجة الأسبوع</th><th>الحضور / الغياب</th><th>الالتزام</th><th>الحالة</th><th></th>
                </tr>
            </thead>
            <tbody>
            @forelse ($rows as $row)
                @php($r = $row['report'])
                <tr>
                    <td><strong>{{ $row['student']->short_name ?: '—' }}</strong></td>
                    <td>{{ $row['student']->activeEnrollment->first()?->circle?->name ?? '—' }}</td>
                    <td>{{ $r->start_surah ? $r->start_surah.': '.$r->start_ayah.' (صفحة '.$r->start_page.'، الجزء '.$r->start_juz.')' : 'أنجز المصحف كاملًا' }}</td>
                    <td>{{ $r->target_surah ? $r->target_surah.': '.$r->target_ayah.' (صفحة '.$r->target_page.'، الجزء '.$r->target_juz.') — '.$r->target_page_count.' صفحة' : '—' }}</td>
                    <td>{{ $r->minimum_pages > 0 ? $r->minimum_pages.' صفحة' : 'غير محدد' }}</td>
                    <td>{{ $r->completed_page_count }} صفحة @if($r->completed_pages)<br><small class="text-muted">{{ implode('، ', $r->completed_pages) }}</small>@endif</td>
                    <td>
                        <div class="progress" style="min-width:90px;height:10px" role="progressbar" aria-valuenow="{{ min(100, $r->progress_percent) }}" aria-valuemin="0" aria-valuemax="100">
                            <div class="progress-bar bg-success" style="width: {{ min(100, $r->progress_percent) }}%"></div>
                        </div>
                        <small>{{ number_format($r->progress_percent, 1) }}%</small>
                    </td>
                    <td>{{ $r->remaining_pages }} صفحة</td>
                    <td><span class="rt-badge {{ $r->week_result === 'below_minimum' ? 'no' : 'ok' }}">{{ $r->week_result_label }}</span></td>
                    <td>{{ $r->attendance_present_days }} / {{ $r->attendance_absent_days }}</td>
                    <td>{{ $r->commitment_label }}</td>
                    <td><span class="rt-badge {{ $r->status === 'approved' ? 'ok' : ($r->status === 'pending_approval' ? 'info' : '') }}">{{ $r->status_label }}</span></td>
                    <td class="text-nowrap">
                        @if($row['stored'])
                            <a href="{{ route('weekly-reports.show', $r) }}" class="btn btn-sm btn-outline-brand">التفاصيل</a>
                        @else
                            <form method="POST" action="{{ route('weekly-reports.generate') }}" class="d-inline">
                                @csrf
                                <input type="hidden" name="student_id" value="{{ $row['student']->id }}">
                                <input type="hidden" name="week_of" value="{{ $anchor }}">
                                <button class="btn btn-sm btn-brand" type="submit">إنشاء التقرير</button>
                            </form>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="13" class="empty-row">لا يوجد طلاب مطابقون للتصفية الحالية.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
