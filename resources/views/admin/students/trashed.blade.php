@extends('layouts.dashboard')
@section('title', 'أرشيف الطلاب')
@section('content')
<div class="page-heading"><div><h2>أرشيف الطلاب</h2><p>الملفات المؤرشفة لا تسمح بالدخول، وتبقى سجلاتها محفوظة.</p></div><a href="{{ route('admin.students.index') }}" class="btn btn-outline-secondary">العودة للطلاب</a></div>
<div class="data-panel"><div class="table-responsive"><table class="table align-middle"><thead><tr><th>الطالب</th><th>اسم المستخدم</th><th>تاريخ الأرشفة</th><th></th></tr></thead><tbody>@forelse($students as $student)<tr><td>{{ $student->user->name }}</td><td>{{ $student->user->username }}</td><td>{{ $student->deleted_at->format('Y-m-d') }}</td><td><form method="POST" action="{{ route('admin.students.restore', $student->id) }}">@csrf<button class="btn btn-sm btn-outline-brand">استعادة وتفعيل</button></form></td></tr>@empty<tr><td colspan="4" class="empty-row">الأرشيف فارغ.</td></tr>@endforelse</tbody></table></div>{{ $students->links() }}</div>
@endsection
