@extends('layouts.dashboard')
@section('title', 'أرشيف الطلاب')
@section('content')
<div class="page-heading"><div><h2>أرشيف الطلاب</h2><p>الملفات المؤرشفة لا تسمح بالدخول، وتبقى سجلاتها محفوظة لحين الحذف النهائي.</p></div><a href="{{ route('admin.students.index') }}" class="btn btn-outline-secondary">العودة للطلاب</a></div>
<div id="bulkBar" class="bulk-bar" hidden>
    <span>تم تحديد <strong id="bulkCount">0</strong> طالب (في هذه الصفحة)</span>
    <form method="POST" action="{{ route('admin.students.bulk-restore') }}" id="bulkRestoreForm" style="display:inline">@csrf<div id="bulkRestoreIds"></div><button type="submit" class="btn btn-brand">استعادة المحددين</button></form>
    <form method="POST" action="{{ route('admin.students.bulk-force-delete') }}" id="bulkForceDeleteForm" style="display:inline">@csrf<div id="bulkForceDeleteIds"></div><button type="submit" class="btn btn-outline-danger">حذف نهائي للمحددين</button></form>
    <button type="button" class="btn btn-outline-danger" id="clearSelection">إلغاء التحديد</button>
</div>
<div class="data-panel"><div class="table-responsive"><table class="table align-middle"><thead><tr><th style="width:36px"><input type="checkbox" id="selectAllStudents" aria-label="تحديد كل طلاب هذه الصفحة"></th><th>الطالب</th><th>اسم المستخدم</th><th>تاريخ الأرشفة</th><th></th></tr></thead><tbody>@forelse($students as $student)<tr><td><input type="checkbox" class="archive-check" value="{{ $student->id }}" aria-label="تحديد {{ $student->user->name }}"></td><td>{{ $student->user->name }}</td><td>{{ $student->user->username }}</td><td>{{ $student->deleted_at->format('Y-m-d') }}</td><td class="text-nowrap"><form method="POST" action="{{ route('admin.students.restore', $student->id) }}" class="d-inline">@csrf<button class="btn btn-sm btn-outline-brand">استعادة وتفعيل</button></form> <form method="POST" action="{{ route('admin.students.force-delete', $student->id) }}" class="d-inline" onsubmit="return confirm('حذف {{ $student->user->name }} نهائياً مع حسابه وكل سجلاته؟ لا يمكن التراجع عن هذا الإجراء.')">@csrf @method('DELETE')<button class="btn btn-sm btn-danger">حذف نهائي</button></form></td></tr>@empty<tr><td colspan="5" class="empty-row">الأرشيف فارغ.</td></tr>@endforelse</tbody></table></div>{{ $students->links() }}</div>
<style>
    .bulk-bar { display: flex; gap: .75rem; align-items: center; flex-wrap: wrap; background: #fff; border: 1px solid #dfe7e2; border-radius: 12px; padding: .75rem 1rem; margin-bottom: 1rem; }
    .bulk-bar[hidden] { display: none; }
</style>
<script>
(function () {
    const selectAll = document.getElementById('selectAllStudents');
    const bulkBar = document.getElementById('bulkBar');
    const bulkCount = document.getElementById('bulkCount');
    const checks = () => [...document.querySelectorAll('.archive-check')];
    const selected = () => checks().filter(c => c.checked);

    function refreshBulk() {
        const sel = selected();
        bulkCount.textContent = sel.length;
        bulkBar.hidden = sel.length === 0;
        selectAll.checked = sel.length > 0 && sel.length === checks().length;
        selectAll.indeterminate = sel.length > 0 && sel.length < checks().length;
    }

    function fillIds(holderId) {
        const holder = document.getElementById(holderId);
        holder.innerHTML = '';
        selected().forEach(c => {
            const input = document.createElement('input');
            input.type = 'hidden';
            input.name = 'student_ids[]';
            input.value = c.value;
            holder.appendChild(input);
        });
    }

    selectAll.addEventListener('change', () => { checks().forEach(c => c.checked = selectAll.checked); refreshBulk(); });
    document.addEventListener('change', (e) => { if (e.target.classList.contains('archive-check')) refreshBulk(); });
    document.getElementById('clearSelection').addEventListener('click', () => { checks().forEach(c => c.checked = false); refreshBulk(); });

    document.getElementById('bulkRestoreForm').addEventListener('submit', function (e) {
        if (!selected().length) { e.preventDefault(); return false; }
        fillIds('bulkRestoreIds');
    });

    document.getElementById('bulkForceDeleteForm').addEventListener('submit', function (e) {
        const sel = selected();
        if (!sel.length) { e.preventDefault(); return false; }
        if (!confirm('حذف ' + sel.length + ' طالب نهائياً مع حساباتهم وسجلاتهم؟ لا يمكن التراجع عن هذا الإجراء.')) { e.preventDefault(); return false; }
        fillIds('bulkForceDeleteIds');
    });
})();
</script>
@endsection
