@extends('layouts.dashboard')
@section('title', 'المحفّظون')
@section('content')
<div class="page-heading"><div><h2>المحفّظون</h2><p>إدارة حسابات المحفّظين ومعلوماتهم.</p></div><div class="d-flex gap-2"><a href="{{ route('admin.teachers.trashed') }}" class="btn btn-outline-secondary">الأرشيف</a><a href="{{ route('admin.teachers.create') }}" class="btn btn-brand">إضافة محفّظ</a></div></div>
<form class="filter-bar" method="GET"><input class="form-control" name="q" value="{{ request('q') }}" placeholder="ابحث بالاسم أو اسم المستخدم"><button class="btn btn-outline-brand">بحث</button></form>
<div id="bulkBar" class="bulk-bar" hidden>
    <span>تم تحديد <strong id="bulkCount">0</strong> محفّظ (في هذه الصفحة)</span>
    <button type="button" class="btn btn-brand" id="openBulkWhatsapp">واتساب المحفظين المحددين</button>
    <form method="POST" action="{{ route('admin.teachers.bulk-archive') }}" id="bulkArchiveForm" style="display:inline">
        @csrf
        <div id="bulkArchiveIds"></div>
        <button type="submit" class="btn btn-outline-danger">أرشفة المحددين</button>
    </form>
    <button type="button" class="btn btn-outline-danger" id="clearSelection">إلغاء التحديد</button>
</div>
<div class="data-panel"><div class="table-responsive"><table class="table align-middle"><thead><tr><th style="width:36px"><input type="checkbox" id="selectAllTeachers" aria-label="تحديد كل محفظي هذه الصفحة"></th><th>المحفّظ</th><th>الهاتف</th><th>الحلقات</th><th>الحساب</th><th></th></tr></thead><tbody>@forelse($teachers as $teacher)<tr><td><input type="checkbox" class="teacher-check" value="{{ $teacher->id }}" data-name="{{ $teacher->user->name }}" data-whatsapp="{{ $teacher->whatsapp_number }}" aria-label="تحديد {{ $teacher->user->name }}"></td><td><a class="fw-bold text-success" href="{{ route('admin.teachers.show', $teacher) }}">{{ $teacher->full_name }}</a></td><td>{{ $teacher->phone ?: '—' }}</td><td>{{ $teacher->circles->pluck('name')->join('، ') ?: '—' }}</td><td>{{ $teacher->user->is_active ? 'نشط' : 'موقوف' }}</td><td class="text-nowrap"><a class="btn btn-sm btn-outline-secondary" href="{{ route('admin.teachers.edit', $teacher) }}">تعديل</a><form method="POST" action="{{ route('admin.teachers.destroy', $teacher) }}" class="d-inline" onsubmit="return confirm('سيتم إيقاف الحساب وأرشفة الملف. متابعة؟')">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger">إيقاف</button></form></td></tr>@empty<tr><td colspan="6" class="empty-row">لا يوجد محفّظون بعد.</td></tr>@endforelse</tbody></table></div>{{ $teachers->links() }}</div>

<dialog id="bulkWhatsappDialog" class="bulk-dialog">
    <h3>واتساب للمحفظين المحددين</h3>
    <p class="text-muted mb-0">الموقع لا يرسل واتساب تلقائياً؛ ستظهر لك محادثة كل محفّظ لتضغط «إرسال» بنفسك.</p>
    <label>نص الرسالة (اختياري)<textarea id="waMessageText" class="form-control" rows="3" placeholder="اكتب نص الرسالة إن أردت إرفاقه جاهزاً..."></textarea></label>
    <button type="button" class="btn btn-brand" id="buildWaLinks">تجهيز روابط المحادثات</button>
    <div id="waLinksList" class="mt-3"></div>
    <div class="d-flex justify-content-end mt-3"><button type="button" class="btn btn-outline-secondary" data-close-dialog>إغلاق</button></div>
</dialog>

