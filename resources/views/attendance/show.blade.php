@extends('layouts.dashboard')
@section('title', 'سجل حصة '.$session->session_date->format('Y-m-d'))
@section('content')
<div class="page-heading"><div><span class="eyebrow">{{ $session->status === 'approved' ? 'سجل معتمد' : 'سجل غير معتمد' }}</span><h2>{{ $session->circle?->name ?: 'غير محدد' }}</h2><p>{{ $session->session_date?->format('Y-m-d') ?: '—' }} · {{ $students->count() }} طالب</p></div><a href="{{ route('attendance.index') }}" class="btn btn-outline-secondary">كل السجلات</a></div>
@if($session->status === 'draft')
    <div class="alert alert-info">تظهر الحالات الافتراضية «حاضر» في النموذج فقط. لن تُكتب سجلات الحضور قبل الضغط على اعتماد الحصة.</div>
    <form method="POST" action="{{ route('attendance.approve', $session) }}" class="data-panel">@csrf<div class="table-responsive"><table class="table align-middle"><thead><tr><th>الطالب</th><th>الحالة</th></tr></thead><tbody>@forelse($students as $student)<tr><td>{{ $student->short_name ?: '—' }}</td><td><select class="form-select attendance-select" name="attendance[{{ $student->id }}]" required><option value="" selected>اختر الحالة</option><option value="present">حاضر</option><option value="absent">غائب</option></select></td></tr>@empty<tr><td colspan="2" class="empty-row">لا يوجد طلاب مسجلون في الحلقة بتاريخ هذه الحصة.</td></tr>@endforelse</tbody></table></div>@if($students->isNotEmpty())<div class="form-actions"><button class="btn btn-brand" onclick="return confirm('سيتم اعتماد الحصة وحفظ حالات جميع الطلاب. متابعة؟')">اعتماد الحصة وحفظ الحضور</button></div>@endif</form>
    <form class="mt-3" method="POST" action="{{ route('attendance.destroy', $session) }}">@csrf @method('DELETE')<button class="btn btn-link text-danger">إلغاء سجل الحصة غير المعتمد</button></form>
@else
    <div class="data-panel"><div class="table-responsive"><table class="table align-middle"><thead><tr><th>الطالب</th><th>الحالة الحالية</th><th>الملاحظة</th><th>سجل التصحيحات</th></tr></thead><tbody>@foreach($session->attendanceRecords as $record)<tr><td>{{ $record->student?->short_name ?: '—' }}</td><td>{{ $record->status === 'present' ? 'حاضر' : 'غائب' }}</td><td>{{ $record->note ?: '—' }}</td><td>@forelse($record->adjustments as $adjustment)<div class="small">{{ $adjustment->old_status === 'present' ? 'حاضر' : 'غائب' }} ← {{ $adjustment->new_status === 'present' ? 'حاضر' : 'غائب' }} · {{ $adjustment->reason }} ({{ $adjustment->editor?->name ?? '—' }})</div>@empty—@endforelse</td></tr>@endforeach</tbody></table></div><p class="text-muted small px-3">اعتمدها {{ $session->approver?->name ?: '—' }} في {{ $session->approved_at?->format('Y-m-d H:i') ?: '—' }}.</p></div>
    @if(auth()->user()->role === 'admin')<form method="POST" action="{{ route('attendance.correct', $session) }}" class="data-panel form-panel mt-4">@csrf<h3>تصحيح سجل معتمد</h3><p class="text-muted small">يحفظ النظام الحالة السابقة والجديدة وسبب التعديل وهوية المدير.</p>@foreach($session->attendanceRecords as $record)<div class="correction-row"><label>{{ $record->student?->short_name ?: '—' }}</label><select class="form-select" name="attendance[{{ $record->id }}]"><option value="present" @selected($record->status === 'present')>حاضر</option><option value="absent" @selected($record->status === 'absent')>غائب</option></select></div>@endforeach<label class="form-label mt-3">سبب التصحيح</label><input class="form-control" name="reason" required maxlength="1000"><button class="btn btn-brand mt-3">حفظ التصحيح</button></form>@endif
@endif

