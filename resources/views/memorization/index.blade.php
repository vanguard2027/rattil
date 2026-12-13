@extends('layouts.dashboard')
@section('title', 'الحفظ والمراجعة')
@section('content')
@php($archived = $archived ?? false)
<div class="page-heading"><div><h2>سجل الحفظ والمراجعة</h2><p>سجلات اختيارية تُضاف عند الحاجة لمتابعة تقدّم الطالب.</p></div><a href="{{ route('memorization.create') }}" class="btn btn-brand">إضافة تسميع</a></div>
<div class="mb-3">
    <a class="btn btn-sm {{ $archived ? 'btn-outline-secondary' : 'btn-brand' }}" href="{{ route('memorization.index') }}">السجلات النشطة</a>
    <a class="btn btn-sm {{ $archived ? 'btn-brand' : 'btn-outline-secondary' }}" href="{{ route('memorization.index', ['archived' => 1]) }}">السجلات المؤرشفة</a>
</div>
<div class="data-panel"><div class="table-responsive"><table class="table align-middle"><thead><tr><th>التاريخ</th><th>الطالب</th><th>الحلقة</th><th>النوع</th><th>السورة والآيات</th><th>المقدار</th><th>المحفّظ</th><th></th></tr></thead><tbody>@forelse($records as $record)<tr><td>{{ $record->recited_at?->format('Y-m-d') ?: '—' }}</td><td>{{ $record->student?->short_name ?: 'غير محدد' }}</td><td>{{ $record->circle?->name ?: 'غير محدد' }}</td><td>{{ $record->record_type === 'revision' ? 'مراجعة' : 'حفظ' }}</td><td>{{ $record->surah }} · {{ $record->from_ayah }}–{{ $record->to_ayah }}</td><td>{{ $record->amount ?: '—' }}</td><td>{{ $record->teacher?->user?->name ?? 'غير محدد' }}</td><td class="text-nowrap">@if($record->id)@if($archived)<form class="d-inline" method="POST" action="{{ route('memorization.restore', $record->id) }}" onsubmit="return confirm('استعادة هذا السجل إلى القائمة النشطة؟')">@csrf<button class="btn btn-sm btn-outline-brand">استعادة</button></form>@else<form class="d-inline" method="POST" action="{{ route('memorization.archive', $record) }}" onsubmit="return confirm('أرشفة سجل التسميع؟ سيُخفى من القائمة النشطة ويمكن استعادته لاحقًا دون حذف بياناته.')">@csrf<button class="btn btn-sm btn-outline-secondary">أرشفة</button></form>@endif@endif</td></tr>@empty<tr><td colspan="8" class="empty-row">{{ $archived ? 'لا توجد سجلات مؤرشفة.' : 'لا توجد سجلات بعد.' }}</td></tr>@endforelse</tbody></table></div>{{ $records->links() }}</div>
@endsection
