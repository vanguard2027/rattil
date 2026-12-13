<?php

namespace App\Services;

use App\Models\AttendanceRecord;
use App\Models\Circle;
use App\Models\ClassSession;
use App\Models\MemorizationRecord;
use App\Models\Student;
use App\Models\StudentWeeklyReport;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

/**
 * Monthly reports (attendance + memorization) per student, circle or center.
 *
 * All memorization/page math reuses WeeklyReportService coverage rules:
 * approved memorization records only, revision excluded, ayah-level set
 * union (no double counting), pages credited when fully covered.
 * Attendance counts only recorded rows (approved sessions); days without
 * records are never treated as absences.
 */
class MonthlyReportService
{
    private ?bool $hasStatusColumn = null;

    /** @var array<string,int> */
    private array $expectedDaysCache = [];

    /** @var array<string,int> */
    private array $registeredSessionsCache = [];

    public function __construct(
        private readonly WeeklyReportService $weekly,
        private readonly QuranCatalog $catalog,
    ) {
    }

    /** @return array{0:Carbon,1:Carbon} [monthStart, monthEnd] */
    public function monthBounds(int $year, int $month): array
    {
        $start = Carbon::create($year, $month, 1)->startOfDay();

        return [$start, $start->copy()->endOfMonth()->endOfDay()];
    }

    /**
     * @param  Collection<int,Student>  $students
     * @return list<array<string,mixed>>
     */
    public function rowsForStudents(Collection $students, int $year, int $month): array
    {
        return $students->map(fn (Student $student) => $this->forStudent($student, $year, $month))->values()->all();
    }

    /** @return array<string,mixed> */
    public function forStudent(Student $student, int $year, int $month): array
    {
        [$monthStart, $monthEnd] = $this->monthBounds($year, $month);
        $startDate = $monthStart->toDateString();
        $endDate = $monthEnd->toDateString();

        [$present, $absent, $late, $scheduledDays] = $this->attendanceCounts($student->id, $startDate, $endDate);
        $attendanceTotal = $present + $absent + $late;

        $coverageBefore = $this->weekly->coverage($student->id, null, $startDate, exclusiveEnd: true);
        $coverageThrough = $this->weekly->coverage($student->id, null, $endDate);
        $completedBefore = $this->weekly->completedPages($coverageBefore);
        $completedThrough = $this->weekly->completedPages($coverageThrough);

        $newPages = array_values(array_diff(array_keys($completedThrough), array_keys($completedBefore)));
        sort($newPages);

        $newAyahs = 0;
        foreach (array_keys($coverageThrough) as $gid) {
            if (! isset($coverageBefore[$gid])) {
                $newAyahs++;
            }
        }

        $hasAnyRecords = $this->weekly->coverage($student->id, null, null) !== [];
        $startGid = $this->weekly->resolveStartGid($student, $coverageBefore, $hasAnyRecords);
        $endGid = $this->weekly->lastApprovedGid($coverageThrough);

        [$memorizationSessions, $revisionSessions] = $this->memorizationCounts($student->id, $startDate, $endDate);
        [$goalPages, $notes, $resultCounts, $weeklyCount] = $this->storedWeeklySummary($student->id, $startDate, $endDate);

        $enrollment = $student->activeEnrollment()->with('circle.teacher.user')->first();
        $circle = $enrollment?->circle;

        return [
            'student_id' => (int) $student->id,
            'student_name' => (string) $student->short_name,
            'student_full_name' => (string) $student->full_name,
            'national_id' => $student->national_id,
            'circle_id' => $circle?->id !== null ? (int) $circle->id : null,
            'circle_name' => $circle?->name,
            'teacher_id' => $circle?->teacher_id !== null ? (int) $circle->teacher_id : null,
            'teacher_name' => $circle?->teacher?->user?->name,
            'year' => $year,
            'month' => $month,
            'month_start' => $startDate,
            'month_end' => $endDate,
            'attendance_present' => $present,
            'attendance_absent' => $absent,
            'attendance_late' => $late,
            'attendance_total' => $attendanceTotal,
            'scheduled_days' => $scheduledDays,
            'circle_expected_days' => $circle ? $this->circleExpectedDays($circle, $year, $month) : null,
            'circle_registered_sessions' => $circle ? $this->circleRegisteredSessions($circle->id, $startDate, $endDate) : null,
            'attendance_rate' => $attendanceTotal > 0 ? round($present / $attendanceTotal * 100, 2) : null,
            'memorization_sessions' => $memorizationSessions,
            'revision_sessions' => $revisionSessions,
            'completed_pages' => $newPages,
            'completed_page_count' => count($newPages),
            'new_ayahs_count' => $newAyahs,
            'start_position' => $startGid !== null ? $this->catalog->positionFromGid($startGid) : null,
            'end_position' => $endGid !== null ? $this->catalog->positionFromGid($endGid) : null,
            'weekly_breakdown' => $this->weeklyBreakdown($student->id, $monthStart, $monthEnd),
            'weekly_reports_count' => $weeklyCount,
            'weekly_result_counts' => $resultCounts,
            'goal_pages' => $goalPages,
            'goal_achievement_percent' => $goalPages !== null && $goalPages > 0
                ? round(count($newPages) / $goalPages * 100, 2)
                : null,
            'teacher_notes' => $notes,
            'commitment_evaluation' => $this->weekly->commitmentEvaluation($present, $absent + $late),
        ];
    }

