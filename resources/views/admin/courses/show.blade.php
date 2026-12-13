@extends('layouts.dashboard')
@section('title', $course->name)
@section('content')
<div class="page-heading">
    <div>
        <span class="eyebrow">{{ ['planned'=>'مخططة','active'=>'قائمة','completed'=>'مكتملة','cancelled'=>'ملغاة'][$course->status] }} · الفئة المستهدفة: {{ $course->education_stage_label }}</span>
        <h2>{{ $course->name }}</h2>
        <p>{{ $course->description ?: 'لا يوجد وصف للدورة.' }}</p>
    </div>
    <div class="d-flex gap-2">
        <a href="{{ route('admin.courses.edit', $course) }}" class="btn btn-brand">تعديل الدورة</a>
        <form method="POST" action="{{ route('admin.courses.destroy', $course) }}" onsubmit="return confirm('حذف الدورة «{{ $course->name }}» نهائياً مع سجلات تسجيلها؟ لا يمكن التراجع عن هذا الإجراء.')">@csrf @method('DELETE')<button class="btn btn-outline-danger">حذف الدورة</button></form>
    </div>
</div>

<div class="row g-3">
    <div class="col-lg-5">
        <form class="data-panel form-panel" method="POST" action="{{ route('admin.courses.enrollments.store', $course) }}" data-bulk-picker>
            @csrf
            <h3>تسجيل طلاب</h3>
            <p class="text-muted small">الفئة المستهدفة: {{ $course->education_stage_label }}</p>
            <div class="bulk-student-picker mt-3">
                <label class="form-label" for="course-student-search">الطلاب</label>
                <input class="form-control mb-2" id="course-student-search" type="search" data-student-search placeholder="ابحث بالاسم أو اسم المستخدم">
                <div class="bulk-student-toolbar">
                    <label class="form-check mb-0"><input class="form-check-input" type="checkbox" data-select-visible><span class="form-check-label">تحديد كل الظاهر</span></label>
                    <span class="small text-muted" data-selected-count>0 محدد</span>
                </div>
                <div class="bulk-student-list">
                    @forelse($students as $student)
                        <label class="bulk-student-option" data-student-option data-search="{{ $student->full_name }} {{ $student->national_id }} {{ $student->user->username }}">
                            <input class="form-check-input" type="checkbox" name="student_ids[]" value="{{ $student->id }}">
                            <span class="bulk-student-info"><strong>{{ $student->short_name }}</strong><small>{{ $student->user->username }} · {{ $student->education_stage ? \App\Models\Circle::EDUCATION_STAGES[$student->education_stage] : 'المرحلة غير محددة' }}</small></span>
                        </label>
                    @empty
                        <p class="text-muted small p-2 mb-0">لا يوجد طلاب متاحون لهذه الدورة.</p>
                    @endforelse
                </div>
            </div>
            <label class="form-label" for="enrolled_at">تاريخ التسجيل</label>
            <input class="form-control mb-3 mt-1" id="enrolled_at" type="date" name="enrolled_at" value="{{ now()->toDateString() }}" required>
            <button class="btn btn-brand">تسجيل</button>
        </form>
    </div>
    <div class="col-lg-7">
        <section class="data-panel">
            <h3>الطلاب المسجلون</h3>
            <div class="table-responsive">
                <table class="table align-middle">
                    <thead><tr><th>الطالب</th><th>تاريخ التسجيل</th><th>الحالة</th><th></th></tr></thead>
                    <tbody>
                        @forelse($course->enrollments as $enrollment)
                            <tr>
                                <td>{{ $enrollment->student?->short_name ?? '—' }}</td>
                                <td>{{ $enrollment->enrolled_at->format('Y-m-d') }}</td>
                                <td><span class="status-pill status-on">نشط</span></td>
                                <td>
                                    <form method="POST" action="{{ route('admin.courses.enrollments.destroy', [$course, $enrollment]) }}" onsubmit="return confirm('إزالة الطالب من الدورة؟')">
                                        @csrf @method('DELETE')
                                        <button class="btn btn-sm btn-outline-danger">إزالة</button>
                                    </form>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="empty-row">لا يوجد طلاب مسجلون في الدورة.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    </div>
</div>
@endsection
