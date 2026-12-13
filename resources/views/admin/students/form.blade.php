@extends('layouts.dashboard')
@section('title', $editing ? 'تعديل طالب' : 'إضافة طالب')
@section('content')
<div class="page-heading"><div><h2>{{ $editing ? 'تعديل بيانات الطالب' : 'إضافة طالب جديد' }}</h2><p>بيانات الدخول تُنشأ بواسطة إدارة المركز.</p></div><a href="{{ route('admin.students.index') }}" class="btn btn-outline-secondary">رجوع</a></div>
<form class="data-panel form-panel" method="POST" action="{{ $editing ? route('admin.students.update', $student) : route('admin.students.store') }}">@csrf @if($editing) @method('PUT') @endif
<div class="row g-3"><div class="col-md-6 col-lg-3"><label class="form-label" for="first_name">الاسم الأول</label><input class="form-control" id="first_name" name="first_name" value="{{ old('first_name', $student->first_name) }}" maxlength="100"></div><div class="col-md-6 col-lg-3"><label class="form-label" for="father_name">اسم الأب</label><input class="form-control" id="father_name" name="father_name" value="{{ old('father_name', $student->father_name) }}" maxlength="100"></div><div class="col-md-6 col-lg-3"><label class="form-label" for="grandfather_name">اسم الجد</label><input class="form-control" id="grandfather_name" name="grandfather_name" value="{{ old('grandfather_name', $student->grandfather_name) }}" maxlength="100"></div><div class="col-md-6 col-lg-3"><label class="form-label" for="family_name">اسم العائلة</label><input class="form-control" id="family_name" name="family_name" value="{{ old('family_name', $student->family_name) }}" maxlength="100"></div><div class="col-md-6"><label class="form-label" for="national_id">رقم الهوية</label><input class="form-control" id="national_id" name="national_id" dir="ltr" inputmode="numeric" pattern="[0-9]{9}" maxlength="9" value="{{ old('national_id', $student->national_id) }}"></div><div class="col-md-6"><label class="form-label">اسم المستخدم</label><input class="form-control" name="username" value="{{ old('username', $student->user?->username) }}" required minlength="3"></div>
<div class="col-md-6"><label class="form-label">{{ $editing ? 'كلمة مرور جديدة (اختياري)' : 'كلمة المرور' }}</label><input class="form-control" type="password" name="password" {{ $editing ? '' : 'required' }} minlength="4" maxlength="4" pattern="\d{4}" autocomplete="new-password"></div>
<div class="col-md-6"><label class="form-label">تاريخ الميلاد (اختياري)</label><input class="form-control" type="date" name="birth_date" value="{{ old('birth_date', $student->birth_date?->format('Y-m-d')) }}" max="{{ now()->toDateString() }}"></div>
<div class="col-md-6"><label class="form-label">العنوان (اختياري)</label><input class="form-control" name="address" value="{{ old('address', $student->address) }}" maxlength="255"></div>
<div class="col-md-6"><label class="form-label">المدرسة (اختياري)</label><input class="form-control" name="school" value="{{ old('school', $student->school) }}" maxlength="255"></div>
<div class="col-md-6"><label class="form-label">الصف (اختياري)</label><input class="form-control" name="grade" value="{{ old('grade', $student->grade) }}" maxlength="50"></div>
<div class="col-md-6"><label class="form-label">هاتف الطالب (اختياري)</label><input class="form-control" name="phone" value="{{ old('phone', $student->phone) }}"></div><div class="col-md-6 guardian-phone-field"><label class="form-label" for="guardian_phone">هاتف ولي الأمر (اختياري)</label><div class="input-group guardian-phone-group"><input class="form-control" type="tel" inputmode="tel" autocomplete="tel-national" dir="ltr" id="guardian_phone" name="guardian_phone" value="{{ old('guardian_phone', $student->guardian_phone) }}" maxlength="30" placeholder="0591234567"><select class="form-select" dir="ltr" name="guardian_phone_country_code" aria-label="مقدمة رقم ولي الأمر"><option value="+970" @selected(old('guardian_phone_country_code', $student->guardian_phone_country_code ?? '+970') === '+970')>+970</option><option value="+972" @selected(old('guardian_phone_country_code', $student->guardian_phone_country_code ?? '+970') === '+972')>+972</option></select></div><div class="form-text">اكتب رقم ولي الأمر المحلي مع الصفر، مثل 0591234567. نضيف المقدمة تلقائيًا عند فتح واتساب.</div></div>
<div class="col-md-6"><label class="form-label" for="education_stage">المرحلة الدراسية (اختياري)</label><select class="form-select" id="education_stage" name="education_stage"><option value="">غير محددة</option><option value="primary" @selected(old('education_stage', $student->education_stage) === 'primary')>ابتدائي</option><option value="intermediate" @selected(old('education_stage', $student->education_stage) === 'intermediate')>إعدادي</option><option value="secondary" @selected(old('education_stage', $student->education_stage) === 'secondary')>ثانوي</option></select></div>
<div class="col-12"><hr class="my-1"><h3 class="h5 fw-bold mb-0">متابعة القرآن الكريم</h3><p class="text-muted small mb-0">حدّث موضع الطالب، وحدد الأجزاء التي اختُبر فيها.</p></div>
@php($selectedSurah = old('current_surah', preg_replace('/^سورة\s+/u', '', $student->current_surah ?? '')))
@php($selectedAyah = old('current_ayah', $student->current_ayah))
@php($selectedVerseCount = config('quran.surahs')[$selectedSurah] ?? 0)
@php($catalog = app(\App\Services\QuranCatalog::class))
@php($selectedSurahNumber = $selectedSurah ? $catalog->surahNumber((string) $selectedSurah) : null)
@php($initialPage = ($selectedSurahNumber && $selectedAyah && $catalog->isValidAyah($selectedSurahNumber, (int) $selectedAyah)) ? $catalog->pageOf($selectedSurahNumber, (int) $selectedAyah) : null)
<div class="col-md-8"><label class="form-label" for="current_surah">موضعه الحالي في المصحف (السورة)</label><select class="form-select" id="current_surah" name="current_surah"><option value="">اختر السورة</option>@foreach(config('quran.surahs') as $surahName => $verseCount)<option value="{{ $surahName }}" data-surah-number="{{ $loop->iteration }}" data-verse-count="{{ $verseCount }}" @selected($selectedSurah === $surahName)>{{ $loop->iteration }}. {{ $surahName }}</option>@endforeach</select></div>
<div class="col-md-4"><label class="form-label" for="current_ayah">رقم الآية</label><select class="form-select" id="current_ayah" name="current_ayah" data-selected-ayah="{{ $selectedAyah }}" {{ $selectedVerseCount ? '' : 'disabled' }}><option value="">اختر الآية</option>@for($ayah = 1; $ayah <= $selectedVerseCount; $ayah++)<option value="{{ $ayah }}" @selected((string) $selectedAyah === (string) $ayah)>{{ $ayah }}</option>@endfor</select></div>
<div class="col-md-4"><label class="form-label" for="current_page_display">رقم صفحة المصحف (تلقائي)</label><input class="form-control" id="current_page_display" type="text" inputmode="numeric" readonly placeholder="اختر السورة والآية" value="{{ $initialPage ?? '' }}"><div class="form-text">يُشتق تلقائيًا من السورة والآية وفق مصحف المدينة (604 صفحة)، ولا يُخزَّن كموضع مستقل.</div></div>
@php($testedJuz = (array) old('tested_juz', $student->tested_juz ?? []))
<div class="col-12"><fieldset><legend class="form-label mb-2">الأجزاء التي اختُبر فيها</legend><div class="row row-cols-2 row-cols-sm-3 row-cols-md-5 row-cols-lg-6 g-2">@for($juz = 1; $juz <= 30; $juz++)<div class="col"><label class="form-check border rounded-3 px-3 py-2 h-100"><input class="form-check-input ms-2" type="checkbox" name="tested_juz[]" value="{{ $juz }}" @checked(in_array($juz, $testedJuz))><span class="form-check-label">الجزء {{ $juz }}</span></label></div>@endfor</div></fieldset></div>
<div class="col-12"><label class="form-label">ملاحظات</label><textarea class="form-control" name="notes" rows="3">{{ old('notes', $student->notes) }}</textarea></div>
<div class="col-12"><label class="form-check"><input class="form-check-input" type="checkbox" name="is_active" value="1" @checked(old('is_active', $editing ? $student->user?->is_active : true))><span class="form-check-label">الحساب نشط ويمكنه تسجيل الدخول</span></label></div>
</div><div class="form-actions"><button class="btn btn-brand">{{ $editing ? 'حفظ التعديلات' : 'إنشاء الطالب' }}</button></div></form>
@endsection