    /** Sum a list of student rows into center/circle totals. */
    public function aggregate(array $rows): array
    {
        $present = array_sum(array_column($rows, 'attendance_present'));
        $absent = array_sum(array_column($rows, 'attendance_absent'));
        $late = array_sum(array_column($rows, 'attendance_late'));
        $total = $present + $absent + $late;

        return [
            'students_count' => count($rows),
            'attendance_present' => $present,
            'attendance_absent' => $absent,
            'attendance_late' => $late,
            'attendance_total' => $total,
            'attendance_rate' => $total > 0 ? round($present / $total * 100, 2) : null,
            'memorization_sessions' => array_sum(array_column($rows, 'memorization_sessions')),
            'revision_sessions' => array_sum(array_column($rows, 'revision_sessions')),
            'completed_page_count' => array_sum(array_column($rows, 'completed_page_count')),
            'new_ayahs_count' => array_sum(array_column($rows, 'new_ayahs_count')),
        ];
    }

    /** @return array{0:int,1:int,2:int,3:int} [present, absent, late, distinct recorded days] */
    private function attendanceCounts(int $studentId, string $startDate, string $endDate): array
    {
        $rows = AttendanceRecord::query()
            ->where('attendance_records.student_id', $studentId)
            ->join('class_sessions', 'class_sessions.id', '=', 'attendance_records.class_session_id')
            ->when(Schema::hasColumn('class_sessions', 'deleted_at'), fn ($query) => $query->whereNull('class_sessions.deleted_at'))
            ->whereBetween('class_sessions.session_date', [$startDate, $endDate])
            ->selectRaw('attendance_records.status, COUNT(*) as total')
            ->groupBy('attendance_records.status')
            ->pluck('total', 'status');

        $days = AttendanceRecord::query()
            ->where('attendance_records.student_id', $studentId)
            ->join('class_sessions', 'class_sessions.id', '=', 'attendance_records.class_session_id')
            ->when(Schema::hasColumn('class_sessions', 'deleted_at'), fn ($query) => $query->whereNull('class_sessions.deleted_at'))
            ->whereBetween('class_sessions.session_date', [$startDate, $endDate])
            ->distinct()
            ->count('class_sessions.session_date');

        return [
            (int) ($rows['present'] ?? 0),
            (int) ($rows['absent'] ?? 0),
            (int) ($rows['late'] ?? 0),
            (int) $days,
        ];
    }

    /** @return array{0:int,1:int} [approved memorization records, approved revision records] */
    private function memorizationCounts(int $studentId, string $startDate, string $endDate): array
    {
        $base = MemorizationRecord::query()
            ->where('student_id', $studentId)
            ->whereBetween('recited_at', [$startDate, $endDate])
            ->when($this->hasStatusColumn(), fn ($query) => $query->where(fn ($inner) => $inner->whereNull('status')->orWhere('status', 'approved')));

        $memorization = (clone $base)
            ->where(fn ($query) => $query->whereNull('record_type')->orWhere('record_type', '')->orWhere('record_type', 'memorization'))
            ->count();
        $revision = (clone $base)->where('record_type', 'revision')->count();

        return [$memorization, $revision];
    }

