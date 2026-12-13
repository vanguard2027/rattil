<?php

namespace App\Http\Controllers;

use App\Models\AttendanceRecord;
use App\Models\Circle;
use App\Models\MemorizationRecord;
use App\Models\Student;
use App\Models\StudentWeeklyReport;
use App\Models\Teacher;
use App\Services\MonthlyReportService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Unified reports page (weekly + monthly) and exports.
 *
 * Scoping: admin = center-wide; teacher = own circles' students only;
 * student = own reports only. All numbers come from MonthlyReportService /
 * WeeklyReportService (single calculation source shared with the API).
 */
class ReportsController extends Controller
{
    public function __construct(private readonly MonthlyReportService $monthly)
    {
    }

    public function index(Request $request): View
    {
        $filters = $this->validateFilters($request);
        [$year, $month] = [$filters['year'], $filters['month']];
        [$monthStart, $monthEnd] = $this->monthly->monthBounds($year, $month);

        $students = $this->scopedStudents($request, $filters)->get();
        $rows = $this->applyMonthlyFilters($this->monthly->rowsForStudents($students, $year, $month), $filters);
        $totals = $this->monthly->aggregate($rows);

        return view('reports.index', [
            'rows' => $rows,
            'totals' => $totals,
            'evaluations' => StudentWeeklyReport::COMMITMENT_LABELS,
            'filters' => $filters,
            'monthStart' => $monthStart,
            'monthEnd' => $monthEnd,
            'filterStudents' => $this->filterStudents($request),
            'filterCircles' => $this->filterCircles($request),
            'statuses' => StudentWeeklyReport::STATUS_LABELS,
            'years' => range(now()->year - 5, now()->year + 1),
        ]);
    }

    public function studentDetail(Request $request, Student $student): View
    {
        $this->authorizeStudent($request, $student);
        $filters = $this->validateFilters($request);
        $student->load(['user', 'activeEnrollment.circle.teacher.user']);

        $monthly = $this->monthly->forStudent($student, $filters['year'], $filters['month']);
        $weeklyReports = Schema::hasTable('student_weekly_reports')
            ? $student->weeklyReports()->with('approver')->latest('week_start')->limit(24)->get()
            : collect();

        $sessions = MemorizationRecord::query()
            ->where('student_id', $student->id)
            ->whereBetween('recited_at', [$monthly['month_start'], $monthly['month_end']])
            ->orderByDesc('recited_at')
            ->orderByDesc('id')
            ->get();
        $memorizationSessions = $sessions->reject(fn (MemorizationRecord $record) => ($record->record_type ?? 'memorization') === 'revision')->values();
        $revisionSessions = $sessions->filter(fn (MemorizationRecord $record) => ($record->record_type ?? 'memorization') === 'revision')->values();

        $attendanceLog = AttendanceRecord::query()
            ->where('attendance_records.student_id', $student->id)
            ->join('class_sessions', 'class_sessions.id', '=', 'attendance_records.class_session_id')
            ->when(Schema::hasColumn('class_sessions', 'deleted_at'), fn ($query) => $query->whereNull('class_sessions.deleted_at'))
            ->whereBetween('class_sessions.session_date', [$monthly['month_start'], $monthly['month_end']])
            ->orderBy('class_sessions.session_date')
            ->orderBy('attendance_records.id')
            ->select(['attendance_records.*', 'class_sessions.session_date as session_date'])
            ->get();

        return view('reports.student', [
            'student' => $student,
            'monthly' => $monthly,
            'weeklyReports' => $weeklyReports,
            'memorizationSessions' => $memorizationSessions,
            'revisionSessions' => $revisionSessions,
            'attendanceLog' => $attendanceLog,
            'evaluations' => StudentWeeklyReport::COMMITMENT_LABELS,
            'filters' => $filters,
        ]);
    }

