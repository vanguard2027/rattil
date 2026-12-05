@extends('layouts.dashboard')
@section('title', 'الحفظ والمراجعة')
@section('content')
<div class="page-heading"><div><h2>سجل الحفظ والمراجعة</h2><p>سجلات اختيارية تُضاف عند الحاجة لمتابعة تقدّم الطالب.</p></div><a href="{{ route('memorization.create') }}" class="btn btn-brand">إضافة تسميع</a></div>
<div class="data-panel"><div class="table-responsive"><table class="table align-middle"><thead><tr><th>التاريخ</th><th>الطالب</th><th>الحلقة</th><th>النوع</th><th>السورة والآيات</th><th>المقدار</th><th>المحفّظ</th></tr></thead><tbody>@forelse($records as $record)<tr><td>{{ $record->recited_at->format('Y-m-d') }}</td><td>{{ $record->student->user->name }}</td><td>{{ $record->circle?->name ?: '—' }}</td><td>{{ $record->record_type === 'revision' ? 'مراجعة' : 'حفظ' }}</td><td>{{ $record->surah }} · {{ $record->from_ayah }}–{{ $record->to_ayah }}</td><td>{{ $record->amount ?: '—' }}</td><td>{{ $record->teacher->user->name }}</td></tr>@empty<tr><td colspan="7" class="empty-row">لا توجد سجلات بعد.</td></tr>@endforelse</tbody></table></div>{{ $records->links() }}</div>
@endsection
