@extends('layouts.dashboard')
@section('title', 'إضافة سجل تسميع')
@section('content')
<div class="page-heading">
    <div><h2>إضافة سجل تسميع</h2><p>أدخل مقدار الحفظ أو المراجعة الذي تم تسميعه.</p></div>
    <a href="{{ route('memorization.index') }}" class="btn btn-outline-secondary">رجوع</a>
</div>

<form class="data-panel form-panel" method="POST" action="{{ route('memorization.store') }}" data-previous-url="{{ route('memorization.previous') }}">
    @csrf
    <div class="row g-3">
        <div class="col-md-6">
            <label class="form-label" for="student_id">الطالب</label>
            <select class="form-select" id="student_id" name="student_id" required>
                <option value="">اختر الطالب</option>
                @foreach($students as $student)
                    <option value="{{ $student->id }}" @selected((string) old('student_id') === (string) $student->id)>{{ $student->short_name ?: ('طالب #'.$student->id) }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-md-6">
            <label class="form-label" for="circle_id">الحلقة (إن وجدت)</label>
            <select class="form-select" id="circle_id" name="circle_id">
                <option value="">بدون حلقة</option>
                @foreach($circles as $circle)
                    <option value="{{ $circle->id }}" @selected((string) old('circle_id') === (string) $circle->id)>{{ $circle->name }}</option>
                @endforeach
            </select>
        </div>

        @if(auth()->user()->role === 'admin')
            <div class="col-md-6">
                <label class="form-label" for="teacher_id">المحفّظ</label>
                <select class="form-select" id="teacher_id" name="teacher_id" required>
                    <option value="">اختر المحفّظ</option>
                    @foreach($teachers as $teacher)
                        <option value="{{ $teacher->id }}" @selected((string) old('teacher_id') === (string) $teacher->id)>{{ $teacher->user?->name ?? ('محفّظ #'.$teacher->id) }}</option>
                    @endforeach
                </select>
            </div>
        @endif

        <div class="col-md-6">
            <label class="form-label" for="recited_at">تاريخ التسميع</label>
            <input type="date" class="form-control" id="recited_at" name="recited_at" value="{{ old('recited_at', now()->toDateString()) }}" max="{{ now()->toDateString() }}" required>
        </div>
        <div class="col-md-6">
            <label class="form-label" for="record_type">النوع</label>
            <select class="form-select" id="record_type" name="record_type">
                <option value="memorization" @selected(old('record_type', 'memorization') === 'memorization')>حفظ جديد</option>
                <option value="revision" @selected(old('record_type') === 'revision')>مراجعة</option>
            </select>
        </div>
        <div class="col-md-6">
            <label class="form-label" for="surah">السورة</label>
            <select class="form-select" id="surah" name="surah" required>
                <option value="">اختر السورة</option>
                @foreach(config('quran.surahs') as $surahName => $verseCount)
                    <option value="{{ $surahName }}" data-verse-count="{{ $verseCount }}" @selected(old('surah') === $surahName)>{{ $loop->iteration }}. {{ $surahName }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-md-3">
            <label class="form-label" for="from_ayah">من آية</label>
            <input class="form-control" type="number" id="from_ayah" name="from_ayah" min="1" value="{{ old('from_ayah') }}" required>
        </div>
        <div class="col-md-3">
            <label class="form-label" for="to_ayah">إلى آية</label>
            <input class="form-control" type="number" id="to_ayah" name="to_ayah" min="1" value="{{ old('to_ayah') }}" required>
        </div>

        <div class="col-12">
            <section class="data-panel memorization-comparison" id="previous-comparison" aria-live="polite" hidden>
                <h3>مقارنة مع الحفظ السابق</h3>
                <p id="previous-summary" class="mb-2">اختر الطالب والسورة لعرض الحفظ السابق.</p>
                <ul id="previous-ranges" class="memorization-ranges mb-0"></ul>
            </section>
        </div>
        <div class="col-md-6">
            <label class="form-label" for="amount">المقدار (اختياري)</label>
            <input class="form-control" id="amount" name="amount" value="{{ old('amount') }}" placeholder="مثال: نصف صفحة">
        </div>
        <div class="col-12">
            <label class="form-label" for="notes">ملاحظات المحفّظ</label>
            <textarea class="form-control" id="notes" name="notes" rows="3">{{ old('notes') }}</textarea>
        </div>
    </div>
    <div class="form-actions"><button class="btn btn-brand">حفظ السجل</button></div>
</form>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const form = document.querySelector('form[data-previous-url]');
    if (!form) return;

    const student = document.getElementById('student_id');
    const recordType = document.getElementById('record_type');
    const surah = document.getElementById('surah');
    const fromAyah = document.getElementById('from_ayah');
    const toAyah = document.getElementById('to_ayah');
    const panel = document.getElementById('previous-comparison');
    const summary = document.getElementById('previous-summary');
    const list = document.getElementById('previous-ranges');
    let previousRanges = [];

    function updateAyahLimits() {
        const option = surah.options[surah.selectedIndex];
        const count = Number(option?.dataset.verseCount || 0);
        [fromAyah, toAyah].forEach(function (input) {
            input.max = count || 286;
            if (count && Number(input.value) > count) input.value = '';
        });
    }

    function updateComparison() {
        panel.classList.remove('memorization-overlap');
        if (!previousRanges.length) return;

        const from = Number(fromAyah.value);
        const to = Number(toAyah.value);
        if (!from || !to || to < from) {
            const latest = previousRanges[0];
            summary.textContent = `آخر حفظ سابق في السورة: من آية ${latest.from} إلى آية ${latest.to} (${latest.date}).`;
            return;
        }

        const overlaps = previousRanges.filter(function (range) {
            return from <= range.to && to >= range.from;
        });

        if (overlaps.length) {
            summary.textContent = `تنبيه: المقطع من ${from} إلى ${to} يتداخل مع حفظ سابق (${overlaps.map((range) => `${range.from}–${range.to}`).join('، ')}).`;
            panel.classList.add('memorization-overlap');
        } else {
            summary.textContent = `المقطع من ${from} إلى ${to} لا يتداخل مع الحفظ السابق في هذه السورة.`;
            panel.classList.remove('memorization-overlap');
        }
    }

    async function loadPrevious() {
        if (recordType.value !== 'memorization') {
            panel.hidden = true;
            return;
        }

        panel.hidden = false;
        panel.classList.remove('memorization-overlap');
        list.replaceChildren();
        previousRanges = [];

        if (!student.value || !surah.value) {
            summary.textContent = 'اختر الطالب والسورة لعرض الحفظ السابق ومقارنة المقطع.';
            return;
        }

        summary.textContent = 'جارٍ تحميل الحفظ السابق…';
        const url = new URL(form.dataset.previousUrl, window.location.origin);
        url.searchParams.set('student_id', student.value);
        url.searchParams.set('surah', surah.value);

        try {
            const response = await fetch(url, { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' });
            if (!response.ok) throw new Error('تعذر تحميل الحفظ السابق');
            const data = await response.json();
            previousRanges = data.ranges || [];

            if (!previousRanges.length) {
                const position = data.current_position;
                summary.textContent = position?.surah
                    ? `لا توجد سجلات تفصيلية سابقة في هذه السورة. موضع الطالب المسجل حاليًا: ${position.surah}${position.ayah ? `، الآية ${position.ayah}` : ''}.`
                    : 'لا توجد سجلات حفظ سابقة لهذا الطالب في هذه السورة.';
                return;
            }

            previousRanges.forEach(function (range) {
                const item = document.createElement('li');
                item.textContent = `من آية ${range.from} إلى آية ${range.to} · ${range.date}`;
                list.append(item);
            });
            updateComparison();
        } catch (error) {
            summary.textContent = 'تعذر تحميل المقارنة الآن. يمكنك متابعة تسجيل التسميع.';
        }
    }

    student.addEventListener('change', loadPrevious);
    recordType.addEventListener('change', loadPrevious);
    surah.addEventListener('change', function () { updateAyahLimits(); loadPrevious(); });
    fromAyah.addEventListener('input', updateComparison);
    toAyah.addEventListener('input', updateComparison);
    updateAyahLimits();
    loadPrevious();
});
</script>
@endpush
