<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Student;
use App\Models\StudentWeeklyReport;
use App\Services\WeeklyReportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Weekly follow-up & evaluation API (additive endpoints only).
 *
 * Existing v1 routes, request/response shapes, Sanctum auth and role
 * middleware are untouched; Android builds that never call these endpoints
 * keep working unchanged. All calculations run server-side in
 * WeeklyReportService so the app is a pure consumer.
 */
class WeeklyReportApiController extends Controller
{
    public function __construct(private readonly WeeklyReportService $service)
    {
    }

    /** GET /weekly-reports — board previews for scoped students (+stored rows). */
    public function index(Request $request): JsonResponse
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

        $reports = [];
        foreach ($students as $student) {
            $report = $stored->get($student->id) ?? $this->service->preview($student, $anchor);
            if (! empty($data['status']) && $report->status !== $data['status']) {
                continue;
            }
            $reports[] = ApiTransformer::weeklyReport($report);
        }

        return response()->json([
            'week_start' => $weekStart->toDateString(),
            'week_end' => $weekEnd->toDateString(),
            'reports' => $reports,
        ]);
    }

    /** POST /weekly-reports/generate {student_id, week_of?} */
    public function generate(Request $request): JsonResponse
    {
        $data = $request->validate([
            'student_id' => ['required', Rule::exists('students', 'id')->whereNull('deleted_at')],
            'week_of' => ['nullable', 'date'],
        ]);

        $student = $this->scopedStudents($request)->whereKey($data['student_id'])->firstOrFail();
        [$report, $wasNew] = $this->service->generate($student, $data['week_of'] ?? null);
        $report->load(['student.user', 'circle', 'approver']);

        return response()->json(ApiTransformer::weeklyReport($report), $wasNew ? 201 : 200);
    }

    /** GET /weekly-reports/{report} */
    public function show(Request $request, StudentWeeklyReport $report): JsonResponse
    {
        $this->authorizeStudent($request, $report->student);
        $report->load(['student.user', 'circle', 'approver']);

        return response()->json(ApiTransformer::weeklyReport($report));
    }

    /** POST /weekly-reports/{report}/refresh */
    public function refresh(Request $request, StudentWeeklyReport $report): JsonResponse
    {
        $this->authorizeStudent($request, $report->student);
        if ($report->isApproved()) {
            throw ValidationException::withMessages(['report' => 'التقرير معتمد ولا يمكن إعادة حسابه.']);
        }
        $report = $this->service->refresh($report);
        $report->load(['student.user', 'circle', 'approver']);

        return response()->json(ApiTransformer::weeklyReport($report));
    }

    /** POST /weekly-reports/{report}/approve {teacher_notes?} */
    public function approve(Request $request, StudentWeeklyReport $report): JsonResponse
    {
        $this->authorizeStudent($request, $report->student);
        $data = $request->validate([
            'teacher_notes' => ['nullable', 'string', 'max:5000'],
        ]);

        $report = $this->service->approve($report, $request->user(), $data['teacher_notes'] ?? null);
        $report->load(['student.user', 'circle', 'approver']);

        return response()->json(ApiTransformer::weeklyReport($report));
    }

    /** PUT /weekly-reports/{report} {teacher_notes} */
    public function updateNotes(Request $request, StudentWeeklyReport $report): JsonResponse
    {
        $this->authorizeStudent($request, $report->student);
        $data = $request->validate([
            'teacher_notes' => ['nullable', 'string', 'max:5000'],
        ]);

        $report->update(['teacher_notes' => $data['teacher_notes'] ?? null]);
        $report->load(['student.user', 'circle', 'approver']);

        return response()->json(ApiTransformer::weeklyReport($report));
    }

    /** GET /weekly-minimums — per-student weekly minimums for scoped students. */
    public function minimums(Request $request): JsonResponse
    {
        $students = $this->scopedStudents($request)->orderBy('id')->get();

        return response()->json([
            'students' => $students->map(fn (Student $student) => ApiTransformer::studentWeeklyMinimum($student))->values()->all(),
        ]);
    }

    /** PUT /weekly-minimums/{student} {weekly_minimum_pages} */
    public function updateMinimum(Request $request, Student $student): JsonResponse
    {
        $this->authorizeStudent($request, $student);
        $data = $request->validate([
            'weekly_minimum_pages' => ['nullable', 'integer', 'min:1', 'max:604'],
        ]);

        $student = $this->service->setMinimumPages($student, $data['weekly_minimum_pages'] ?? null);
        $student->load(['user', 'activeEnrollment.circle']);

        return response()->json(ApiTransformer::studentWeeklyMinimum($student));
    }

    /** GET /student/weekly-plan — own current-week plan + stored history. */
    public function studentPlan(Request $request): JsonResponse
    {
        $student = $request->user()->student;
        abort_unless($student, 404);

        $history = Schema::hasTable('student_weekly_reports')
            ? $student->weeklyReports()->with(['circle', 'approver'])->latest('week_start')->limit(12)->get()
            : collect();

        return response()->json([
            'weekly_minimum_pages' => $student->weekly_minimum_pages !== null ? (int) $student->weekly_minimum_pages : null,
            'current_week' => ApiTransformer::weeklyReport($this->service->preview($student)),
            'history' => $history->map(fn (StudentWeeklyReport $report) => ApiTransformer::weeklyReport($report))->values()->all(),
        ]);
    }

    /** GET /student/weekly-reports — own stored report history. */
    public function studentReports(Request $request): JsonResponse
    {
        $student = $request->user()->student;
        abort_unless($student, 404);

        $reports = Schema::hasTable('student_weekly_reports')
            ? $student->weeklyReports()->with(['circle', 'approver'])->latest('week_start')->get()
            : collect();

        return response()->json([
            'reports' => $reports->map(fn (StudentWeeklyReport $report) => ApiTransformer::weeklyReport($report))->values()->all(),
        ]);
    }

    /** GET /reports/monthly — monthly attendance+memorization rows (admin/teacher scope). */
    public function monthly(Request $request): JsonResponse
    {
        $data = $request->validate([
            'year' => ['nullable', 'integer', 'between:2000,2100'],
            'month' => ['nullable', 'integer', 'between:1,12'],
            'student_id' => ['nullable', Rule::exists('students', 'id')->whereNull('deleted_at')],
            'circle_id' => ['nullable', 'exists:circles,id'],
            'teacher_id' => ['nullable', 'exists:teachers,id'],
        ]);
        $year = (int) ($data['year'] ?? now()->year);
        $month = (int) ($data['month'] ?? now()->month);

        $students = $this->scopedStudents($request)
            ->when(! empty($data['student_id']), fn ($q) => $q->whereKey($data['student_id']))
            ->when(! empty($data['circle_id']), fn ($q) => $q->whereHas('activeEnrollment', fn ($e) => $e->where('circle_id', $data['circle_id'])))
            ->when(! empty($data['teacher_id']), fn ($q) => $q->whereHas('activeEnrollment.circle', fn ($circles) => $circles->where('teacher_id', $data['teacher_id'])))
            ->orderBy('id')
            ->get();

        /** @var \App\Services\MonthlyReportService $monthly */
        $monthly = app(\App\Services\MonthlyReportService::class);
        [$monthStart, $monthEnd] = $monthly->monthBounds($year, $month);
        $rows = $monthly->rowsForStudents($students, $year, $month);

        return response()->json([
            'year' => $year,
            'month' => $month,
            'month_start' => $monthStart->toDateString(),
            'month_end' => $monthEnd->toDateString(),
            'totals' => $monthly->aggregate($rows),
            'rows' => $rows,
        ]);
    }

    /** GET /student/reports/monthly — own monthly report. */
    public function studentMonthly(Request $request): JsonResponse
    {
        $student = $request->user()->student;
        abort_unless($student, 404);

        $data = $request->validate([
            'year' => ['nullable', 'integer', 'between:2000,2100'],
            'month' => ['nullable', 'integer', 'between:1,12'],
        ]);
        $year = (int) ($data['year'] ?? now()->year);
        $month = (int) ($data['month'] ?? now()->month);

        /** @var \App\Services\MonthlyReportService $monthly */
        $monthly = app(\App\Services\MonthlyReportService::class);

        return response()->json($monthly->forStudent($student, $year, $month));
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
