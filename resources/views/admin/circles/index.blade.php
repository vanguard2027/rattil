@extends('layouts.dashboard')
@section('title', 'الحلقات')
@section('content')
<div class="page-heading"><div><h2>الحلقات</h2><p>إدارة الحلقات وإسناد المحفّظين وتسجيل الطلاب.</p></div><a href="{{ route('admin.circles.create') }}" class="btn btn-brand">إنشاء حلقة</a></div>
<details class="data-panel mb-3" id="circleExportPanel">
    <summary class="fw-bold" style="cursor:pointer">تصدير PDF</summary>
    <form class="row g-3 mt-1 align-items-end" method="GET" action="{{ route('admin.circles.export') }}">
        <div class="col-md-3">
            <span class="form-label d-block">نطاق التصدير</span>
            <label class="form-check form-check-inline"><input class="form-check-input" type="radio" name="scope" value="circle" checked id="exportScopeCircle"><span class="form-check-label">حلقة محددة</span></label>
            <label class="form-check form-check-inline"><input class="form-check-input" type="radio" name="scope" value="center" id="exportScopeCenter"><span class="form-check-label">المركز كاملًا</span></label>
        </div>
        <div class="col-md-3">
            <label class="form-label" for="circleExportCircle">الحلقة</label>
            <select class="form-select" name="circle_id" id="circleExportCircle">
                @foreach($exportCircles as $exportCircle)<option value="{{ $exportCircle->id }}">{{ $exportCircle->name }}</option>@endforeach
            </select>
        </div>
        <div class="col-md-2"><label class="form-label" for="circleExportFrom">من تاريخ</label><input class="form-control" type="date" name="from" id="circleExportFrom"></div>
        <div class="col-md-2"><label class="form-label" for="circleExportTo">إلى تاريخ</label><input class="form-control" type="date" name="to" id="circleExportTo"></div>
        <div class="col-12">
            <span class="form-label d-block">أقسام التصدير</span>
            <div class="d-flex flex-wrap gap-2 mb-2">
                <button class="btn btn-sm btn-outline-secondary" type="button" id="circleExportSelectAll">تحديد الكل</button>
                <button class="btn btn-sm btn-outline-secondary" type="button" id="circleExportClearAll">إلغاء التحديد</button>
            </div>
            @foreach(['circles' => 'بيانات الحلقات', 'teachers' => 'المحفظون', 'students' => 'الطلاب', 'attendance' => 'الحضور والغياب', 'memorization' => 'الحفظ والتسميع', 'weekly' => 'المتابعة الأسبوعية'] as $sectionKey => $sectionLabel)
                <label class="form-check form-check-inline"><input class="form-check-input circle-export-section" type="checkbox" name="sections[]" value="{{ $sectionKey }}" checked><span class="form-check-label">{{ $sectionLabel }}</span></label>
            @endforeach
            <div class="text-danger small mt-1 d-none" id="circleExportSectionsError">اختر قسمًا واحدًا على الأقل للتصدير.</div>
            @error('sections')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
        </div>
        <div class="col-md-2"><button class="btn btn-brand w-100" type="submit">تصدير PDF</button></div>
        <div class="col-12"><small class="text-muted">الفترة اختيارية وتُطبق على الحضور والحفظ والمتابعة الأسبوعية. التصدير PDF فقط.</small></div>
    </form>
</details>
<script>
(function () {
    var circleSelect = document.getElementById('circleExportCircle');
    function syncExportScope() {
        var center = document.getElementById('exportScopeCenter');
        if (circleSelect && center) { circleSelect.disabled = center.checked; }
    }
    document.querySelectorAll('input[name="scope"]').forEach(function (radio) { radio.addEventListener('change', syncExportScope); });
    syncExportScope();

    var sectionBoxes = Array.prototype.slice.call(document.querySelectorAll('.circle-export-section'));
    var sectionsError = document.getElementById('circleExportSectionsError');
    function syncSectionsError() {
        var anyChecked = sectionBoxes.some(function (box) { return box.checked; });
        if (sectionsError) { sectionsError.classList.toggle('d-none', anyChecked); }
        return anyChecked;
    }
    sectionBoxes.forEach(function (box) { box.addEventListener('change', syncSectionsError); });
    var selectAll = document.getElementById('circleExportSelectAll');
    var clearAll = document.getElementById('circleExportClearAll');
    if (selectAll) selectAll.addEventListener('click', function () { sectionBoxes.forEach(function (box) { box.checked = true; }); syncSectionsError(); });
    if (clearAll) clearAll.addEventListener('click', function () { sectionBoxes.forEach(function (box) { box.checked = false; }); syncSectionsError(); });

    var exportForm = document.querySelector('#circleExportPanel form');
    if (exportForm) {
        exportForm.addEventListener('submit', function (event) {
            if (!syncSectionsError()) { event.preventDefault(); }
        });
    }
})();
</script>
<form class="filter-bar circle-filter" method="GET"><input class="form-control" name="q" value="{{ request('q') }}" placeholder="ابحث باسم الحلقة"><select class="form-select" name="stage" aria-label="تصفية حسب المرحلة"><option value="">كل المراحل</option>@foreach(\App\Models\Circle::EDUCATION_STAGES as $value => $label)<option value="{{ $value }}" @selected(request('stage') === $value)>{{ $label }}</option>@endforeach</select><button class="btn btn-outline-brand">تصفية</button></form>
<div class="data-panel"><div class="table-responsive"><table class="table align-middle"><thead><tr><th>الحلقة</th><th>المرحلة</th><th>المحفّظ</th><th>أيام التحفيظ</th><th>عدد الطلاب</th><th>الحالة</th><th></th></tr></thead><tbody>@forelse($circles as $circle)<tr><td><a class="fw-bold text-success" href="{{ route('admin.circles.show', $circle) }}">{{ $circle->name }}</a></td><td>{{ $circle->education_stage_label }}</td><td>{{ $circle->teacher?->user?->name ?? 'غير مسندة' }}</td><td>{{ $circle->study_days ?: '—' }}</td><td>{{ $circle->active_students_count }}</td><td>{{ $circle->is_active ? 'نشطة' : 'متوقفة' }}</td><td class="text-nowrap"><a class="btn btn-sm btn-outline-secondary" href="{{ route('admin.circles.edit', $circle) }}">تعديل</a><form class="d-inline" method="POST" action="{{ route('admin.circles.destroy', $circle) }}" onsubmit="return confirm('حذف الحلقة «{{ $circle->name }}» نهائياً مع سجلاتها وحصصها السابقة؟ لا يمكن التراجع عن هذا الإجراء.')">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger">حذف</button></form></td></tr>@empty<tr><td colspan="7" class="empty-row">لا توجد حلقات بعد.</td></tr>@endforelse</tbody></table></div>{{ $circles->links() }}</div>
@endsection