    /**
     * Saturday–Friday weeks overlapping the month, clipped to month bounds.
     *
     * @return list<array{week_start:string,week_end:string,completed_page_count:int,new_ayahs_count:int}>
     */
    private function weeklyBreakdown(int $studentId, Carbon $monthStart, Carbon $monthEnd): array
    {
        $breakdown = [];
        [$cursor] = $this->weekly->weekBounds($monthStart);
        $monthEndDate = $monthEnd->toDateString();

        // Stored weekly reports (when generated) enrich each slice with its
        // minimum, progress, result and approval status — additive keys only.
        $stored = Schema::hasTable('student_weekly_reports')
            ? StudentWeeklyReport::query()
                ->where('student_id', $studentId)
                ->get()
                ->keyBy(fn (StudentWeeklyReport $report): string => $report->week_start->toDateString())
            : collect();

        while ($cursor->toDateString() <= $monthEndDate) {
            [, $weekEnd] = $this->weekly->weekBounds($cursor);
            $clipStart = $cursor->greaterThan($monthStart) ? $cursor : $monthStart;
            $clipEnd = $weekEnd->lessThan($monthEnd) ? $weekEnd : $monthEnd;

            $coverageBefore = $this->weekly->coverage($studentId, null, $clipStart->toDateString(), exclusiveEnd: true);
            $coverageThrough = $this->weekly->coverage($studentId, null, $clipEnd->toDateString());
            $before = $this->weekly->completedPages($coverageBefore);
            $through = $this->weekly->completedPages($coverageThrough);

            $newAyahs = 0;
            foreach (array_keys($coverageThrough) as $gid) {
                if (! isset($coverageBefore[$gid])) {
                    $newAyahs++;
                }
            }

            $report = $stored->get($cursor->toDateString());

            $breakdown[] = [
                'week_start' => $cursor->toDateString(),
                'week_end' => $weekEnd->toDateString(),
                'completed_page_count' => count(array_diff(array_keys($through), array_keys($before))),
                'new_ayahs_count' => $newAyahs,
                'minimum_pages' => $report?->minimum_pages,
                'progress_percent' => $report !== null ? (float) $report->progress_percent : null,
                'week_result' => $report?->week_result,
                'status' => $report?->status,
            ];

            $cursor = $cursor->copy()->addWeek();
        }

        return $breakdown;
    }

    /**
     * Summary of stored weekly reports overlapping the month.
     *
     * @return array{0:?int,1:?string,2:array<string,int>,3:int}
     *               [goal pages = sum of stored weekly minimums or null, latest teacher notes, result counts, report count]
     */
    private function storedWeeklySummary(int $studentId, string $startDate, string $endDate): array
    {
        if (! Schema::hasTable('student_weekly_reports')) {
            return [null, null, [], 0];
        }

        $reports = StudentWeeklyReport::query()
            ->where('student_id', $studentId)
            ->whereDate('week_start', '<=', $endDate)
            ->whereDate('week_end', '>=', $startDate)
            ->orderByDesc('week_start')
            ->get(['week_result', 'minimum_pages', 'teacher_notes']);

        if ($reports->isEmpty()) {
            return [null, null, [], 0];
        }

        $notes = $reports->first(fn ($report) => filled($report->teacher_notes))?->teacher_notes;

        return [
            (int) $reports->sum('minimum_pages'),
            $notes !== null ? (string) $notes : null,
            $reports->countBy('week_result')->map(fn ($count) => (int) $count)->all(),
            $reports->count(),
        ];
    }

    /**
     * Expected scheduled days of the circle inside this month only (first
     * number of the X/Y pair), from the circle's own study-days settings.
     * Weeks overlapping two months contribute only their in-month days.
     */
    private function circleExpectedDays(Circle $circle, int $year, int $month): int
    {
        $key = $circle->id.'|'.$year.'-'.$month;
        if (isset($this->expectedDaysCache[$key])) {
            return $this->expectedDaysCache[$key];
        }

        [$monthStart, $monthEnd] = $this->monthBounds($year, $month);
        $scheduled = $circle->scheduledDayNames();
        $count = 0;
        if ($scheduled !== []) {
            for ($date = $monthStart->copy(); $date->lte($monthEnd); $date->addDay()) {
                if (in_array(Circle::WEEK_DAYS[$date->dayOfWeek], $scheduled, true)) {
                    $count++;
                }
            }
        }

        return $this->expectedDaysCache[$key] = $count;
    }

    /**
     * Actually registered meetings of the circle inside this month (second
     * number of the X/Y pair): distinct class-session dates. Each session
     * counts once, in the month of its real date — never double-counted
     * across overlapping weeks/months. Archived sessions are excluded by
     * the SoftDeletes scope.
     */
    private function circleRegisteredSessions(int $circleId, string $startDate, string $endDate): int
    {
        $key = $circleId.'|'.$startDate.'|'.$endDate;
        if (isset($this->registeredSessionsCache[$key])) {
            return $this->registeredSessionsCache[$key];
        }

        $count = ClassSession::query()
            ->where('circle_id', $circleId)
            ->whereDate('session_date', '>=', $startDate)
            ->whereDate('session_date', '<=', $endDate)
            ->distinct()
            ->count('session_date');

        return $this->registeredSessionsCache[$key] = $count;
    }

    private function hasStatusColumn(): bool
    {
        return $this->hasStatusColumn ??= Schema::hasColumn('memorization_records', 'status');
    }
}
