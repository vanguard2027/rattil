@extends('layouts.dashboard')
@section('title', $editing ? 'تعديل طالب' : 'إضافة طالب')
@section('content')
<div class="page-heading"><div><h2>{{ $editing ? 'تعديل بيانات الطالب' : 'إضافة طالب جديد' }}</h2><p>بيانات الدخول تُنشأ بواسطة إدارة المركز.</p></div><a href="{{ route('admin.students.index') }}" class="btn btn-outline-secondary">رجوع</a></div>
<form class="data-panel form-panel" method="POST" action="{{ $editing ? route('admin.students.update', $student) : route('admin.students.store') }}">@csrf @if($editing) @method('PUT') @endif
<div class="row g-3"><div class="col-md-6"><label class="form-label">اسم الطالب</label><input class="form-control" name="name" value="{{ old('name', $student->user?->name) }}" required></div><div class="col-md-6"><label class="form-label">اسم المستخدم</label><input class="form-control" name="username" value="{{ old('username', $student->user?->username) }}" required minlength="3"></div>
<div class="col-md-6"><label class="form-label">{{ $editing ? 'كلمة مرور جديدة (اختياري)' : 'كلمة المرور' }}</label><input class="form-control" type="password" name="password" {{ $editing ? '' : 'required' }} minlength="12" autocomplete="new-password"></div><div class="col-md-6"><label class="form-label">تاريخ الميلاد</label><input class="form-control" type="date" name="birth_date" value="{{ old('birth_date', $student->birth_date?->format('Y-m-d')) }}"></div>
<div class="col-md-6"><label class="form-label">هاتف الطالب</label><input class="form-control" name="phone" value="{{ old('phone', $student->phone) }}"></div><div class="col-md-6"><label class="form-label">هاتف ولي الأمر</label><input class="form-control" name="guardian_phone" value="{{ old('guardian_phone', $student->guardian_phone) }}"></div>
<div class="col-md-6"><label class="form-label" for="education_stage">المرحلة الدراسية</label><select class="form-select" id="education_stage" name="education_stage"><option value="">غير محددة</option><option value="primary" @selected(old('education_stage', $student->education_stage) === 'primary')>ابتدائي</option><option value="intermediate" @selected(old('education_stage', $student->education_stage) === 'intermediate')>إعدادي</option><option value="secondary" @selected(old('education_stage', $student->education_stage) === 'secondary')>ثانوي</option></select></div>
<div class="col-12"><hr class="my-1"><h3 class="h5 fw-bold mb-0">متابعة القرآن الكريم</h3><p class="text-muted small mb-0">حدّث موضع الطالب، وحدد الأجزاء التي اختُبر فيها.</p></div>
@php($selectedSurah = old('current_surah', preg_replace('/^سورة\s+/u', '', $student->current_surah ?? '')))
@php($selectedAyah = old('current_ayah', $student->current_ayah))
@php($selectedVerseCount = config('quran.surahs')[$selectedSurah] ?? 0)
<div class="col-md-8"><label class="form-label" for="current_surah">موضعه الحالي في المصحف (السورة)</label><select class="form-select" id="current_surah" name="current_surah"><option value="">اختر السورة</option>@foreach(config('quran.surahs') as $surahName => $verseCount)<option value="{{ $surahName }}" data-verse-count="{{ $verseCount }}" @selected($selectedSurah === $surahName)>{{ $loop->iteration }}. {{ $surahName }}</option>@endforeach</select></div>
<div class="col-md-4"><label class="form-label" for="current_ayah">رقم الآية</label><select class="form-select" id="current_ayah" name="current_ayah" data-selected-ayah="{{ $selectedAyah }}" {{ $selectedVerseCount ? '' : 'disabled' }}><option value="">اختر الآية</option>@for($ayah = 1; $ayah <= $selectedVerseCount; $ayah++)<option value="{{ $ayah }}" @selected((string) $selectedAyah === (string) $ayah)>{{ $ayah }}</option>@endfor</select></div>
@php($testedJuz = (array) old('tested_juz', $student->tested_juz ?? []))
<div class="col-12"><fieldset><legend class="form-label mb-2">الأجزاء التي اختُبر فيها</legend><div class="row row-cols-2 row-cols-sm-3 row-cols-md-5 row-cols-lg-6 g-2">@for($juz = 1; $juz <= 30; $juz++)<div class="col"><label class="form-check border rounded-3 px-3 py-2 h-100"><input class="form-check-input ms-2" type="checkbox" name="tested_juz[]" value="{{ $juz }}" @checked(in_array($juz, $testedJuz))><span class="form-check-label">الجزء {{ $juz }}</span></label></div>@endfor</div></fieldset></div>
<div class="col-12"><label class="form-label">ملاحظات</label><textarea class="form-control" name="notes" rows="3">{{ old('notes', $student->notes) }}</textarea></div>
<div class="col-12"><label class="form-check"><input class="form-check-input" type="checkbox" name="is_active" value="1" @checked(old('is_active', $editing ? $student->user?->is_active : true))><span class="form-check-label">الحساب نشط ويمكنه تسجيل الدخول</span></label></div>
</div><div class="form-actions"><button class="btn btn-brand">{{ $editing ? 'حفظ التعديلات' : 'إنشاء الطالب' }}</button></div></form>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const surahSelect = document.getElementById('current_surah');
    const ayahSelect = document.getElementById('current_ayah');
    if (!surahSelect || !ayahSelect) return;

    function updateAyahOptions(selectedAyah = '') {
        const selectedOption = surahSelect.options[surahSelect.selectedIndex];
        const verseCount = Number(selectedOption?.dataset.verseCount || 0);
        ayahSelect.replaceChildren(new Option('اختر الآية', ''));
        ayahSelect.disabled = verseCount === 0;

        for (let ayah = 1; ayah <= verseCount; ayah++) {
            ayahSelect.add(new Option(ayah, ayah));
        }

        if (selectedAyah && Number(selectedAyah) <= verseCount) {
            ayahSelect.value = String(selectedAyah);
        }
    }

    updateAyahOptions(ayahSelect.dataset.selectedAyah);
    surahSelect.addEventListener('change', function () {
        updateAyahOptions();
    });
});
</script>
@endpush
