@extends('layouts.dashboard')
@section('title', 'فتح سجل حصة')
@section('content')
<div class="page-heading"><div><h2>فتح سجل حصة</h2><p>سيُنشأ سجل غير معتمد؛ لن تُسجل حالات الحضور قبل خطوة الاعتماد.</p></div><a href="{{ route('attendance.index') }}" class="btn btn-outline-secondary">رجوع</a></div>
<form class="data-panel form-panel narrow-panel" method="POST" action="{{ route('attendance.store') }}">@csrf<div class="mb-3"><label class="form-label">الحلقة</label><select name="circle_id" class="form-select" required><option value="">اختر الحلقة</option>@foreach($circles as $circle)<option value="{{ $circle->id }}" @selected(request('circle_id') == $circle->id)>{{ $circle->name }}</option>@endforeach</select></div><div class="mb-4"><label class="form-label">تاريخ الحصة</label><input class="form-control" type="date" name="session_date" max="{{ now()->toDateString() }}" value="{{ now()->toDateString() }}" required></div><button class="btn btn-brand">فتح السجل</button></form>
@endsection
