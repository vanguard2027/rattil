@extends('layouts.dashboard')
@section('title', 'أرشيف المحفّظين')
@section('content')
<div class="page-heading"><div><h2>أرشيف المحفّظين</h2><p>تبقى السجلات التعليمية السابقة محفوظة بعد أرشفة الملف.</p></div><a href="{{ route('admin.teachers.index') }}" class="btn btn-outline-secondary">العودة للمحفّظين</a></div>
<div class="data-panel"><div class="table-responsive"><table class="table align-middle"><thead><tr><th>المحفّظ</th><th>اسم المستخدم</th><th>تاريخ الأرشفة</th><th></th></tr></thead><tbody>@forelse($teachers as $teacher)<tr><td>{{ $teacher->user->name }}</td><td>{{ $teacher->user->username }}</td><td>{{ $teacher->deleted_at->format('Y-m-d') }}</td><td><form method="POST" action="{{ route('admin.teachers.restore', $teacher->id) }}">@csrf<button class="btn btn-sm btn-outline-brand">استعادة وتفعيل</button></form></td></tr>@empty<tr><td colspan="4" class="empty-row">الأرشيف فارغ.</td></tr>@endforelse</tbody></table></div>{{ $teachers->links() }}</div>
@endsection