<style>
    .bulk-bar { display: flex; gap: .75rem; align-items: center; flex-wrap: wrap; background: #fff; border: 1px solid #dfe7e2; border-radius: 12px; padding: .75rem 1rem; margin-bottom: 1rem; }
    .bulk-bar[hidden] { display: none; }
    .bulk-dialog { border: none; border-radius: 16px; padding: 1.5rem; max-width: 560px; width: 92%; box-shadow: 0 20px 60px rgba(0,0,0,.25); }
    .bulk-dialog label { display: block; margin: .75rem 0; font-weight: 600; }
    .bulk-dialog::backdrop { background: rgba(20,30,25,.45); }
    .wa-link-row { display: flex; justify-content: space-between; align-items: center; gap: 1rem; padding: .5rem 0; border-bottom: 1px solid #eef2f0; }
</style>

<script>
(function () {
    const selectAll = document.getElementById('selectAllTeachers');
    const bulkBar = document.getElementById('bulkBar');
    const bulkCount = document.getElementById('bulkCount');
    const checks = () => [...document.querySelectorAll('.teacher-check')];
    const selected = () => checks().filter(c => c.checked);

    function refreshBulk() {
        const sel = selected();
        bulkCount.textContent = sel.length;
        bulkBar.hidden = sel.length === 0;
        selectAll.checked = sel.length > 0 && sel.length === checks().length;
        selectAll.indeterminate = sel.length > 0 && sel.length < checks().length;
    }

    selectAll.addEventListener('change', () => { checks().forEach(c => c.checked = selectAll.checked); refreshBulk(); });
    document.addEventListener('change', (e) => { if (e.target.classList.contains('teacher-check')) refreshBulk(); });
    document.getElementById('clearSelection').addEventListener('click', () => { checks().forEach(c => c.checked = false); refreshBulk(); });

    const waDialog = document.getElementById('bulkWhatsappDialog');
    document.getElementById('openBulkWhatsapp').addEventListener('click', () => {
        document.getElementById('waLinksList').innerHTML = '';
        waDialog.showModal();
    });
    document.getElementById('buildWaLinks').addEventListener('click', () => {
        const text = document.getElementById('waMessageText').value.trim();
        const list = document.getElementById('waLinksList');
        list.innerHTML = '';
        selected().forEach(c => {
            const row = document.createElement('div');
            row.className = 'wa-link-row';
            if (c.dataset.whatsapp) {
                const name = document.createElement('span');
                name.textContent = c.dataset.name;
                const a = document.createElement('a');
                a.href = 'https://wa.me/' + c.dataset.whatsapp + (text ? '?text=' + encodeURIComponent(text) : '');
                a.target = '_blank';
                a.rel = 'noopener';
                a.className = 'btn btn-sm btn-outline-brand';
                a.textContent = 'فتح محادثة واتساب';
                row.append(name, a);
            } else {
                row.textContent = c.dataset.name + ' — لا يوجد رقم هاتف صالح';
            }
            list.appendChild(row);
        });
        if (!list.children.length) list.textContent = 'لم يتم تحديد أي محفّظ.';
    });

    document.getElementById('bulkArchiveForm').addEventListener('submit', function (e) {
        const sel = selected();
        if (!sel.length) { e.preventDefault(); return false; }
        if (!confirm('أرشفة ' + sel.length + ' محفّظ وإيقاف حساباتهم؟ ستبقى سجلاتهم محفوظة ويمكن استعادتهم من الأرشيف.')) { e.preventDefault(); return false; }
        const holder = document.getElementById('bulkArchiveIds');
        holder.innerHTML = '';
        sel.forEach(c => {
            const input = document.createElement('input');
            input.type = 'hidden';
            input.name = 'teacher_ids[]';
            input.value = c.value;
            holder.appendChild(input);
        });
    });

    document.querySelectorAll('[data-close-dialog]').forEach(btn => btn.addEventListener('click', () => btn.closest('dialog').close()));
})();
</script>
@endsection