@push('styles')
<style>
    .guardian-phone-group { direction: ltr; flex-wrap: nowrap; }
    .guardian-phone-group .form-control { min-width: 0; text-align: left; border-radius: .65rem 0 0 .65rem !important; }
    .guardian-phone-group .form-select { flex: 0 0 106px; width: 106px; border-radius: 0 .65rem .65rem 0 !important; text-align: center; text-align-last: center; background-position: right .5rem center; padding-left: .6rem; padding-right: 1.7rem; }
    .guardian-phone-group .form-control:focus, .guardian-phone-group .form-select:focus { z-index: 3; }
</style>
@endpush

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const surahSelect = document.getElementById('current_surah');
    const ayahSelect = document.getElementById('current_ayah');
    const pageInput = document.getElementById('current_page_display');
    const quranPages = @json(config('quran_pages'));
    if (!surahSelect || !ayahSelect) return;

    function updatePage() {
        if (!pageInput) return;
        const selectedOption = surahSelect.options[surahSelect.selectedIndex];
        const surahNumber = Number(selectedOption?.dataset.surahNumber || 0);
        const ayah = Number(ayahSelect.value || 0);
        pageInput.value = '';
        if (!surahNumber || !ayah) return;
        for (const [page, segment] of Object.entries(quranPages)) {
            const [fromSurah, fromAyah, toSurah, toAyah] = segment;
            const afterStart = surahNumber > fromSurah || (surahNumber === fromSurah && ayah >= fromAyah);
            const beforeEnd = surahNumber < toSurah || (surahNumber === toSurah && ayah <= toAyah);
            if (afterStart && beforeEnd) {
                pageInput.value = page;
                return;
            }
        }
    }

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
    updatePage();
    surahSelect.addEventListener('change', function () {
        updateAyahOptions();
        updatePage();
    });
    ayahSelect.addEventListener('change', updatePage);
});
</script>
@endpush
