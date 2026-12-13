@extends('layouts.dashboard')

@section('title', 'لوحة الطالب')

@section('content')
<div class="rt-dash">
    <div class="welcome-panel">
        <div>
            <span class="eyebrow">رحلتك في الحفظ</span>
            <h2>مرحبًا، {{ auth()->user()->student?->given_name ?: auth()->user()->name }}</h2>
            <p>ملخص الحلقة والحضور وسجل التسميع الخاص بك.</p>
        </div>
    </div>

    @if ($student)
        <section class="data-panel mb-4">
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-3">
                <div>
                    <h3 class="mb-1">البيانات الشخصية والتعليمية</h3>
                    <p class="text-muted mb-0">{{ $student->birth_date && $student->address && $student->school && $student->grade ? 'يمكنكم مراجعة بيانات الطالب وتعديلها.' : 'يرجى إكمال بيانات الطالب الشخصية والتعليمية.' }}</p>
                </div>
                <a class="btn btn-brand" href="{{ route('student.profile.edit') }}">{{ $student->birth_date && $student->address && $student->school && $student->grade ? 'تعديل البيانات' : 'إكمال البيانات' }}</a>
            </div>
        </section>
        <section class="data-panel mb-4">
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-3">
                <div><h3 class="mb-1">الخطة الأسبوعية</h3><p class="text-muted mb-0">موضع بدايتك وهدفك الأسبوعي وإنجازك وتقاريرك السابقة.</p></div>
                <a class="btn btn-outline-brand" href="{{ route('student.weekly-plan') }}">عرض خطتي الأسبوعية</a>
            </div>
        </section>
        <section class="data-panel mb-4">
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-3">
                <div><h3 class="mb-1">الإشعارات</h3><p class="text-muted mb-0">لديك {{ $student->unread_notifications_count }} إشعار غير مقروء.</p></div>
                <a class="btn btn-outline-brand" href="{{ route('student.notifications.index') }}">عرض الإشعارات</a>
            </div>
        </section>
    @endif

    @if ($student)
        @php($enrollment = $student->activeEnrollment->first())

        {{-- ===== Summary cards ===== --}}
        <div class="row g-3">
            <div class="col-md-4">
                <article class="module-card">
                    <span class="module-icon ic-pine"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 21h18M5 21V8l7-4 7 4v13M9 21v-6h6v6"/></svg></span>
                    <div>
                        <h3>حلقتك</h3>
                        <p class="rt-strong">{{ $enrollment?->circle?->name ?? 'لا توجد حلقة نشطة مسجلة لك' }}</p>
                        @if ($enrollment?->circle)
                            <p>{{ $enrollment->circle->education_stage_label }} · {{ $enrollment->circle->study_days ?: 'أيام التحفيظ غير محددة' }}</p>
                        @endif
                        @if ($enrollment?->circle?->teacher?->user)
                            <p>المحفّظ: {{ $enrollment->circle->teacher->user->name }}</p>
                        @endif
                    </div>
                </article>
            </div>
            <div class="col-md-4">
                <article class="module-card">
                    <span class="module-icon ic-violet"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 6L9 17l-5-5"/></svg></span>
                    <div>
                        <h3>الحضور</h3>
                        <div class="rt-counts">
                            <span class="rt-badge ok">حاضر: {{ $student->present_count }}</span>
                            <span class="rt-badge no">غائب: {{ $student->absent_count }}</span>
                        </div>
                    </div>
                </article>
            </div>
            <div class="col-md-4">
                <article class="module-card">
                    <span class="module-icon ic-amber"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 21v-1a5 5 0 0 0-5-5H9a5 5 0 0 0-5 5v1M12 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8"/></svg></span>
                    <div>
                        <h3>بياناتي</h3>
                        <p>{{ $student->phone ?: 'لا يوجد هاتف مسجل' }}</p>
                        <p>{{ $student->birth_date ? $student->birth_date->age.' سنة' : 'العمر غير مسجل' }}</p>
                        <p>{{ $student->address ?: 'العنوان غير مسجل' }}</p>
                        <p>{{ $student->school ?: 'المدرسة غير مسجلة' }}{{ $student->grade ? ' · '.$student->grade : '' }}</p>
                    </div>
                </article>
            </div>
        </div>

        <section class="data-panel quran-progress-panel">
            <h3>متابعة القرآن الكريم</h3>
            <p class="mb-3"><strong>موضعي الحالي:</strong> {{ $student->current_surah ?: 'غير محدد' }}@if($student->current_ayah) · الآية {{ $student->current_ayah }}@endif</p>
            <div class="d-flex flex-wrap align-items-center gap-2"><strong>الأجزاء التي اختُبرت فيها:</strong>@forelse($student->tested_juz ?? [] as $juz)<span class="quran-juz-chip">الجزء {{ $juz }}</span>@empty<span class="text-muted">لم تُسجّل أجزاء بعد.</span>@endforelse</div>
        </section>

        {{-- ===== Attendance ===== --}}
        <section class="data-panel mt-4">
            <h3>سجل الحضور والغياب</h3>
            <div class="table-responsive">
                <table class="table align-middle">
                    <thead><tr><th>التاريخ</th><th>الحلقة</th><th>الحالة</th></tr></thead>
                    <tbody>
                        @forelse ($student->attendanceRecords->sortByDesc(fn ($record) => $record->session?->session_date)->take(15) as $record)
                            <tr>
                                <td>{{ $record->session?->session_date?->format('Y-m-d') ?? '—' }}</td>
                                <td>{{ $record->session?->circle?->name ?? '—' }}</td>
                                <td><span class="rt-badge {{ $record->status === 'present' ? 'ok' : 'no' }}">{{ $record->status === 'present' ? 'حاضر' : 'غائب' }}</span></td>
                            </tr>
                        @empty
                            <tr><td colspan="3" class="text-center text-muted py-4">لا توجد سجلات بعد.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>

        {{-- ===== Memorization ===== --}}
        <section class="data-panel mt-4">
            <h3>سجل الحفظ والمراجعة</h3>
            <div class="table-responsive">
                <table class="table align-middle">
                    <thead><tr><th>التاريخ</th><th>النوع</th><th>السورة والآيات</th><th>المحفّظ</th><th>ملاحظات</th></tr></thead>
                    <tbody>
                        @forelse ($student->memorizationRecords->sortByDesc('recited_at')->take(10) as $record)
                            <tr>
                                <td>{{ $record->recited_at->format('Y-m-d') }}</td>
                                <td><span class="rt-badge {{ $record->record_type === 'revision' ? 'info' : 'ok' }}">{{ $record->record_type === 'revision' ? 'مراجعة' : 'حفظ' }}</span></td>
                                <td>{{ $record->surah }}، {{ $record->from_ayah }}–{{ $record->to_ayah }}</td>
                                <td>{{ $record->teacher?->user?->name ?? '—' }}</td>
                                <td>{{ $record->notes ?: '—' }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="text-center text-muted py-4">لا توجد سجلات بعد.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>

        {{-- ===== Courses ===== --}}
        <section class="data-panel mt-4">
            <h3>الدورات المسجل بها</h3>
            <div class="table-responsive">
                <table class="table align-middle">
                    <thead><tr><th>الدورة</th><th>تاريخ التسجيل</th><th>الحالة</th></tr></thead>
                    <tbody>
                        @forelse ($student->courseEnrollments as $courseEnrollment)
                            <tr>
                                <td>{{ $courseEnrollment->course->name }}</td>
                                <td>{{ $courseEnrollment->enrolled_at->format('Y-m-d') }}</td>
                                <td><span class="rt-badge {{ $courseEnrollment->status === 'active' ? 'ok' : '' }}">{{ $courseEnrollment->status === 'active' ? 'نشط' : $courseEnrollment->status }}</span></td>
                            </tr>
                        @empty
                            <tr><td colspan="3" class="text-center text-muted py-4">لا توجد دورات مسجل بها.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    @else
        <div class="empty-state">
            <h3>ملف الطالب غير مرتبط بهذا الحساب</h3>
            <p>يرجى التواصل مع إدارة المركز لربط الملف.</p>
        </div>
    @endif
</div>
@endsection