    public function export(Request $request): Response
    {
        $filters = $this->validateFilters($request);
        // PDF is the only export format.
        $request->validate(['format' => ['required', Rule::in(['pdf'])]]);
        [$year, $month] = [$filters['year'], $filters['month']];
        [$monthStart, $monthEnd] = $this->monthly->monthBounds($year, $month);

        if (($filters['type'] ?? 'all') === 'student') {
            return $this->studentPdf($request, $filters, $monthStart, $monthEnd);
        }

        [$title, $headers, $dataRows] = $this->exportDataset($request, $filters, $monthStart, $monthEnd);
        $period = $monthStart->format('Y-m').' ('.$monthStart->toDateString().' / '.$monthEnd->toDateString().')';
        $filename = 'rattil-report-'.str_pad((string) $month, 2, '0', STR_PAD_LEFT).'-'.$year.'-pdf';

        return $this->pdfResponse($filename, $title, $period, $headers, $dataRows);
    }

    /**
     * @return array{0:string,1:list<string>,2:list<list<mixed>>} [title, headers, rows]
     */
    private function exportDataset(Request $request, array $filters, Carbon $monthStart, Carbon $monthEnd): array
    {
        if (($filters['type'] ?? 'monthly') === 'weekly') {
            $headers = ['الطالب', 'الحلقة', 'المحفّظ', 'من', 'إلى', 'الحد الأدنى (صفحة)', 'البداية', 'الهدف', 'المنجز (صفحة)', 'الصفحات المكتملة', 'نسبة الإنجاز %', 'المتبقي', 'آيات جديدة', 'النتيجة', 'الحضور', 'الغياب', 'الالتزام', 'الحالة', 'اعتمدها', 'ملاحظات المحفّظ'];
            $rows = $this->weeklyReportsQuery($request, $filters, $monthStart, $monthEnd)->limit(5000)->get()
                ->map(fn (StudentWeeklyReport $report) => [
                    $report->student?->user?->name ?? '—',
                    $report->circle?->name ?? '—',
                    $report->teacher?->user?->name ?? '—',
                    $report->week_start->toDateString(),
                    $report->week_end->toDateString(),
                    $report->minimum_pages,
                    $this->positionLabel($report->startPosition()),
                    $this->positionLabel($report->targetPosition()),
                    $report->completed_page_count,
                    $report->completed_pages ? implode(', ', $report->completed_pages) : '',
                    $report->progress_percent,
                    $report->remaining_pages,
                    $report->new_ayahs_count,
                    $report->week_result_label,
                    $report->attendance_present_days,
                    $report->attendance_absent_days,
                    $report->commitment_label,
                    $report->status_label,
                    $report->approver?->name ?? '',
                    $report->teacher_notes ?? '',
                ])->all();

            return ['التقرير الأسبوعي', $headers, $rows];
        }

        $students = $this->scopedStudents($request, $filters)->get();
        $rows = $this->applyMonthlyFilters($this->monthly->rowsForStudents($students, $filters['year'], $filters['month']), $filters);

        $type = $filters['type'] ?? 'all';
        $commitmentLabel = fn (array $row): string => StudentWeeklyReport::COMMITMENT_LABELS[$row['commitment_evaluation']] ?? (string) ($row['commitment_evaluation'] ?? '');
        $resultSummary = function (array $row): string {
            $parts = [];
            foreach (($row['weekly_result_counts'] ?? []) as $result => $count) {
                $parts[] = (StudentWeeklyReport::RESULT_LABELS[$result] ?? $result).': '.$count;
            }

            return implode('، ', $parts);
        };

        $attendanceHeaders = ['الطالب', 'الحلقة', 'المحفّظ', 'حضور', 'غياب', 'تأخر', 'إجمالي أيام مسجّلة', 'أيام مسجّلة (مميزة)', 'نسبة الالتزام %', 'الالتزام'];
        $memorizationHeaders = ['جلسات تسميع', 'جلسات مراجعة', 'صفحات مكتملة (عدد)', 'الصفحات المكتملة', 'آيات جديدة', 'هدف الشهر (صفحة)', 'نسبة تحقيق الهدف %', 'موضع البداية', 'الموضع الحالي', 'نتائج الأسابيع', 'ملاحظات المحفّظ'];

        $attendanceRows = array_map(fn ($row) => [
            $row['student_name'], $row['circle_name'] ?? '—', $row['teacher_name'] ?? '—',
            $row['attendance_present'], $row['attendance_absent'], $row['attendance_late'],
            $row['attendance_total'], $row['scheduled_days'], $row['attendance_rate'] ?? '',
            $commitmentLabel($row),
        ], $rows);
        $memorizationRows = array_map(fn ($row) => [
            $row['memorization_sessions'], $row['revision_sessions'], $row['completed_page_count'],
            $row['completed_pages'] ? implode(', ', $row['completed_pages']) : '',
            $row['new_ayahs_count'],
            $row['goal_pages'] ?? '',
            $row['goal_achievement_percent'] ?? '',
            $this->positionLabel($row['start_position'] ?? null),
            $this->positionLabel($row['end_position'] ?? null),
            $resultSummary($row),
            $row['teacher_notes'] ?? '',
        ], $rows);

        return match ($type) {
            'attendance' => ['تقرير الحضور الشهري', $attendanceHeaders, $attendanceRows],
            'memorization' => ['تقرير التسميع والحفظ الشهري', array_merge(array_slice($attendanceHeaders, 0, 3), $memorizationHeaders), array_map(fn ($a, $b) => array_merge(array_slice($a, 0, 3), $b), $attendanceRows, $memorizationRows)],
            default => [
                // Concise comprehensive table — mirrors the on-screen monthly report.
                'التقرير الشهري الشامل',
                ['الطالب', 'الحلقة', 'المحفّظ', 'أيام الدوام / اللقاءات المسجلة', 'الحضور الفعلي', 'الغياب الفعلي', 'جلسات التسميع', 'الصفحات المكتملة', 'موضع الحفظ الحالي'],
                array_map(fn (array $row) => [
                    $row['student_name'],
                    $row['circle_name'] ?? '—',
                    $row['teacher_name'] ?? '—',
                    ($row['circle_expected_days'] ?? null) !== null ? $row['circle_expected_days'].'/'.$row['circle_registered_sessions'] : '—',
                    $row['attendance_present'],
                    $row['attendance_absent'],
                    $row['memorization_sessions'],
                    $row['completed_page_count'],
                    $this->positionLabel($row['end_position'] ?? null),
                ], $rows),
            ],
        };
    }

