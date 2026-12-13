<?php

namespace App\Http\Controllers;

use App\Models\Circle;
use App\Models\Student;
use App\Models\StudentWeeklyReport;
use App\Services\WeeklyReportService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class WeeklyReportController extends Controller
{
    public function __construct(private readonly WeeklyReportService $service)
    {
    }

    /** Weekly board for the teacher (or admin): live preview per student. */
    public function index(Request $request): View
    {
        $data = $request->validate([
            'week_of' => ['nullable', 'date'],
            'circle_id' => ['nullable', 'exists:circles,id'],
            'status' => ['nullable', Rule::in(array_keys(StudentWeeklyReport::STATUS_LABELS))],
        ]);

        [$weekStart, $weekEnd] = $this->service->weekBounds($data['week_of'] ?? null);
        $anchor = $data['week_of'] ?? now()->toDateString();

        $students = $this->scopedStudents($request)
            ->when(! empty($data['circle_id']), fn ($query) => $query->whereHas('activeEnrollment', fn ($e) => $e->where('circle_id', $data['circle_id'])))
            ->orderBy('id')
            ->get();

        $stored = Schema::hasTable('student_weekly_reports')
            ? StudentWeeklyReport::query()
                ->whereIn('student_id', $students->pluck('id'))
                ->whereDate('week_start', $weekStart->toDateString())
                ->get()
                ->keyBy('student_id')
            : collect();

        $rows = [];
        foreach ($students as $student) {
            $report = $stored->get($student->id) ?? $this->service->preview($student, $anchor);
            if (! empty($data['status']) && $report->status !== $data['status']) {
                continue;
            }
            $rows[] = ['student' => $student, 'report' => $report, 'stored' => $stored->has($student->id)];
        }

        $circles = $this->scopedCircles($request);
        $statuses = StudentWeeklyReport::STATUS_LABELS;

        return view('weekly-reports.index', compact('rows', 'circles', 'statuses', 'weekStart', 'weekEnd', 'anchor'));
    }

    /** Per-student weekly minimum pages settings. */
    public function minimums(Request $request): View
    {
        $students = $this->scopedStudents($request)->with('user')->orderBy('id')->get();

        return view('weekly-reports.minimums', compact('students'));
    }

    public function updateMinimum(Request $request, Student $student): RedirectResponse
    {
        $this->authorizeStudent($request, $student);
        $data = $request->validate([
            'weekly_minimum_pages' => ['nullable', 'integer', 'min:1', 'max:604'],
        ]);

        $this->service->setMinimumPages($student, $data['weekly_minimum_pages'] ?? null);

        return redirect()->route('weekly-minimums.index')->with('status', 'تم حفظ الحد الأدنى الأسبوعي للطالب.');
    }

    /** Create/update the stored snapshot for one student+week, then show it. */
    public function generate(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'student_id' => ['required', Rule::exists('students', 'id')->whereNull('deleted_at')],
            'week_of' => ['nullable', 'date'],
        ]);

        $student = $this->scopedStudents($request)->whereKey($data['student_id'])->firstOrFail();
        [$report] = $this->service->generate($student, $data['week_of'] ?? null);

        return redirect()->route('weekly-reports.show', $report)->with('status', 'تم إنشاء/تحديث التقرير الأسبوعي.');
    }

    public function show(Request $request, StudentWeeklyReport $report): View
    {
        $this->authorizeStudent($request, $report->student);
        $report->load(['student.user', 'teacher.user', 'circle', 'approver']);

        // Live preview for comparison when no stored snapshot exists yet.
        $preview = $report->exists ? null : $this->service->preview($report->student);
        if (! $report->exists && $preview) {
            $report = $preview;
            $report->setRelation('student', $report->student);
        }

        $weekRecords = \App\Models\MemorizationRecord::query()
            ->where('student_id', $report->student_id)
            ->whereBetween('recited_at', [$report->week_start->toDateString(), $report->week_end->toDateString()])
            ->orderBy('recited_at')
            ->get();

        // Attendance table for the week: only the circle's own scheduled
        // study days appear (no fixed/default days), each with its
        // recorded status or "not recorded yet".
        $circle = $report->circle ?? $report->student?->activeEnrollment->first()?->circle;
        $statusByDate = \App\Models\AttendanceRecord::query()
            ->where('attendance_records.student_id', $report->student_id)
            ->join('class_sessions', 'class_sessions.id', '=', 'attendance_records.class_session_id')
            ->when(Schema::hasColumn('class_sessions', 'deleted_at'), fn ($query) => $query->whereNull('class_sessions.deleted_at'))
            ->whereBetween('class_sessions.session_date', [$report->week_start->toDateString(), $report->week_end->toDateString()])
            ->orderBy('attendance_records.id')
            ->get(['attendance_records.status', 'class_sessions.session_date'])
            ->keyBy(fn ($row) => \Illuminate\Support\Carbon::parse($row->session_date)->toDateString());
        $weekAttendanceDays = array_map(
            fn ($date) => [
                'date' => $date,
                'day_name' => Circle::WEEK_DAYS[$date->dayOfWeek],
                'status' => $statusByDate->get($date->toDateString())?->status,
            ],
            $circle?->scheduledWeekDates($report->week_start, $report->week_end) ?? []
        );

        $expectedDays = $circle ? $this->service->expectedScheduledDays($circle, $report->week_start, $report->week_end) : 0;
        $registeredSessions = $circle ? $this->service->registeredSessionsCount($circle->id, $report->week_start, $report->week_end) : 0;

        return view('weekly-reports.show', compact('report', 'weekRecords', 'weekAttendanceDays', 'expectedDays', 'registeredSessions'));
    }

    public function refresh(Request $request, StudentWeeklyReport $report): RedirectResponse
    {
        $this->authorizeStudent($request, $report->student);
        if ($report->isApproved()) {
            return redirect()->route('weekly-reports.show', $report)->withErrors(['report' => 'التقرير معتمد ولا يمكن إعادة حسابه.']);
        }
        $this->service->refresh($report);

        return redirect()->route('weekly-reports.show', $report)->with('status', 'تم تحديث حساب التقرير.');
    }

    public function approve(Request $request, StudentWeeklyReport $report): RedirectResponse
    {
        $this->authorizeStudent($request, $report->student);
        $data = $request->validate([
            'teacher_notes' => ['nullable', 'string', 'max:5000'],
        ]);

        $this->service->approve($report, $request->user(), $data['teacher_notes'] ?? null);

        return redirect()->route('weekly-reports.show', $report)->with('status', 'تم اعتماد التقرير الأسبوعي.');
    }

    public function updateNotes(Request $request, StudentWeeklyReport $report): RedirectResponse
    {
        $this->authorizeStudent($request, $report->student);
        $data = $request->validate([
            'teacher_notes' => ['nullable', 'string', 'max:5000'],
        ]);

        $report->update(['teacher_notes' => $data['teacher_notes'] ?? null]);

        return redirect()->route('weekly-reports.show', $report)->with('status', 'تم حفظ ملاحظات المحفّظ.');
    }

    private function scopedStudents(Request $request)
    {
        $query = Student::query()->with(['user', 'activeEnrollment.circle']);
        if ($request->user()->role === 'teacher') {
            $teacherId = $request->user()->teacher?->id;
            if (! $teacherId) {
                return $query->whereRaw('1 = 0');
            }
            $query->whereHas('activeEnrollment.circle', fn ($circles) => $circles->where('teacher_id', $teacherId));
        }

        return $query;
    }

    private function scopedCircles(Request $request)
    {
        return Circle::query()
            ->where('is_active', true)
            ->when($request->user()->role === 'teacher', fn ($query) => $query->where('teacher_id', $request->user()->teacher?->id))
            ->orderedByEducationStage()
            ->get(['id', 'name']);
    }

    private function authorizeStudent(Request $request, ?Student $student): void
    {
        abort_unless($student, 404);
        if ($request->user()->role === 'teacher') {
            $teacherId = $request->user()->teacher?->id;
            abort_unless($teacherId, 403);
            $allowed = Student::whereKey($student->id)
                ->whereHas('enrollments.circle', fn ($circles) => $circles->where('teacher_id', $teacherId))
                ->exists();
            abort_unless($allowed, 404);
        }
    }
}
