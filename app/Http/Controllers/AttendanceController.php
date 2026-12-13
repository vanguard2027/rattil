<?php

namespace App\Http\Controllers;

use App\Models\AttendanceAdjustment;
use App\Models\AttendanceRecord;
use App\Models\Circle;
use App\Models\ClassSession;
use App\Models\Student;
use App\Services\GroupRecitationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class AttendanceController extends Controller
{
    public function index(Request $request): View
    {
        $archived = $request->boolean('archived');
        $sessions = ClassSession::with('circle.teacher.user', 'approver')
            ->when($archived, fn ($query) => $query->onlyTrashed())
            ->when($request->user()->role === 'teacher', fn ($query) => $query->whereHas('circle', fn ($circles) => $circles->where('teacher_id', $request->user()->teacher?->id)))
            ->orderByDesc('updated_at')->orderByDesc('created_at')->orderByDesc('id')
            ->paginate(20)->withQueryString();
        $circles = Circle::where('is_active', true)->when($request->user()->role === 'teacher', fn ($query) => $query->where('teacher_id', $request->user()->teacher?->id))->orderedByEducationStage()->get();
        return view('attendance.index', compact('sessions', 'circles', 'archived'));
    }

    public function create(Request $request): View
    {
        $circles = Circle::where('is_active', true)->when($request->user()->role === 'teacher', fn ($query) => $query->where('teacher_id', $request->user()->teacher?->id))->orderedByEducationStage()->get();
        return view('attendance.create', compact('circles'));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate(['circle_id' => ['required', 'exists:circles,id'], 'session_date' => ['required', 'date', 'before_or_equal:today']]);
        $circle = Circle::findOrFail($data['circle_id']);
        $this->authorizeCircle($request, $circle);
        if (! $circle->is_active) throw ValidationException::withMessages(['circle_id' => 'الحلقة غير نشطة.']);
        if (ClassSession::onlyTrashed()->where('circle_id', $circle->id)->whereDate('session_date', $data['session_date'])->exists()) {
            throw ValidationException::withMessages(['session_date' => 'يوجد سجل حصة مؤرشف لهذا التاريخ. استعده من تبويب السجلات المؤرشفة أولًا.']);
        }
        $session = ClassSession::firstOrCreate(['circle_id' => $circle->id, 'session_date' => $data['session_date']], ['status' => 'draft']);
        if (! $session->wasRecentlyCreated) throw ValidationException::withMessages(['session_date' => 'يوجد سجل حصة لهذا التاريخ بالفعل.']);
        return redirect()->route('attendance.show', $session)->with('status', 'تم فتح سجل الحصة. راجع القائمة ثم اعتمدها لحفظ الحضور.');
    }

    public function show(Request $request, ClassSession $attendance, GroupRecitationService $groupRecitation): View
    {
        $this->authorizeCircle($request, $attendance->circle);
        $attendance->load(['circle', 'approver', 'attendanceRecords.student.user', 'attendanceRecords.adjustments.editor']);
        $students = $this->studentsForDate($attendance)->with('user')->orderBy('id')->get();
        $recitationPreviews = $attendance->status === 'approved' ? $groupRecitation->previewForSession($attendance) : [];
        $recitationSummary = $attendance->status === 'approved' ? $groupRecitation->recitationSummaryForSession($attendance) : [];

        return view('attendance.show', ['session' => $attendance, 'students' => $students, 'recitationPreviews' => $recitationPreviews, 'recitationSummary' => $recitationSummary]);
    }

    public function approve(Request $request, ClassSession $attendance): RedirectResponse
    {
        $data = $request->validate(['attendance' => ['required', 'array', 'min:1'], 'attendance.*' => ['required', Rule::in(['present', 'absent'])]]);
        $this->authorizeCircle($request, $attendance->circle);

        DB::transaction(function () use ($request, $attendance, $data) {
            $session = ClassSession::whereKey($attendance->id)->lockForUpdate()->firstOrFail();
            if ($session->status !== 'draft' || $session->attendanceRecords()->exists()) throw ValidationException::withMessages(['attendance' => 'تم اعتماد هذه الحصة مسبقًا.']);

            $expected = $this->studentsForDate($session)->pluck('students.id')->map(fn ($id) => (string) $id)->sort()->values()->all();
            $submitted = collect(array_keys($data['attendance']))->map(fn ($id) => (string) $id)->sort()->values()->all();
            if ($expected !== $submitted) throw ValidationException::withMessages(['attendance' => 'تغيّرت قائمة الطلاب منذ فتح السجل. أعد تحميل الصفحة قبل الاعتماد.']);

            foreach ($data['attendance'] as $studentId => $status) {
                AttendanceRecord::create(['class_session_id' => $session->id, 'student_id' => $studentId, 'status' => $status]);
            }
            $session->update(['status' => 'approved', 'approved_by' => $request->user()->id, 'approved_at' => now()]);
        });

        return redirect()->route('attendance.show', $attendance)->with('status', 'تم اعتماد الحضور وحفظ سجلات الطلاب.');
    }

    public function correct(Request $request, ClassSession $attendance): RedirectResponse
    {
        abort_unless($request->user()->role === 'admin', 403);
        $data = $request->validate(['attendance' => ['required', 'array'], 'attendance.*' => ['required', Rule::in(['present', 'absent'])], 'reason' => ['required', 'string', 'max:1000']]);
        if ($attendance->status !== 'approved') throw ValidationException::withMessages(['attendance' => 'لا يمكن تصحيح حصة غير معتمدة.']);

        DB::transaction(function () use ($request, $attendance, $data) {
            foreach ($data['attendance'] as $recordId => $status) {
                $record = AttendanceRecord::where('class_session_id', $attendance->id)->whereKey($recordId)->lockForUpdate()->firstOrFail();
                if ($record->status === $status) continue;
                AttendanceAdjustment::create(['attendance_record_id' => $record->id, 'old_status' => $record->status, 'new_status' => $status, 'reason' => $data['reason'], 'changed_by' => $request->user()->id]);
                $record->update(['status' => $status]);
            }
        });

        return back()->with('status', 'تم تصحيح السجل وحفظ أثر التعديل.');
    }

    public function destroy(Request $request, ClassSession $attendance): RedirectResponse
    {
        $this->authorizeCircle($request, $attendance->circle);
        if ($attendance->status !== 'draft') throw ValidationException::withMessages(['attendance' => 'لا يمكن حذف حصة معتمدة.']);
        $attendance->forceDelete();
        return redirect()->route('attendance.index')->with('status', 'تم إلغاء سجل الحصة غير المعتمد.');
    }

    /** Archive (soft delete) a session record; relations and attendance rows are kept. */
    public function archive(Request $request, ClassSession $attendance): RedirectResponse
    {
        $this->authorizeCircle($request, $attendance->circle);
        $attendance->delete();

        return redirect()->route('attendance.index')->with('status', 'تمت أرشفة سجل الحصة.');
    }

    /** Restore an archived session record. Active records cannot be restored twice. */
    public function restore(Request $request, int $attendance): RedirectResponse
    {
        $session = ClassSession::onlyTrashed()->findOrFail($attendance);
        $this->authorizeCircle($request, $session->circle);
        $session->restore();

        return redirect()->route('attendance.index')->with('status', 'تمت استعادة سجل الحصة.');
    }

    private function authorizeCircle(Request $request, ?Circle $circle): void
    {
        if ($request->user()->role === 'teacher') abort_unless($circle && $request->user()->teacher && (int) $circle->teacher_id === (int) $request->user()->teacher->id, 403);
    }

    private function studentsForDate(ClassSession $session)
    {
        return Student::query()->whereHas('enrollments', fn ($query) => $query->where('circle_id', $session->circle_id)->whereDate('started_at', '<=', $session->session_date)->where(fn ($ends) => $ends->whereNull('ended_at')->orWhereDate('ended_at', '>=', $session->session_date)));
    }
}