    /** Detailed single-student monthly PDF (type=student), scoped like the detail page. */
    private function studentPdf(Request $request, array $filters, Carbon $monthStart, Carbon $monthEnd): Response
    {
        $studentId = $filters['student_id'] ?? null;
        abort_unless($studentId, 422, 'حدد طالبًا لتصدير تقريره التفصيلي.');

        $student = $this->scopedStudents($request, $filters)->whereKey($studentId)->first();
        abort_unless($student, 404);
        $this->authorizeStudent($request, $student);
        $student->load(['user', 'activeEnrollment.circle.teacher.user']);

        $monthly = $this->monthly->forStudent($student, $filters['year'], $filters['month']);
        $weeklyReports = Schema::hasTable('student_weekly_reports')
            ? $student->weeklyReports()->with('approver')->latest('week_start')->limit(12)->get()
            : collect();

        $html = view('reports.export-student-pdf', [
            'student' => $student,
            'monthly' => $monthly,
            'weeklyReports' => $weeklyReports,
            'evaluations' => StudentWeeklyReport::COMMITMENT_LABELS,
            'results' => StudentWeeklyReport::RESULT_LABELS,
            'statuses' => StudentWeeklyReport::STATUS_LABELS,
            'period' => $monthStart->format('Y-m').' ('.$monthStart->toDateString().' / '.$monthEnd->toDateString().')',
            'exportedAt' => now()->format('Y-m-d H:i'),
            'centerName' => 'رَتِّل — منصة إدارة مركز تحفيظ القرآن',
        ])->render();

        $filename = 'rattil-student-report-'.$student->id.'-'.$filters['year'].'-'.str_pad((string) $filters['month'], 2, '0', STR_PAD_LEFT).'-pdf';

        return $this->renderPdf($html, $filename);
    }

