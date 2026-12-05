@extends('layouts.dashboard')
@section('title', $circle->name)
@section('content')
<div class="page-heading"><div><span class="eyebrow">{{ $circle->education_stage_label }}</span><h2>{{ $circle->name }}</h2><p>أيام التحفيظ: {{ $circle->study_days ?: 'غير محددة' }}</p></div><a href="{{ route('attendance.create', ['circle_id' => $circle->id]) }}" class="btn btn-brand">فتح سجل حصة</a></div>
<section class="data-panel"><h3>الطلاب المسجلون في الحلقة</h3><div class="table-responsive"><table class="table align-middle"><thead><tr><th>الطالب</th><th>اسم المستخدم</th><th>الهاتف</th><th>منذ</th><th></th></tr></thead><tbody>@forelse($circle->enrollments as $enrollment)<tr><td>{{ $enrollment->student->user->name }}</td><td>{{ $enrollment->student->user->username }}</td><td>{{ $enrollment->student->phone ?: '—' }}</td><td>{{ $enrollment->started_at->format('Y-m-d') }}</td><td><a class="btn btn-sm btn-outline-brand" href="{{ route('teacher.students.show', $enrollment->student) }}">السجل التعليمي</a></td></tr>@empty<tr><td colspan="5" class="empty-row">لا يوجد طلاب حاليًا.</td></tr>@endforelse</tbody></table></div></section>
@endsection
