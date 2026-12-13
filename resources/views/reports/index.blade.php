@extends('layouts.dashboard')
@section('title', 'التقارير الشهرية')
@section('content')
@push('styles')
<style>
    .reports-scroll { max-height: 72vh; overflow: auto; }
    .reports-table thead th { position: sticky; top: 0; background: #fff; z-index: 2; box-shadow: 0 1px 0 #dde6e0; white-space: nowrap; }
    .reports-table td { vertical-align: middle; }
    .reports-progress { height: 6px; border-radius: 3px; background: #e4ece7; overflow: hidden; min-width: 64px; margin-top: 4px; }
    .reports-progress > span { display: block; height: 100%; border-radius: 3px; }
    .reports-filters .form-select, .reports-filters .form-control { height: 40px; }
    .reports-filters .btn { height: 40px; display: inline-flex; align-items: center; justify-content: center; }
    .reports-more-sort summary { cursor: pointer; color: #166a4a; font-weight: 600; width: fit-content; }
    .reports-more-sort summary:hover { text-decoration: underline; }
</style>
@endpush
@php
    $monthNames = [1 => 'يناير', 2 => 'فبراير', 3 => 'مارس', 4 => 'أبريل', 5 => 'مايو', 6 => 'يونيو', 7 => 'يوليو', 8 => 'أغسطس', 9 => 'سبتمبر', 10 => 'أكتوبر', 11 => 'نوفمبر', 12 => 'ديسمبر'];
    $type = $filters['type'] ?? 'all';
    $colspan = 8;
    $sortOptions = [
        '' => 'الافتراضي',
        'name:asc' => 'اسم الطالب (أ–ي)',
        'name:desc' => 'اسم الطالب (ي–أ)',
        'completed_pages:desc' => 'الصفحات المكتملة (الأعلى أولًا)',
        'completed_pages:asc' => 'الصفحات المكتملة (الأقل أولًا)',
        'memorization_sessions:desc' => 'جلسات التسميع (الأكثر أولًا)',
        'memorization_sessions:asc' => 'جلسات التسميع (الأقل أولًا)',
        'attendance_present:desc' => 'أيام الحضور (الأكثر أولًا)',
        'attendance_present:asc' => 'أيام الحضور (الأقل أولًا)',
    ];
@endphp
<div class="page-heading">
    <div>
        <h2>التقارير الشهرية</h2>
        <p>الشهر {{ $monthNames[$filters['month']] ?? $filters['month'] }} {{ $filters['year'] }} ({{ $monthStart->format('Y-m-d') }} إلى {{ $monthEnd->format('Y-m-d') }}) · تُحسب الأرقام من سجلات الحضور والتسميع المعتمدة فقط، والأسابيع من السبت إلى الجمعة، ولا تُحتسب المراجعة ضمن الحفظ الجديد، والأيام غير المسجّلة لا تُحتسب غيابًا.</p>
    </div>
    @if(auth()->user()->role === 'admin')<a class="btn btn-outline-secondary" href="{{ route('admin.reports.index') }}">ملخص حضور بفترة مخصصة</a>@endif
</div>

<form class="data-panel reports-filters mb-4" method="GET" action="{{ route('reports.index') }}">
    <div class="row g-3 align-items-end">
        <div class="col-6 col-md-2">
            <label class="form-label" for="year">السنة</label>
            <select class="form-select" id="year" name="year">
                @foreach($years as $y)
                    <option value="{{ $y }}" @selected($filters['year'] === $y)>{{ $y }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-6 col-md-2">
            <label class="form-label" for="month">الشهر</label>
            <select class="form-select" id="month" name="month">
                @foreach($monthNames as $value => $label)
                    <option value="{{ $value }}" @selected($filters['month'] === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-md-4">
            <label class="form-label" for="student_id">الطالب</label>
            <select class="form-select" id="student_id" name="student_id">
                <option value="">كل الطلاب</option>
                @foreach($filterStudents as $filterStudent)
                    <option value="{{ $filterStudent->id }}" @selected((string) ($filters['student_id'] ?? '') === (string) $filterStudent->id)>{{ $filterStudent->short_name ?: 'طالب #'.$filterStudent->id }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-md-4">
            <label class="form-label" for="circle_id">الحلقة</label>
            <select class="form-select" id="circle_id" name="circle_id">
                <option value="">كل الحلقات</option>
                @foreach($filterCircles as $circle)
                    <option value="{{ $circle->id }}" @selected((string) ($filters['circle_id'] ?? '') === (string) $circle->id)>{{ $circle->name }}</option>
                @endforeach
            </select>
        </div>
    </div>
    <div class="row g-3 align-items-end mt-1">
        <div class="col-md-2">
            <label class="form-label" for="type">نوع التقرير</label>
            <select class="form-select" id="type" name="type">
                <option value="all" @selected($type === 'all')>شامل</option>
                <option value="attendance" @selected($type === 'attendance')>حضور</option>
                <option value="memorization" @selected($type === 'memorization')>تسميع</option>
                <option value="weekly" @selected($type === 'weekly')>أسبوعي (للتصدير)</option>
            </select>
        </div>
        <div class="col-md-3">
            <label class="form-label" for="evaluation">التقييم</label>
            <select class="form-select" id="evaluation" name="evaluation">
                <option value="">كل التقييمات</option>
                @foreach($evaluations as $value => $label)
                    <option value="{{ $value }}" @selected(($filters['evaluation'] ?? null) === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-md-4">
            <label class="form-label" for="search">بحث باسم الطالب</label>
            <input type="search" class="form-control" id="search" name="search" value="{{ $filters['search'] ?? '' }}" placeholder="اكتب اسم الطالب…">
        </div>
        <div class="col-md-3">
            <div class="d-flex gap-2">
                <button class="btn btn-brand flex-grow-1" type="submit">عرض التقرير</button>
                <button class="btn btn-outline-brand flex-grow-1" type="submit" name="format" value="pdf" formaction="{{ route('reports.export') }}">تصدير PDF</button>
            </div>
        </div>
    </div>
    <details class="reports-more-sort mt-3">
        <summary>خيارات إضافية</summary>
        <div class="row g-3 mt-1 align-items-end">
            <div class="col-md-4">
                <label class="form-label" for="sort_direction">ترتيب النتائج</label>
                <select class="form-select" id="sort_direction" name="sort_direction">
                    @foreach($sortOptions as $value => $label)
                        <option value="{{ $value }}" @selected(($filters['sort_direction'] ?? '') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-8">
                <p class="text-muted small mb-0">اختر معيار الفرز واتجاهه من قائمة واحدة. عند اختيار حلقة يُستخدَم محفّظها المرتبط بها تلقائيًا.</p>
            </div>
        </div>
    </details>
</form>

<div class="row g-3 mb-4">
    <div class="col-6 col-lg-2 col-md-4"><div class="data-panel text-center h-100"><div class="text-muted small">عدد الطلاب</div><div class="fs-4 fw-bold">{{ $totals['students_count'] }}</div></div></div>
    <div class="col-6 col-lg-2 col-md-4"><div class="data-panel text-center h-100"><div class="text-muted small">إجمالي أيام الحضور</div><div class="fs-4 fw-bold">{{ $totals['attendance_present'] }}</div></div></div>
    <div class="col-6 col-lg-2 col-md-4"><div class="data-panel text-center h-100"><div class="text-muted small">إجمالي أيام الغياب</div><div class="fs-4 fw-bold">{{ $totals['attendance_absent'] }}</div></div></div>
    <div class="col-6 col-lg-2 col-md-4"><div class="data-panel text-center h-100"><div class="text-muted small">جلسات التسميع</div><div class="fs-4 fw-bold">{{ $totals['memorization_sessions'] }}</div></div></div>
    <div class="col-6 col-lg-2 col-md-4"><div class="data-panel text-center h-100"><div class="text-muted small">الصفحات المكتملة</div><div class="fs-4 fw-bold">{{ $totals['completed_page_count'] }}</div></div></div>
</div>

<div class="data-panel mb-4">
    <h3 class="h5 mb-3">ملخص شهري لكل طالب</h3>
    <div class="table-responsive reports-scroll">
        <table class="table align-middle reports-table">
            <thead>
                <tr>
                    <th>الطالب</th>
                    <th>الحلقة</th>
                    <th class="d-none d-md-table-cell">المحفّظ</th>
                    <th>أيام الدوام المتوقعة / اللقاءات المسجلة</th>
                    <th>الحضور الفعلي</th>
                    <th>الغياب الفعلي</th>
                    <th>ملخص الحفظ والتسميع</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
            @forelse ($rows as $row)
                <tr>
                    <td><a href="{{ route('reports.student', $row['student_id']) }}?year={{ $filters['year'] }}&month={{ $filters['month'] }}"><strong>{{ $row['student_name'] ?: '—' }}</strong></a></td>
                    <td>{{ $row['circle_name'] ?? 'غير محدد' }}</td>
                    <td class="d-none d-md-table-cell">{{ $row['teacher_name'] ?? 'غير محدد' }}</td>
                    <td class="text-nowrap">{{ ($row['circle_expected_days'] ?? null) !== null ? $row['circle_expected_days'].'/'.$row['circle_registered_sessions'] : '—' }}</td>
                    <td>{{ $row['attendance_present'] }}</td>
                    <td>{{ $row['attendance_absent'] }}</td>
                    <td><span class="text-nowrap">تسميع: {{ $row['memorization_sessions'] }}</span> · <span class="text-nowrap">مراجعة: {{ $row['revision_sessions'] }}</span> · <span class="text-nowrap">صفحات مكتملة: {{ $row['completed_page_count'] }}</span></td>
                    <td class="text-nowrap"><a href="{{ route('reports.student', $row['student_id']) }}?year={{ $filters['year'] }}&month={{ $filters['month'] }}" class="btn btn-sm btn-outline-brand">عرض التفاصيل</a></td>
                </tr>
            @empty
                <tr><td colspan="{{ $colspan }}" class="empty-row">لا يوجد طلاب مطابقون للتصفية الحالية في هذا الشهر.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>

@endsection
