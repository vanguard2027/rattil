@extends('layouts.dashboard')

@section('title', 'تفاصيل المحفّظ')

@section('content')
<div class="page-heading">
    <div><h2>{{ $teacher->full_name }}</h2><p>تفاصيل ملف المحفّظ.</p></div>
    <div class="d-flex gap-2"><a class="btn btn-outline-secondary" href="{{ route('admin.teachers.index') }}">قائمة المحفّظين</a><a class="btn btn-brand" href="{{ route('admin.teachers.edit', $teacher) }}">تعديل البيانات</a></div>
</div>

<div class="row g-4">
    <div class="col-lg-6">
        <section class="data-panel h-100">
            <h3>البيانات الشخصية</h3>
            <dl class="teacher-details-grid">
                <dt>الاسم الرباعي</dt><dd>{{ $teacher->full_name }}</dd>
                <dt>رقم الهوية</dt><dd dir="ltr">{{ $teacher->national_id ?: 'غير مسجل' }}</dd>
                <dt>تاريخ الميلاد</dt><dd>{{ $teacher->birth_date?->format('Y-m-d') ?? 'غير مسجل' }}@if($teacher->birth_date) ({{ $teacher->birth_date->age }} سنة)@endif</dd>
                <dt>الهاتف</dt><dd>{{ $teacher->phone ?: 'غير مسجل' }}</dd>
                <dt>المؤهل</dt><dd>{{ $teacher->qualification ?: 'غير مسجل' }}</dd>
                <dt>حالة الحساب</dt><dd>{{ $teacher->user->is_active ? 'نشط' : 'موقوف' }}</dd>
            </dl>
        </section>
    </div>
    <div class="col-lg-6">
        <section class="data-panel h-100">
            <h3>الحلقات والملاحظات</h3>
            <dl class="teacher-details-grid">
                <dt>الحلقات</dt><dd>{{ $teacher->circles->pluck('name')->join('، ') ?: 'لا توجد حلقات مسندة' }}</dd>
                <dt>ملاحظات</dt><dd>{{ $teacher->notes ?: '—' }}</dd>
            </dl>
        </section>
    </div>
</div>
@endsection

@push('styles')
<style>
    .teacher-details-grid { display: grid; grid-template-columns: minmax(110px, .7fr) 1.3fr; gap: .75rem 1rem; margin: 1rem 0 0; }
    .teacher-details-grid dt { color: #68776f; font-weight: 600; }
    .teacher-details-grid dd { margin: 0; overflow-wrap: anywhere; }
</style>
@endpush