@if($session->status === 'approved')
<section id="group-recitation" class="data-panel form-panel mt-4" data-preview-url="{{ route('attendance.group-recitation.preview', $session) }}" data-store-url="{{ route('attendance.group-recitation.store', $session) }}">
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2">
        <div>
            <h3 class="mb-1">تسميع الحاضرين</h3>
            <p class="text-muted small mb-0">افتراضيًا صفحة واحدة لكل حاضر من آخر موضع فعلي في مسار الحفظ العكسي. صفر تعني «لم يسمّع» ويبقى الطالب حاضرًا. الحفظ لكل طالب مستقل، ويمكن إعادة حفظ الفاشل فقط.</p>
        </div>
        <button type="button" id="gr-save-all" class="btn btn-brand">حفظ تسميع الحاضرين</button>
    </div>
    <div id="gr-alert" class="alert d-none mt-3 mb-0" role="alert"></div>
    @php
        $positionLabel = function (?array $position): string {
            return $position ? $position['surah'].' آية '.$position['ayah'].' (صفحة '.$position['page'].'، جزء '.$position['juz'].')' : 'غير محدد';
        };
    @endphp
    <div class="table-responsive mt-3" id="recitation-summary">
        <table class="table align-middle mb-0">
            <caption class="caption-top fw-bold text-dark">حالة تسميع الحاضرين في هذا السجل (من سجلات التسميع المعتمدة فقط)</caption>
            <thead><tr><th>الطالب</th><th>موضع الحفظ القديم</th><th>الموضع الذي وصل إليه في التسميع</th><th>حالة التسميع</th></tr></thead>
            <tbody>
            @forelse($recitationSummary as $summaryRow)
                <tr>
                    <td>{{ $summaryRow['student']->short_name ?: '—' }}</td>
                    <td>{{ $positionLabel($summaryRow['old_position']) }}</td>
                    <td>{{ $summaryRow['reached_position'] ? $positionLabel($summaryRow['reached_position']) : '—' }}</td>
                    <td><span class="badge {{ $summaryRow['recited'] ? 'bg-success' : 'bg-warning text-dark' }}">{{ $summaryRow['recited'] ? 'سمّع' : 'لم يسمّع' }}</span></td>
                </tr>
            @empty
                <tr><td colspan="4" class="empty-row">لا يوجد طلاب حاضرون في هذا السجل.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <div class="row g-3 mt-1">
    @foreach($session->attendanceRecords->where('status', 'present') as $record)
        @php
            $student = $record->student;
            $preview = $student ? ($recitationPreviews[$student->id] ?? null) : null;
            $already = ($preview['status'] ?? null) === 'already_recorded';
            $range = $preview['range'] ?? null;
            $rangeLabel = '—';
            if ($range && ! empty($range['from']) && ! empty($range['to'])) {
                $rangeLabel = 'من '.$range['from']['surah'].' آية '.$range['from']['ayah'].' (صفحة '.$range['from']['page'].'، جزء '.$range['from']['juz'].') إلى '.$range['to']['surah'].' آية '.$range['to']['ayah'].' (صفحة '.$range['to']['page'].'، جزء '.$range['to']['juz'].') · '.$range['ayah_count'].' آية';
            } elseif ($already) {
                $rangeLabel = 'تم تسجيل التسميع في هذه الحصة مسبقًا.';
            }
        @endphp
        @if($student)
        <div class="col-12 col-md-6 col-xl-4">
            <div class="card h-100 gr-card border" data-student-id="{{ $student->id }}" data-already="{{ $already ? '1' : '0' }}">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-start gap-2">
                        <strong>{{ $student->short_name ?: '—' }}</strong>
                        <span class="badge gr-badge {{ $already ? 'bg-success' : 'bg-secondary' }}">{{ $already ? 'تم التسميع' : 'جاهز للتسميع' }}</span>
                    </div>
                    <div class="mt-3 d-flex align-items-center gap-2">
                        <span class="text-muted small">الصفحات</span>
                        <button type="button" class="btn btn-outline-secondary btn-sm gr-minus" aria-label="إنقاص صفحة" @disabled($already)>−</button>
                        <input type="number" class="form-control form-control-sm text-center gr-pages" style="width:4.5rem" min="0" max="604" step="1" value="1" aria-label="عدد الصفحات" @disabled($already)>
                        <button type="button" class="btn btn-outline-secondary btn-sm gr-plus" aria-label="زيادة صفحة" @disabled($already)>+</button>
                    </div>
                    <p class="small mt-2 mb-0 gr-range">{{ $rangeLabel }}</p>
                    <details class="mt-2 gr-manual">
                        <summary class="small text-primary">تعديل النطاق يدويًا</summary>
                        <div class="row g-2 mt-1">
                            <div class="col-6">
                                <label class="form-label small mb-1">من سورة</label>
                                <select class="form-select form-select-sm gr-from-surah" @disabled($already)>
                                    @foreach(array_keys(config('quran.surahs')) as $i => $surahName)<option value="{{ $i + 1 }}" @selected(($range['from']['surah_number'] ?? null) === $i + 1)>{{ $surahName }}</option>@endforeach
                                </select>
                            </div>
                            <div class="col-6">
                                <label class="form-label small mb-1">من آية</label>
                                <input type="number" min="1" class="form-control form-control-sm gr-from-ayah" value="{{ $range['from']['ayah'] ?? '' }}" @disabled($already)>
                            </div>
                            <div class="col-6">
                                <label class="form-label small mb-1">إلى سورة</label>
                                <select class="form-select form-select-sm gr-to-surah" @disabled($already)>
                                    @foreach(array_keys(config('quran.surahs')) as $i => $surahName)<option value="{{ $i + 1 }}" @selected(($range['to']['surah_number'] ?? null) === $i + 1)>{{ $surahName }}</option>@endforeach
                                </select>
                            </div>
                            <div class="col-6">
                                <label class="form-label small mb-1">إلى آية</label>
                                <input type="number" min="1" class="form-control form-control-sm gr-to-ayah" value="{{ $range['to']['ayah'] ?? '' }}" @disabled($already)>
                            </div>
                        </div>
                        <p class="text-muted small mb-0 mt-1">تغيير أي حقل يدوي يفعّل النطاق اليدوي، وتغيير عدد الصفحات يلغي التعديل اليدوي.</p>
                    </details>
                    <div class="small mt-2 gr-result" role="status"></div>
                    <button type="button" class="btn btn-outline-primary btn-sm mt-2 gr-retry d-none">إعادة حفظ هذا الطالب</button>
                </div>
            </div>
        </div>
        @else
        <div class="col-12"><div class="alert alert-warning mb-0">سجل حضور حاضر لطالب غير محدد (حُذف الطالب أو انقطع رابطه) — يُعرض السجل ولا يمكن تسميع هذا السجل.</div></div>
        @endif
    @endforeach
    @if($session->attendanceRecords->where('status', 'present')->isEmpty())
        <div class="col-12"><p class="text-muted small mb-0">لا يوجد طلاب حاضرون في هذا السجل.</p></div>
    @endif
    </div>
