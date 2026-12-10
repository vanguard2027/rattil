@extends('layouts.dashboard')
@section('title', 'الطلاب')
@section('content')
<div class="page-heading">
    <div><h2>الطلاب</h2><p>إدارة حسابات الطلاب ومتابعة ملفاتهم.</p></div>
    <div class="d-flex gap-2"><a href="{{ route('admin.students.trashed') }}" class="btn btn-outline-secondary">الأرشيف</a><a href="{{ route('admin.students.create') }}" class="btn btn-brand">إضافة طالب</a></div>
</div>
<form class="filter-bar student-filter" method="GET">
    <input class="form-control" type="search" name="q" value="{{ request('q') }}" placeholder="ابحث بالاسم أو اسم المستخدم">
    <select class="form-select" name="stage" aria-label="تصفية حسب المرحلة"><option value="">كل المراحل</option><option value="primary" @selected(request('stage') === 'primary')>ابتدائي</option><option value="intermediate" @selected(request('stage') === 'intermediate')>إعدادي</option><option value="secondary" @selected(request('stage') === 'secondary')>ثانوي</option></select>
    <button class="btn btn-outline-brand">تصفية</button>
</form>
<div class="data-panel students-panel"><div class="table-responsive"><table class="table align-middle students-table">
    <thead><tr><th>الطالب</th><th>المرحلة</th><th>اسم المستخدم</th><th>الحلقة</th><th>الحساب</th><th>الإجراءات</th></tr></thead>
    <tbody>
    @forelse ($students as $student)
        @php($whatsappUrl = $student->guardian_whatsapp_url)
        <tr>
            <td><strong class="student-name">{{ $student->user->name }}</strong></td>
            <td><span class="status-pill {{ $student->education_stage ? 'status-on' : 'status-off' }}">{{ ['primary' => 'ابتدائي', 'intermediate' => 'إعدادي', 'secondary' => 'ثانوي'][$student->education_stage] ?? 'غير محددة' }}</span></td>
            <td><span class="student-username" dir="ltr">{{ $student->user->username }}</span></td>
            <td>{{ $student->activeEnrollment->first()?->circle?->name ?? '—' }}</td>
            <td><span class="status-pill {{ $student->user->is_active ? 'status-on' : 'status-off' }}">{{ $student->user->is_active ? 'نشط' : 'موقوف' }}</span></td>
            <td><div class="student-actions">
                <a class="btn btn-sm btn-outline-brand" href="{{ route('admin.students.show', $student) }}">التفاصيل</a>
                @if($whatsappUrl)<a class="btn btn-sm btn-outline-secondary" href="{{ $whatsappUrl }}" target="_blank" rel="noopener">واتساب</a>@else<button class="btn btn-sm btn-outline-secondary" type="button" disabled title="أضف رقم ولي الأمر أولًا">واتساب</button>@endif
                <form method="POST" action="{{ route('admin.students.destroy', $student) }}" onsubmit="return confirm('أرشفة الطالب وإيقاف حسابه؟ ستبقى سجلاته محفوظة ويمكن استعادته من الأرشيف.')" style="display:inline">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger">أرشفة الطالب</button></form>
            </div></td>
        </tr>
    @empty
        <tr><td colspan="6" class="empty-row">لا توجد ملفات طلاب بعد.</td></tr>
    @endforelse
    </tbody>
</table></div>{{ $students->links() }}</div>
@endsection

@push('styles')
<style>
    .students-panel { padding: 1rem 1.25rem; }
    .students-table { min-width: 850px; }
    .students-table thead th { padding: .85rem .75rem; }
    .students-table tbody td { padding: 1rem .75rem; vertical-align: middle; }
    .students-table tbody tr:hover { background: #f8fbf9; }
    .student-name { color: #183d2e; font-size: .95rem; }
    .student-username { display: inline-block; padding: .25rem .55rem; border-radius: .45rem; background: #f3f6f4; color: #385346; font-size: .82rem; }
    .student-actions { display: flex; align-items: center; gap: .4rem; white-space: nowrap; }
    @media (max-width: 767.98px) { .students-panel { padding: .5rem; } .students-table { min-width: 800px; } }
</style>
@endpush
