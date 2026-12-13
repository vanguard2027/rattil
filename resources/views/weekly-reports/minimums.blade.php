@extends('layouts.dashboard')
@section('title', 'الحد الأدنى الأسبوعي')
@section('content')
<div class="page-heading">
    <div>
        <h2>إعداد الحد الأدنى الأسبوعي لكل طالب</h2>
        <p>يحدد المحفّظ الحد الأدنى من الصفحات الجديدة أسبوعيًا لكل طالب. يحتفظ النظام بالقيمة حتى يغيّرها المحفّظ، ويُحسب موضع البداية والهدف تلقائيًا من آخر تسميع معتمد ومسار الحفظ العكسي.</p>
    </div>
    <a href="{{ route('weekly-reports.index') }}" class="btn btn-outline-secondary">لوحة المتابعة الأسبوعية</a>
</div>

<div class="data-panel">
    <div class="table-responsive">
        <table class="table align-middle">
            <thead><tr><th>الطالب</th><th>الحلقة</th><th>موضع الطالب الحالي (حسب السجلات)</th><th>الحد الأدنى الأسبوعي (صفحات جديدة)</th><th></th></tr></thead>
            <tbody>
            @forelse($students as $student)
                <tr>
                    <td><strong>{{ $student->short_name ?: '—' }}</strong></td>
                    <td>{{ $student->activeEnrollment->first()?->circle?->name ?? '—' }}</td>
                    <td>{{ $student->current_surah ?: 'غير محدد بعد' }}@if($student->current_ayah) · الآية {{ $student->current_ayah }}@endif</td>
                    <td>
                        <form method="POST" action="{{ route('weekly-minimums.update', $student) }}" class="d-flex align-items-center gap-2">
                            @csrf
                            @method('PUT')
                            <input type="number" min="1" max="604" class="form-control" style="width:130px" name="weekly_minimum_pages"
                                   value="{{ old('weekly_minimum_pages') ?? $student->weekly_minimum_pages }}"
                                   placeholder="غير محدد" aria-label="الحد الأدنى الأسبوعي لـ {{ $student->short_name ?: '—' }}">
                            <button class="btn btn-sm btn-brand" type="submit">حفظ</button>
                        </form>
                        <small class="text-muted">اترك الحقل فارغًا ثم احفظ لمسح القيمة.</small>
                    </td>
                    <td class="text-nowrap">
                        <form method="POST" action="{{ route('weekly-reports.generate') }}">
                            @csrf
                            <input type="hidden" name="student_id" value="{{ $student->id }}">
                            <button class="btn btn-sm btn-outline-brand" type="submit">إنشاء تقرير هذا الأسبوع</button>
                        </form>
                    </td>
                </tr>
            @empty
                <tr><td colspan="5" class="empty-row">لا يوجد طلاب ضمن نطاقك حاليًا.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
