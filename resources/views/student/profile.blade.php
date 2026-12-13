@extends('layouts.dashboard')

@section('title', 'البيانات الشخصية والتعليمية')

@section('content')
<div class="page-heading">
    <div>
        <h2>البيانات الشخصية والتعليمية</h2>
        <p>أدخلوا بيانات الطالب حتى يتمكن المركز من تحديث ملفه.</p>
    </div>
    <a class="btn btn-outline-secondary" href="{{ route('student.dashboard') }}">العودة للوحة الطالب</a>
</div>

<form class="data-panel form-panel" method="POST" action="{{ route('student.profile.update') }}">
    @csrf
    @method('PUT')
    <div class="row g-3">
        <div class="col-md-6 col-lg-3"><label class="form-label" for="first_name">الاسم الأول <span class="text-danger" aria-hidden="true">*</span></label><input class="form-control" id="first_name" name="first_name" value="{{ old('first_name', $student?->first_name) }}" required maxlength="100"></div>
        <div class="col-md-6 col-lg-3"><label class="form-label" for="father_name">اسم الأب <span class="text-danger" aria-hidden="true">*</span></label><input class="form-control" id="father_name" name="father_name" value="{{ old('father_name', $student?->father_name) }}" required maxlength="100"></div>
        <div class="col-md-6 col-lg-3"><label class="form-label" for="grandfather_name">اسم الجد <span class="text-danger" aria-hidden="true">*</span></label><input class="form-control" id="grandfather_name" name="grandfather_name" value="{{ old('grandfather_name', $student?->grandfather_name) }}" required maxlength="100"></div>
        <div class="col-md-6 col-lg-3"><label class="form-label" for="family_name">اسم العائلة <span class="text-danger" aria-hidden="true">*</span></label><input class="form-control" id="family_name" name="family_name" value="{{ old('family_name', $student?->family_name) }}" required maxlength="100"></div>
        <div class="col-md-6"><label class="form-label" for="birth_date">تاريخ الميلاد <span class="text-danger" aria-hidden="true">*</span></label><input class="form-control" type="date" id="birth_date" name="birth_date" value="{{ old('birth_date', $student?->birth_date?->format('Y-m-d')) }}" max="{{ now()->toDateString() }}" required><div class="form-text">سيظهر العمر تلقائيًا حسب تاريخ الميلاد.</div></div>
        <div class="col-12"><label class="form-label" for="address">العنوان <span class="text-danger" aria-hidden="true">*</span></label><input class="form-control" id="address" name="address" value="{{ old('address', $student?->address) }}" maxlength="255" required></div>
        <div class="col-md-6"><label class="form-label" for="school">المدرسة <span class="text-danger" aria-hidden="true">*</span></label><input class="form-control" id="school" name="school" value="{{ old('school', $student?->school) }}" maxlength="255" required></div>
        <div class="col-md-6"><label class="form-label" for="grade">الصف <span class="text-danger" aria-hidden="true">*</span></label><input class="form-control" id="grade" name="grade" value="{{ old('grade', $student?->grade) }}" maxlength="50" placeholder="مثال: الصف الخامس" required></div>
        <div class="col-md-6"><label class="form-label" for="phone">هاتف الطالب (اختياري)</label><input class="form-control" id="phone" name="phone" value="{{ old('phone', $student?->phone) }}" maxlength="30"></div>
        <div class="col-md-6 guardian-phone-field"><label class="form-label" for="guardian_phone">هاتف ولي الأمر <span class="text-danger" aria-hidden="true">*</span></label><div class="input-group guardian-phone-group"><input class="form-control" type="tel" inputmode="tel" autocomplete="tel-national" dir="ltr" id="guardian_phone" name="guardian_phone" value="{{ old('guardian_phone', $student?->guardian_phone) }}" maxlength="30" placeholder="0591234567" required><select class="form-select" dir="ltr" name="guardian_phone_country_code" aria-label="مقدمة رقم ولي الأمر" required><option value="+970" @selected(old('guardian_phone_country_code', $student?->guardian_phone_country_code ?? '+970') === '+970')>+970</option><option value="+972" @selected(old('guardian_phone_country_code', $student?->guardian_phone_country_code ?? '+970') === '+972')>+972</option></select></div><div class="form-text">اكتب رقم ولي الأمر المحلي مع الصفر، مثل 0591234567. نضيف المقدمة تلقائيًا عند فتح واتساب.</div></div>
    </div>
    <div class="form-actions"><button class="btn btn-brand">حفظ البيانات</button></div>
</form>
@endsection

@push('styles')
<style>
    .guardian-phone-group { direction: ltr; flex-wrap: nowrap; }
    .guardian-phone-group .form-control { min-width: 0; text-align: left; border-radius: .65rem 0 0 .65rem !important; }
    .guardian-phone-group .form-select { flex: 0 0 106px; width: 106px; border-radius: 0 .65rem .65rem 0 !important; text-align: center; text-align-last: center; background-position: right .5rem center; padding-left: .6rem; padding-right: 1.7rem; }
    .guardian-phone-group .form-control:focus, .guardian-phone-group .form-select:focus { z-index: 3; }
</style>
@endpush
