@extends('layouts.dashboard')

@section('title', 'تفاصيل الطالب')

@section('content')
<div class="page-heading">
    <div><h2>{{ $student->full_name }}</h2><p>تفاصيل الملف والرسائل المرسلة لحساب الطالب.</p></div>
    <div class="d-flex gap-2"><a class="btn btn-outline-secondary" href="{{ route('admin.students.index') }}">قائمة الطلاب</a><a class="btn btn-brand" href="{{ route('admin.students.edit', $student) }}">تعديل البيانات</a><form method="POST" action="{{ route('admin.students.destroy', $student) }}" onsubmit="return confirm('أرشفة الطالب وإيقاف حسابه؟ ستبقى سجلاته محفوظة ويمكن استعادته من الأرشيف.')">@csrf @method('DELETE')<button class="btn btn-outline-danger">أرشفة الطالب</button></form></div>
</div>

<div class="row g-4">
    <div class="col-lg-6">
        <section class="data-panel h-100">
            <h3>البيانات الإدارية والشخصية</h3>
            <dl class="student-details-grid">
                <dt>الاسم الرباعي</dt><dd>{{ $student->full_name }}</dd>
                <dt>رقم الهوية</dt><dd dir="ltr">{{ $student->national_id ?: 'غير مسجل' }}</dd>
                <dt>اسم المستخدم</dt><dd dir="ltr">{{ $student->user->username }}</dd>
                <dt>حالة الحساب</dt><dd>{{ $student->user->is_active ? 'نشط' : 'موقوف' }}</dd>
                <dt>المرحلة الدراسية</dt><dd>{{ ['primary' => 'ابتدائي', 'intermediate' => 'إعدادي', 'secondary' => 'ثانوي'][$student->education_stage] ?? 'غير محددة' }}</dd>
                <dt>الصف</dt><dd>{{ $student->grade ?: 'غير محدد' }}</dd>
                <dt>المدرسة</dt><dd>{{ $student->school ?: 'غير محددة' }}</dd>
                <dt>تاريخ الميلاد</dt><dd>{{ $student->birth_date?->format('Y-m-d') ?? 'غير مسجل' }}@if($student->birth_date) ({{ $student->birth_date->age }} سنة)@endif</dd>
                <dt>العنوان</dt><dd>{{ $student->address ?: 'غير مسجل' }}</dd>
                <dt>هاتف الطالب</dt><dd>{{ $student->phone ?: 'غير مسجل' }}</dd>
                <dt>هاتف ولي الأمر</dt><dd dir="ltr">{{ $student->guardian_phone ? ($student->guardian_phone_country_code ?? '+970').' '.$student->guardian_phone : 'غير مسجل' }}</dd>
                <dt>الحلقة الحالية</dt><dd>{{ $student->activeEnrollment->first()?->circle?->name ?? 'غير مسجل' }}</dd>
            </dl>
        </section>
    </div>
    <div class="col-lg-6">
        <form class="data-panel form-panel" method="POST" action="{{ route('admin.students.messages.store', $student) }}">
            @csrf
            <h3>إرسال إشعار إلى الطالب</h3>
            <p class="text-muted">سيظهر الإشعار في صفحة الإشعارات داخل حساب الطالب.</p>
            <div class="mb-3"><label class="form-label" for="title">عنوان الإشعار</label><input class="form-control" id="title" name="title" value="{{ old('title') }}" maxlength="160" required></div>
            <div class="mb-3"><label class="form-label" for="body">نص الرسالة</label><textarea class="form-control" id="body" name="body" rows="5" maxlength="5000" required>{{ old('body') }}</textarea></div>
            <button class="btn btn-brand">إرسال الإشعار</button>
        </form>
    </div>
</div>

<section class="data-panel mt-4">
    <h3>سجل الانتقالات</h3>
    <div class="table-responsive">
        <table class="table align-middle">
            <thead><tr><th>التاريخ</th><th>من حلقة</th><th>إلى حلقة</th><th>ملاحظة</th></tr></thead>
            <tbody>
                @forelse($student->transfers as $transfer)
                    <tr>
                        <td>{{ $transfer->transferred_at->format('Y-m-d') }}</td>
                        <td>{{ $transfer->fromCircle?->name ?? 'تسجيل أول' }}</td>
                        <td>{{ $transfer->toCircle?->name ?? '—' }}</td>
                        <td>{{ $transfer->reason ?: '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="empty-row">لا توجد انتقالات مسجلة لهذا الطالب.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</section>

<section class="data-panel mt-4">
    <h3>الإشعارات المرسلة</h3>
    <div class="list-group list-group-flush">
        @forelse($student->messages as $message)
            <article class="list-group-item px-0">
                <div class="d-flex flex-wrap justify-content-between gap-2"><strong>{{ $message->title }}</strong><span class="small text-muted">{{ $message->created_at->format('Y-m-d H:i') }}</span></div>
                <p class="mb-1 mt-2">{{ $message->body }}</p>
                <span class="small text-muted">{{ $message->read_at ? 'قرأه الطالب' : 'لم يُقرأ بعد' }}</span>
            </article>
        @empty
            <p class="text-muted mb-0">لم تُرسل إشعارات لهذا الطالب بعد.</p>
        @endforelse
    </div>
</section>
@endsection

@push('styles')
<style>
    .student-details-grid { display: grid; grid-template-columns: minmax(110px, .7fr) 1.3fr; gap: .75rem 1rem; margin: 1rem 0 0; }
    .student-details-grid dt { color: #68776f; font-weight: 600; }
    .student-details-grid dd { margin: 0; overflow-wrap: anywhere; }
</style>
@endpush