    private function pdfResponse(string $filename, string $title, string $period, array $headers, array $rows): Response
    {
        $html = view('reports.export-pdf', [
            'title' => $title,
            'period' => $period,
            'exportedAt' => now()->format('Y-m-d H:i'),
            'centerName' => 'رَتِّل — منصة إدارة مركز تحفيظ القرآن',
            'headers' => $headers,
            'rows' => $rows,
        ])->render();

        return $this->renderPdf($html, $filename);
    }

    private function renderPdf(string $html, string $filename): Response
    {
        // PDF tables are generated by mPDF (a real PDF library) instead of
        // hand-rolled file formats. GD is NOT required for text/table PDFs,
        // so it must not gate the export (shared hosts often lack it);
        // only the mPDF vendor package itself is required.
        abort_unless(class_exists(\Mpdf\Mpdf::class), 503, 'مكتبة إنشاء PDF (mPDF) غير متوفرة على الخادم. يلزم رفع مجلد vendor أو تنفيذ composer install.');

        $tempDir = $this->pdfTempDir();

        try {
            $mpdf = new \Mpdf\Mpdf([
                'mode' => 'utf-8',
                'format' => 'A4-L',
                'default_font' => 'dejavusans',
                'default_font_size' => 10,
                'tempDir' => $tempDir,
                'margin_left' => 8,
                'margin_right' => 8,
                'margin_top' => 12,
                'margin_bottom' => 14,
                'autoScriptToLang' => true,
                'autoLangToFont' => true,
            ]);
            $mpdf->SetHTMLFooter('<div style="text-align:center;font-size:8pt;color:#5f7268">{PAGENO} / {nbpg}</div>');
            $mpdf->WriteHTML($html);
            $bytes = $mpdf->Output('', 'S');
        } catch (\Throwable $e) {
            Log::error('PDF export failed', ['exception' => $e]);

            abort(503, 'تعذّر إنشاء ملف PDF على الخادم. حاول لاحقًا أو تواصل مع الإدارة.');
        }

        return response($bytes, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$filename.'.pdf"',
            'Content-Length' => strlen($bytes),
        ]);
    }

    /** Writable temp dir for mPDF, with a system-temp fallback for shared hosting. */
    private function pdfTempDir(): string
    {
        foreach ([storage_path('app/mpdf'), sys_get_temp_dir().DIRECTORY_SEPARATOR.'rattil-mpdf'] as $dir) {
            if (! is_dir($dir)) {
                @mkdir($dir, 0775, true);
            }
            if (is_dir($dir) && is_writable($dir)) {
                return $dir;
            }
        }

        return storage_path('app/mpdf');
    }

    private function validateFilters(Request $request): array
    {
        $data = $request->validate([
            'year' => ['nullable', 'integer', 'between:2000,2100'],
            'month' => ['nullable', 'integer', 'between:1,12'],
            'student_id' => ['nullable', Rule::exists('students', 'id')->whereNull('deleted_at')],
            'circle_id' => ['nullable', 'exists:circles,id'],
            'teacher_id' => ['nullable', 'exists:teachers,id'],
            'type' => ['nullable', Rule::in(['all', 'attendance', 'memorization', 'monthly', 'weekly', 'student'])],
            'status' => ['nullable', Rule::in(array_keys(StudentWeeklyReport::STATUS_LABELS))],
            'search' => ['nullable', 'string', 'max:100'],
            'evaluation' => ['nullable', Rule::in(array_keys(StudentWeeklyReport::COMMITMENT_LABELS))],
            'sort' => ['nullable', Rule::in(['name', 'attendance_rate', 'completed_pages', 'goal_percent', 'memorization_sessions', 'attendance_present'])],
            'direction' => ['nullable', Rule::in(['asc', 'desc'])],
            'sort_direction' => ['nullable', Rule::in([
                'name:asc', 'name:desc',
                'attendance_rate:asc', 'attendance_rate:desc',
                'completed_pages:asc', 'completed_pages:desc',
                'goal_percent:asc', 'goal_percent:desc',
                'memorization_sessions:asc', 'memorization_sessions:desc',
                'attendance_present:asc', 'attendance_present:desc',
            ])],
        ]);

        // Single-select sorting (sort_direction) wins; legacy sort+direction
        // params remain accepted for backward compatibility.
        $sort = $data['sort'] ?? null;
        $direction = $data['direction'] ?? null;
        if (! empty($data['sort_direction'])) {
            [$sort, $direction] = explode(':', $data['sort_direction'], 2);
        }

        return [
            'year' => (int) ($data['year'] ?? now()->year),
            'month' => (int) ($data['month'] ?? now()->month),
            'student_id' => $data['student_id'] ?? null,
            'circle_id' => $data['circle_id'] ?? null,
            'teacher_id' => $data['teacher_id'] ?? null,
            'type' => $data['type'] ?? 'all',
            'status' => $data['status'] ?? null,
            'search' => $data['search'] ?? null,
            'evaluation' => $data['evaluation'] ?? null,
            'sort' => $sort,
            'direction' => $direction,
            'sort_direction' => $sort && $direction ? $sort.':'.$direction : null,
        ];
    }

    /**
     * Apply search / evaluation filters and whitelist sorting to monthly rows.
     * Shared by the on-screen table, statistics and every monthly export so
     * all three always show identical data.
     *
     * @param  list<array<string,mixed>>  $rows
     * @return list<array<string,mixed>>
     */
    private function applyMonthlyFilters(array $rows, array $filters): array
    {
        $rows = array_values($rows);

        if (! empty($filters['evaluation'])) {
            $rows = array_values(array_filter(
                $rows,
                fn (array $row): bool => ($row['commitment_evaluation'] ?? null) === $filters['evaluation'],
            ));
        }

        if (! empty($filters['search'])) {
            $needle = $filters['search'];
            $rows = array_values(array_filter(
                $rows,
                fn (array $row): bool => mb_stripos((string) ($row['student_name'] ?? ''), $needle) !== false
                    || mb_stripos((string) ($row['student_full_name'] ?? ''), $needle) !== false
                    || mb_stripos((string) ($row['national_id'] ?? ''), $needle) !== false,
            ));
        }

        $sort = $filters['sort'] ?? null;
        if ($sort) {
            $direction = ($filters['direction'] ?? ($sort === 'name' ? 'asc' : 'desc')) === 'asc' ? 1 : -1;
            $keys = [
                'name' => 'student_name',
                'attendance_rate' => 'attendance_rate',
                'completed_pages' => 'completed_page_count',
                'goal_percent' => 'goal_achievement_percent',
                'memorization_sessions' => 'memorization_sessions',
                'attendance_present' => 'attendance_present',
            ];
            $key = $keys[$sort];

            usort($rows, function (array $a, array $b) use ($key, $direction): int {
                $va = $a[$key] ?? null;
                $vb = $b[$key] ?? null;

                // Nulls always sort last, regardless of direction.
                if ($va === null || $vb === null) {
                    return $va === $vb ? 0 : ($va === null ? 1 : -1);
                }

                $cmp = is_string($va) && is_string($vb) ? strcasecmp($va, $vb) : ($va <=> $vb);

                return $direction * $cmp;
            });
        }

        return $rows;
    }

    private function scopedStudents(Request $request, array $filters)
    {
        $query = Student::query()->with(['user', 'activeEnrollment.circle.teacher.user']);
        $user = $request->user();

        if ($user->role === 'student') {
            $query->whereKey($user->student?->id ?? 0);
        } elseif ($user->role === 'teacher') {
            $teacherId = $user->teacher?->id;
            $query->whereHas('activeEnrollment.circle', fn ($circles) => $circles->where('teacher_id', $teacherId));
        }

        return $query
            ->when(! empty($filters['student_id']), fn ($q) => $q->whereKey($filters['student_id']))
            ->when(! empty($filters['circle_id']), fn ($q) => $q->whereHas('activeEnrollment', fn ($e) => $e->where('circle_id', $filters['circle_id'])))
            ->when(! empty($filters['teacher_id']), fn ($q) => $q->whereHas('activeEnrollment.circle', fn ($circles) => $circles->where('teacher_id', $filters['teacher_id'])))
            ->orderBy('id');
    }

    private function weeklyReportsQuery(Request $request, array $filters, Carbon $monthStart, Carbon $monthEnd)
    {
        $query = StudentWeeklyReport::query()
            ->with(['student.user', 'circle', 'approver', 'teacher.user'])
            ->whereDate('week_start', '<=', $monthEnd->toDateString())
            ->whereDate('week_end', '>=', $monthStart->toDateString())
            ->when(! empty($filters['student_id']), fn ($q) => $q->where('student_id', $filters['student_id']))
            ->when(! empty($filters['circle_id']), fn ($q) => $q->where('circle_id', $filters['circle_id']))
            ->when(! empty($filters['teacher_id']), fn ($q) => $q->where('teacher_id', $filters['teacher_id']))
            ->when(! empty($filters['status']), fn ($q) => $q->where('status', $filters['status']))
            ->latest('week_start');

        $user = $request->user();
        if ($user->role === 'student') {
            $query->where('student_id', $user->student?->id ?? 0);
        } elseif ($user->role === 'teacher') {
            $teacherId = $user->teacher?->id;
            $query->where(fn ($q) => $q->where('teacher_id', $teacherId)
                ->orWhereHas('student.enrollments.circle', fn ($circles) => $circles->where('teacher_id', $teacherId)));
        }

        return $query;
    }

    private function filterStudents(Request $request)
    {
        $query = Student::query()->with('user');
        $user = $request->user();
        if ($user->role === 'student') {
            $query->whereKey($user->student?->id ?? 0);
        } elseif ($user->role === 'teacher') {
            $query->whereHas('activeEnrollment.circle', fn ($circles) => $circles->where('teacher_id', $user->teacher?->id));
        }

        return $query->orderBy('id')->get(['id', 'user_id']);
    }

    private function filterCircles(Request $request)
    {
        $query = Circle::query()->where('is_active', true);
        $user = $request->user();
        if ($user->role === 'teacher') {
            $query->where('teacher_id', $user->teacher?->id);
        } elseif ($user->role === 'student') {
            $query->whereHas('enrollments', fn ($e) => $e->where('student_id', $user->student?->id ?? 0));
        }

        return $query->orderedByEducationStage()->get(['id', 'name']);
    }

    private function filterTeachers(Request $request)
    {
        $query = Teacher::query()->with('user');
        if ($request->user()->role === 'teacher') {
            $query->whereKey($request->user()->teacher?->id ?? 0);
        } elseif ($request->user()->role === 'student') {
            $query->whereHas('circles.enrollments', fn ($e) => $e->where('student_id', $request->user()->student?->id ?? 0));
        }

        return $query->get();
    }

    private function authorizeStudent(Request $request, Student $student): void
    {
        $user = $request->user();
        if ($user->role === 'admin') {
            return;
        }
        if ($user->role === 'student') {
            abort_unless($user->student && $user->student->id === $student->id, 404);

            return;
        }
        $teacherId = $user->teacher?->id;
        abort_unless($teacherId, 403);
        $allowed = Student::whereKey($student->id)
            ->whereHas('enrollments.circle', fn ($circles) => $circles->where('teacher_id', $teacherId))
            ->exists();
        abort_unless($allowed, 404);
    }

    private function positionLabel(?array $position): string
    {
        if (! $position || empty($position['surah'])) {
            return '—';
        }

        return $position['surah'].': '.$position['ayah'].' (صفحة '.$position['page'].'، الجزء '.$position['juz'].')';
    }
}
