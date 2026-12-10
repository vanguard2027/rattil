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
<div id="bulkBar" class="bulk-bar" hidden>
    <span>تم تحديد <strong id="bulkCount">0</strong> طالب (في هذه الصفحة)</span>
    <button type="button" class="btn btn-brand" id="openBulkMessage">إرسال إشعار للمحددين</button>
    <button type="button" class="btn btn-outline-secondary" id="openBulkWhatsapp">واتساب المحددين</button>
    <form method="POST" action="{{ route('admin.students.bulk-archive') }}" id="bulkArchiveForm" style="display:inline">
        @csrf
        <div id="bulkArchiveIds"></div>
        <button type="submit" class="btn btn-outline-danger">أرشفة المحددين</button>
    </form>
    <button type="button" class="btn btn-outline-danger" id="clearSelection">إلغاء التحديد</button>
</div>
<div class="data-panel students-panel"><div class="table-responsive"><table class="table align-middle students-table">
    <thead><tr><th style="width:36px"><input type="checkbox" id="selectAllStudents" aria-label="تحديد كل طلاب هذه الصفحة"></th><th style="width:48px">#</th><th>الطالب</th><th>المرحلة</th><th>اسم المستخدم</th><th>الحلقة</th><th>الحساب</th><th>الإجراءات</th></tr></thead>
    <tbody>
    @forelse ($students as $student)
        @php($whatsappUrl = $student->guardian_whatsapp_url)
        <tr>
            <td><input type="checkbox" class="student-check" value="{{ $student->id }}" data-name="{{ $student->user->name }}" data-whatsapp="{{ $student->guardian_whatsapp_number }}" aria-label="تحديد {{ $student->user->name }}"></td>
            <td>{{ ($students->firstItem() ?? 1) + $loop->index }}</td>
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
        <tr><td colspan="8" class="empty-row">لا توجد ملفات طلاب بعد.</td></tr>
    @endforelse
    </tbody>
    </table></div>{{ $students->links() }}</div>

<dialog id="bulkMessageDialog" class="bulk-dialog">
    <form method="POST" action="{{ route('admin.students.bulk-messages') }}">
        @csrf
        <h3>إرسال إشعار للطلاب المحددين (<span id="msgDialogCount">0</span>)</h3>
        <div id="bulkMessageIds"></div>
        <label>عنوان الإشعار<input class="form-control" name="title" required maxlength="160"></label>
        <label>نص الإشعار<textarea class="form-control" name="body" rows="4" required maxlength="5000"></textarea></label>
        <div class="d-flex gap-2 justify-content-end mt-3">
            <button type="button" class="btn btn-outline-secondary" data-close-dialog>إلغاء</button>
            <button class="btn btn-brand">إرسال الإشعار</button>
        </div>
    </form>
</dialog>

<dialog id="bulkWhatsappDialog" class="bulk-dialog">
    <h3>واتساب لأولياء أمور الطلاب المحددين</h3>
    <p class="text-muted mb-0">الموقع لا يرسل واتساب تلقائياً؛ ستظهر لك محادثة كل ولي أمر لتضغط «إرسال» بنفسك.</p>
    <label>نص الرسالة (اختياري)<textarea id="waMessageText" class="form-control" rows="3" placeholder="اكتب نص الرسالة إن أردت إرفاقه جاهزاً..."></textarea></label>
    <button type="button" class="btn btn-brand" id="buildWaLinks">تجهيز روابط المحادثات</button>
    <div id="waLinksList" class="mt-3"></div>
    <div class="d-flex justify-content-end mt-3"><button type="button" class="btn btn-outline-secondary" data-close-dialog>إغلاق</button></div>
</dialog>

<script>
(function () {
    const selectAll = document.getElementById('selectAllStudents');
    const bulkBar = document.getElementById('bulkBar');
    const bulkCount = document.getElementById('bulkCount');
    const checks = () => [...document.querySelectorAll('.student-check')];
    const selected = () => checks().filter(c => c.checked);

    function refreshBulk() {
        const sel = selected();
        bulkCount.textContent = sel.length;
        bulkBar.hidden = sel.length === 0;
        selectAll.checked = sel.length > 0 && sel.length === checks().length;
        selectAll.indeterminate = sel.length > 0 && sel.length < checks().length;
    }

    selectAll.addEventListener('change', () => { checks().forEach(c => c.checked = selectAll.checked); refreshBulk(); });
    document.addEventListener('change', (e) => { if (e.target.classList.contains('student-check')) refreshBulk(); });
    document.getElementById('clearSelection').addEventListener('click', () => { checks().forEach(c => c.checked = false); refreshBulk(); });

    const msgDialog = document.getElementById('bulkMessageDialog');
    document.getElementById('openBulkMessage').addEventListener('click', () => {
        document.getElementById('msgDialogCount').textContent = selected().length;
        const holder = document.getElementById('bulkMessageIds');
        holder.innerHTML = '';
        selected().forEach(c => {
            const input = document.createElement('input');
            input.type = 'hidden';
            input.name = 'student_ids[]';
            input.value = c.value;
            holder.appendChild(input);
        });
        msgDialog.showModal();
    });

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
                row.textContent = c.dataset.name + ' — لا يوجد رقم ولي أمر';
            }
            list.appendChild(row);
        });
        if (!list.children.length) list.textContent = 'لم يتم تحديد أي طالب.';
    });

    document.getElementById('bulkArchiveForm').addEventListener('submit', function (e) {
        const sel = selected();
        if (!sel.length) { e.preventDefault(); return false; }
        if (!confirm('أرشفة ' + sel.length + ' طالب وإيقاف حساباتهم؟ ستبقى سجلاتهم محفوظة ويمكن استعادتهم من الأرشيف.')) { e.preventDefault(); return false; }
        const holder = document.getElementById('bulkArchiveIds');
        holder.innerHTML = '';
        sel.forEach(c => {
            const input = document.createElement('input');
            input.type = 'hidden';
            input.name = 'student_ids[]';
            input.value = c.value;
            holder.appendChild(input);
        });
    });

    document.querySelectorAll('[data-close-dialog]').forEach(btn => btn.addEventListener('click', () => btn.closest('dialog').close()));
})();
</script>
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
    .bulk-bar { display: flex; gap: .75rem; align-items: center; flex-wrap: wrap; background: #fff; border: 1px solid #dfe7e2; border-radius: 12px; padding: .75rem 1rem; margin-bottom: 1rem; }
    .bulk-bar[hidden] { display: none; }
    .bulk-dialog { border: none; border-radius: 16px; padding: 1.5rem; max-width: 560px; width: 92%; box-shadow: 0 20px 60px rgba(0,0,0,.25); }
    .bulk-dialog label { display: block; margin: .75rem 0; font-weight: 600; }
    .bulk-dialog::backdrop { background: rgba(20,30,25,.45); }
    .wa-link-row { display: flex; justify-content: space-between; align-items: center; gap: 1rem; padding: .5rem 0; border-bottom: 1px solid #eef2f0; }
    @media (max-width: 767.98px) { .students-panel { padding: .5rem; } .students-table { min-width: 800px; } }
</style>
@endpush