</section>
@endif
@push('scripts')
<script>
(function () {
    var section = document.getElementById('group-recitation');
    if (!section) return;
    var token = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
    var alertBox = document.getElementById('gr-alert');
    var saveAllBtn = document.getElementById('gr-save-all');
    var cards = Array.prototype.slice.call(section.querySelectorAll('.gr-card'));

    function q(card, sel) { return card.querySelector(sel); }
    function pagesOf(card) {
        var v = parseInt(q(card, '.gr-pages').value, 10);
        if (isNaN(v) || v < 0) v = 0;
        if (v > 604) v = 604;
        return v;
    }
    function manualOf(card) {
        if (card.dataset.manualDirty !== '1') return null;
        return {
            from_surah_number: q(card, '.gr-from-surah').value,
            from_ayah: q(card, '.gr-from-ayah').value,
            to_surah_number: q(card, '.gr-to-surah').value,
            to_ayah: q(card, '.gr-to-ayah').value
        };
    }
    function itemOf(card) {
        var item = { student_id: card.dataset.studentId, pages: pagesOf(card) };
        var manual = manualOf(card);
        if (manual) Object.assign(item, manual);
        return item;
    }
    function rangeLabel(range) {
        if (!range || !range.from || !range.to) return '—';
        return 'من ' + range.from.surah + ' آية ' + range.from.ayah + ' (صفحة ' + range.from.page + '، جزء ' + range.from.juz + ') إلى ' + range.to.surah + ' آية ' + range.to.ayah + ' (صفحة ' + range.to.page + '، جزء ' + range.to.juz + ') · ' + range.ayah_count + ' آية';
    }
    function setBadge(card, status) {
        var badge = q(card, '.gr-badge');
        var map = {
            ready: ['جاهز للتسميع', 'bg-secondary'],
            saved: ['تم التسميع', 'bg-success'],
            already_recorded: ['تم التسميع', 'bg-success'],
            not_recited: ['لم يسمّع', 'bg-warning text-dark'],
            skipped: ['لم يسمّع', 'bg-warning text-dark'],
            failed: ['تعذر الحفظ', 'bg-danger']
        };
        var entry = map[status] || map.ready;
        badge.textContent = entry[0];
        badge.className = 'badge gr-badge ' + entry[1];
    }
    function lockCard(card) {
        card.dataset.already = '1';
        card.querySelectorAll('.gr-pages,.gr-minus,.gr-plus,.gr-from-surah,.gr-from-ayah,.gr-to-surah,.gr-to-ayah').forEach(function (el) { el.disabled = true; });
        q(card, '.gr-retry').classList.add('d-none');
    }
    function applyResult(card, result, fallbackMessage) {
        setBadge(card, result.status || 'ready');
        q(card, '.gr-result').textContent = result.message || fallbackMessage || '';
        if (result.range) {
            q(card, '.gr-range').textContent = rangeLabel(result.range);
            if (result.range.from) {
                q(card, '.gr-from-surah').value = result.range.from.surah_number;
                q(card, '.gr-from-ayah').value = result.range.from.ayah;
            }
            if (result.range.to) {
                q(card, '.gr-to-surah').value = result.range.to.surah_number;
                q(card, '.gr-to-ayah').value = result.range.to.ayah;
            }
        }
        if (result.status === 'saved' || result.status === 'already_recorded') {
            lockCard(card);
        } else if (result.status === 'failed') {
            q(card, '.gr-retry').classList.remove('d-none');
        } else {
            q(card, '.gr-retry').classList.add('d-none');
        }
    }
    function post(url, payload) {
        return fetch(url, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': token },
            body: JSON.stringify(payload)
        }).then(function (resp) {
            return resp.json().catch(function () { return { message: 'تعذر الاتصال بالخادم.' }; }).then(function (data) {
                data.__httpStatus = resp.status;
                return data;
            });
        });
    }
    function refreshPreview(card, immediate) {
        if (card.dataset.already === '1') return;
        var run = function () {
            if (pagesOf(card) === 0 && !manualOf(card)) {
                setBadge(card, 'not_recited');
                q(card, '.gr-range').textContent = 'لم يسمّع — لن يُحفظ له سجل تسميع، ويبقى حاضرًا في سجل اليوم.';
                return;
            }
            setBadge(card, 'ready');
            q(card, '.gr-range').textContent = 'جارٍ حساب النطاق المتوقع…';
            post(section.dataset.previewUrl, { students: [itemOf(card)] }).then(function (data) {
                var result = (data.students || [])[0] || { status: 'failed', message: 'تعذر جلب النطاق المتوقع.' };
                if (result.status === 'failed') {
                    setBadge(card, 'failed');
                    q(card, '.gr-result').textContent = result.message || '';
                } else {
                    applyResult(card, result);
                }
            }).catch(function () {
                q(card, '.gr-range').textContent = 'تعذر جلب النطاق المتوقع.';
            });
        };
        if (immediate) { run(); return; }
        clearTimeout(card.__grTimer);
        card.__grTimer = setTimeout(run, 250);
    }
    function saveCards(list) {
        if (!list.length) return;
        var original = saveAllBtn.textContent;
        saveAllBtn.disabled = true;
        saveAllBtn.textContent = 'جارٍ الحفظ…';
        post(section.dataset.storeUrl, { students: list.map(itemOf) }).then(function (data) {
            (data.students || []).forEach(function (result) {
                var card = cards.filter(function (c) { return c.dataset.studentId === String(result.student_id); })[0];
                if (card) applyResult(card, result, data.message);
            });
            if (data.message) {
                alertBox.textContent = data.message;
                alertBox.className = 'alert mt-3 mb-0 ' + ((data.failed_count || 0) > 0 ? 'alert-warning' : 'alert-success');
            }
        }).catch(function () {
            list.forEach(function (card) {
                setBadge(card, 'failed');
                q(card, '.gr-result').textContent = 'تعذر الاتصال بالخادم. يمكنك إعادة المحاولة.';
                q(card, '.gr-retry').classList.remove('d-none');
            });
        }).finally(function () {
            saveAllBtn.disabled = false;
            saveAllBtn.textContent = original;
        });
    }

    cards.forEach(function (card) {
        q(card, '.gr-minus').addEventListener('click', function () {
            q(card, '.gr-pages').value = Math.max(0, pagesOf(card) - 1);
            card.dataset.manualDirty = '0';
            refreshPreview(card);
        });
        q(card, '.gr-plus').addEventListener('click', function () {
            q(card, '.gr-pages').value = Math.min(604, pagesOf(card) + 1);
            card.dataset.manualDirty = '0';
            refreshPreview(card);
        });
        q(card, '.gr-pages').addEventListener('change', function () {
            q(card, '.gr-pages').value = pagesOf(card);
            card.dataset.manualDirty = '0';
            refreshPreview(card, true);
        });
        ['.gr-from-surah', '.gr-from-ayah', '.gr-to-surah', '.gr-to-ayah'].forEach(function (sel) {
            q(card, sel).addEventListener('change', function () {
                card.dataset.manualDirty = '1';
                refreshPreview(card);
            });
        });
        q(card, '.gr-retry').addEventListener('click', function () { saveCards([card]); });
    });

    if (cards.length) {
        saveAllBtn.addEventListener('click', function () {
            saveCards(cards.filter(function (c) { return c.dataset.already !== '1'; }));
        });
    } else {
        saveAllBtn.disabled = true;
    }
})();
</script>
@endpush
@endsection
