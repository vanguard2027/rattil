@extends('layouts.dashboard')
@section('title', 'حلقاتي')
@section('content')
<div class="page-heading"><div><h2>حلقاتي</h2><p>الحلقات المسندة إلى حسابك فقط.</p></div><a href="{{ route('attendance.create') }}" class="btn btn-brand">فتح سجل حصة</a></div>
<div class="row g-3">@forelse($circles as $circle)<div class="col-md-6"><a class="module-card text-reset" href="{{ route('teacher.circles.show', $circle) }}"><span class="module-icon ic-pine">⌂</span><div><span class="status-pill status-on">{{ $circle->education_stage_label }}</span><h3 class="mt-2">{{ $circle->name }}</h3><p>{{ $circle->students_count }} طالب · أيام التحفيظ: {{ $circle->study_days ?: 'غير محددة' }}</p></div></a></div>@empty<div class="col-12"><div class="empty-state"><h3>لا توجد حلقات مسندة</h3><p>تواصل مع مدير المركز لإسناد حلقة إلى حسابك.</p></div></div>@endforelse</div>{{ method_exists($circles, 'links') ? $circles->links() : '' }}
@endsection
