<?php

namespace App\Services;

use App\Models\AttendanceRecord;
use App\Models\Circle;
use App\Models\ClassSession;
use App\Models\MemorizationRecord;
use App\Models\Student;
use App\Models\StudentWeeklyReport;
use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Single source of truth for weekly follow-up calculations (web + API;
 * the Android app only consumes the resulting reports).
 *
 * Rules implemented here:
 *  - Only approved memorization records count; revision records never count
 *    toward new memorization.
 *  - Coverage is a set union of ayahs, so overlapping / repeated recitations
 *    are never double-counted.
 *  - A page is completed only when every ayah assigned to it (Madinah mushaf
 *    pagination) is covered, and it is credited to the week in which its
 *    last uncovered ayah was recited.
 *  - Start position = the first due ayah after the student's last approved
 *    position on the reverse path, i.e. the next path ayah after the furthest
 *    covered ayah (by path order, from the coverage union — never simply the
 *    latest chronological record). When the student has no approved
 *    memorization records at all, the stored current position
 *    (current_surah/current_ayah) is used; only a student with neither
 *    records nor a stored position starts at the path beginning (An-Nas:1).
 *    (Scanning for the first uncovered ayah from the path start was wrong:
 *    any gap at the path beginning pinned every student to An-Nas:1.)
 *  - Target position = advance along the path from the start until the
 *    teacher-set weekly minimum of *newly completed* pages is reached.
 *  - Weeks are Saturday–Friday. Reports generated before this calendar
 *    change (Monday–Sunday) are never rewritten when approved; a draft
 *    legacy report overlapping a newly generated week is rebased onto the
 *    new bounds instead of creating a duplicate (see generate()).
 *  - Attendance counts only recorded attendance (records exist only for
 *    approved class sessions, including later admin corrections).
 *  - Approved reports are frozen snapshots; refresh never rewrites them.
 */
class WeeklyReportService
{
    private ?bool $hasStatusColumn = null;

    public function __construct(private readonly QuranCatalog $catalog)
    {
    }

    private function hasStatusColumn(): bool
    {
        return $this->hasStatusColumn ??= Schema::hasColumn('memorization_records', 'status');
    }

    /**
     * @return array{0:Carbon,1:Carbon} [weekStart (Saturday), weekEnd (Friday)]
     */
    public function weekBounds(CarbonInterface|string|null $anchor = null): array
    {
        $date = $anchor === null ? now() : Carbon::parse($anchor);

        // Carbon's endOfWeek(SATURDAY) returns the Saturday itself, so the
        // Friday end is derived explicitly: Saturday start + 6 days.
        $start = $date->copy()->startOfWeek(Carbon::SATURDAY)->startOfDay();

        return [
            $start,
            $start->copy()->addDays(6)->endOfDay(),
        ];
    }

    /**
     * Persist (or clear, with null) the teacher-set weekly minimum, in pages,
     * for one student. Stored on the student so it survives across weeks
     * until the teacher changes it.
     */
    public function setMinimumPages(Student $student, ?int $pages): Student
    {
        $student->update(['weekly_minimum_pages' => $pages]);

        return $student->fresh();
    }

    /**
     * Compute (without persisting) the weekly payload for a student/week.
     *
     * @return array<string,mixed>
     */
    public function compute(Student $student, CarbonInterface|string|null $anchor = null): array
    {
        [$weekStart, $weekEnd] = $this->weekBounds($anchor);
        $weekStartDate = $weekStart->toDateString();
        $weekEndDate = $weekEnd->toDateString();

        $coverageBefore = $this->coverage($student->id, null, $weekStartDate, exclusiveEnd: true);
        $coverageThrough = $this->coverage($student->id, null, $weekEndDate);

        $completedBefore = $this->completedPages($coverageBefore);
        $completedThrough = $this->completedPages($coverageThrough);

        $newPages = array_values(array_diff(array_keys($completedThrough), array_keys($completedBefore)));
        sort($newPages);
        $completedCount = count($newPages);

        $newAyahs = 0;
        foreach (array_keys($coverageThrough) as $gid) {
            if (! isset($coverageBefore[$gid])) {
                $newAyahs++;
            }
        }

        $minimum = (int) ($student->weekly_minimum_pages ?? 0);
        $startGid = $this->resolveStartGid(
            $student,
            $coverageBefore,
            $this->coverage($student->id, null, null) !== [],
        );
        [$targetGid, $targetPageCount] = $this->targetFrom($startGid, $coverageBefore, $completedBefore, $minimum);

        $startPosition = $startGid !== null ? $this->catalog->positionFromGid($startGid) : null;
        $targetPosition = $targetGid !== null ? $this->catalog->positionFromGid($targetGid) : null;

        [$present, $absent] = $this->attendanceCounts($student->id, $weekStartDate, $weekEndDate);

        $progress = $minimum > 0
            ? round($completedCount / $minimum * 100, 2)
            : 0.0;

        $result = $completedCount < $minimum
            ? StudentWeeklyReport::RESULT_BELOW_MINIMUM
            : ($completedCount > $minimum
                ? StudentWeeklyReport::RESULT_EXCEEDED_MINIMUM
                : StudentWeeklyReport::RESULT_MET_MINIMUM);

        $enrollment = $student->activeEnrollment()->with('circle')->first();

        return [
            'student_id' => (int) $student->id,
            'teacher_id' => $enrollment?->circle?->teacher_id !== null ? (int) $enrollment->circle->teacher_id : null,
            'circle_id' => $enrollment?->circle_id !== null ? (int) $enrollment->circle_id : null,
            'week_start' => $weekStartDate,
            'week_end' => $weekEndDate,
            'minimum_pages' => $minimum,
            'start_surah_number' => $startPosition['surah_number'] ?? null,
            'start_surah' => $startPosition['surah'] ?? null,
            'start_ayah' => $startPosition['ayah'] ?? null,
            'start_page' => $startPosition['page'] ?? null,
            'start_juz' => $startPosition['juz'] ?? null,
            'target_surah_number' => $targetPosition['surah_number'] ?? null,
            'target_surah' => $targetPosition['surah'] ?? null,
            'target_ayah' => $targetPosition['ayah'] ?? null,
            'target_page' => $targetPosition['page'] ?? null,
            'target_juz' => $targetPosition['juz'] ?? null,
            'target_page_count' => $targetPageCount,
            'completed_pages' => $newPages,
            'completed_page_count' => $completedCount,
            'new_ayahs_count' => $newAyahs,
            'progress_percent' => $progress,
            'remaining_pages' => max(0, $minimum - $completedCount),
            'week_result' => $result,
            'attendance_present_days' => $present,
            'attendance_absent_days' => $absent,
            'commitment_evaluation' => $this->commitmentEvaluation($present, $absent),
            'status' => $weekEnd->toDateString() < now()->toDateString()
                ? StudentWeeklyReport::STATUS_PENDING_APPROVAL
                : StudentWeeklyReport::STATUS_IN_PROGRESS,
        ];
    }

    /** Unsaved report model for live previews (board / student plan). */
    public function preview(Student $student, CarbonInterface|string|null $anchor = null): StudentWeeklyReport
    {
        $report = new StudentWeeklyReport($this->compute($student, $anchor));
        $report->setRelation('student', $student);

        return $report;
    }

    /**
     * Create or recompute the stored snapshot for student+week. Approved
     * reports are returned untouched.
     *
     * Calendar transition (Monday–Sunday → Saturday–Friday): if no report
     * exists for the new Saturday week_start, an overlapping legacy report
     * is reused instead of duplicated — approved ones are returned frozen,
     * drafts are rebased onto the new bounds with recomputed figures.
     *
     * @return array{0:StudentWeeklyReport,1:bool} [report, wasNewlyCreated]
     */
    public function generate(Student $student, CarbonInterface|string|null $anchor = null): array
    {
        [$weekStart, $weekEnd] = $this->weekBounds($anchor);

        return DB::transaction(function () use ($student, $weekStart, $weekEnd) {
            $report = StudentWeeklyReport::query()
                ->where('student_id', $student->id)
                ->whereDate('week_start', $weekStart->toDateString())
                ->lockForUpdate()
                ->first();

            $payload = $this->compute($student, $weekStart);
            $wasNew = $report === null;

            if ($wasNew) {
                $overlapping = StudentWeeklyReport::query()
                    ->where('student_id', $student->id)
                    ->whereDate('week_start', '<=', $weekEnd->toDateString())
                    ->whereDate('week_end', '>=', $weekStart->toDateString())
                    ->orderByRaw("CASE WHEN status = 'approved' THEN 0 ELSE 1 END")
                    ->orderByDesc('week_start')
                    ->lockForUpdate()
                    ->first();

                if ($overlapping !== null) {
                    if ($overlapping->isApproved()) {
                        return [$overlapping, false];
                    }
                    $report = $overlapping;
                    $wasNew = false;
                }
            }

            if ($wasNew) {
                $report = new StudentWeeklyReport($payload);
            } else {
                if ($report->isApproved()) {
                    return [$report, false];
                }
                $report->fill($payload);
            }
            $report->student_id = $student->id;
            $report->save();

            return [$report, $wasNew];
        });
    }

    /**
     * Recompute a stored report unless it is approved (frozen). Legacy
     * Monday–Sunday drafts are rebased onto Saturday–Friday bounds, unless
     * a report for the new week already exists (then the legacy draft is
     * left untouched as history).
     */
    public function refresh(StudentWeeklyReport $report): StudentWeeklyReport
    {
        if ($report->isApproved()) {
            return $report;
        }

        $student = $report->student;
        if (! $student) {
            return $report;
        }

        $payload = $this->compute($student, $report->week_start);

        if ($payload['week_start'] !== $report->week_start->toDateString()) {
            $collision = StudentWeeklyReport::query()
                ->where('student_id', $student->id)
                ->whereDate('week_start', $payload['week_start'])
                ->whereKeyNot($report->id)
                ->exists();
            if ($collision) {
                return $report;
            }
        }

        $report->fill($payload);
        $report->save();

        return $report;
    }

    /** Refresh (unless already approved) then freeze the report as approved. */
    public function approve(StudentWeeklyReport $report, User $user, ?string $teacherNotes = null): StudentWeeklyReport
    {
        if (! $report->isApproved()) {
            $this->refresh($report);
            $report->status = StudentWeeklyReport::STATUS_APPROVED;
            $report->approved_by = $user->id;
            $report->approved_at = now();
            if ($teacherNotes !== null) {
                $report->teacher_notes = $teacherNotes;
            }
            $report->save();
        } elseif ($teacherNotes !== null) {
            $report->teacher_notes = $teacherNotes;
            $report->save();
        }

        return $report;
    }

    public function commitmentEvaluation(int $present, int $absent): string
    {
        $total = $present + $absent;
        if ($total === 0) {
            return StudentWeeklyReport::COMMITMENT_NO_SESSIONS;
        }
        $ratio = $present / $total;
        if ($ratio >= 0.9) {
            return StudentWeeklyReport::COMMITMENT_EXCELLENT;
        }
        if ($ratio >= 0.75) {
            return StudentWeeklyReport::COMMITMENT_GOOD;
        }
        if ($ratio >= 0.5) {
            return StudentWeeklyReport::COMMITMENT_ACCEPTABLE;
        }

        return StudentWeeklyReport::COMMITMENT_WEAK;
    }

    /**
     * Set of covered ayah gids from approved memorization records.
     * Revision records are excluded; overlapping ranges collapse into the set.
     *
     * @return array<int,true>
     */
    public function coverage(int $studentId, ?string $fromDate, ?string $toDate, bool $exclusiveEnd = false): array
    {
        $records = MemorizationRecord::query()
            ->where('student_id', $studentId)
            // Legacy/imported rows may carry a null/empty type, which the DB
            // default defines as memorization; revision rows never count.
            ->where(fn ($query) => $query->whereNull('record_type')->orWhere('record_type', '')->orWhere('record_type', 'memorization'))
            ->when($this->hasStatusColumn(), fn ($query) => $query->where(fn ($inner) => $inner->whereNull('status')->orWhere('status', 'approved')))
            ->when($fromDate !== null, fn ($query) => $query->whereDate('recited_at', '>=', $fromDate))
            ->when($toDate !== null, fn ($query) => $exclusiveEnd
                ? $query->whereDate('recited_at', '<', $toDate)
                : $query->whereDate('recited_at', '<=', $toDate))
            ->get(['surah', 'from_ayah', 'to_ayah']);

        $set = [];
        foreach ($records as $record) {
            $surahNumber = $this->catalog->surahNumber((string) $record->surah);
            if ($surahNumber === null) {
                continue;
            }
            $maxAyah = $this->catalog->ayahCount($surahNumber);
            $from = max(1, (int) $record->from_ayah);
            $to = min($maxAyah, (int) $record->to_ayah);
            for ($ayah = $from; $ayah <= $to; $ayah++) {
                $set[$this->catalog->gid($surahNumber, $ayah)] = true;
            }
        }

        return $set;
    }

    /**
     * Map of fully-covered page number => true for a coverage set.
     *
     * @param  array<int,true>  $coverage
     * @return array<int,true>
     */
    public function completedPages(array $coverage): array
    {
        $counts = [];
        foreach (array_keys($coverage) as $gid) {
            $page = $this->catalog->pageOfGid($gid);
            if ($page !== null) {
                $counts[$page] = ($counts[$page] ?? 0) + 1;
            }
        }

        $completed = [];
        foreach ($counts as $page => $covered) {
            $range = $this->catalog->pageRange($page);
            if ($range && $covered >= $range['ayah_count']) {
                $completed[$page] = true;
            }
        }

        return $completed;
    }

    /**
     * The ayah furthest along the reverse path within a coverage set, or
     * null for an empty set. Based on actual coverage (set union), never on
     * which record happens to be latest by date.
     *
     * @param  array<int,true>  $coverage
     */
    public function lastApprovedGid(array $coverage): ?int
    {
        $last = null;
        $lastIndex = -1;
        foreach (array_keys($coverage) as $gid) {
            $index = $this->catalog->pathIndexOfGid($gid);
            if ($index !== null && $index > $lastIndex) {
                $lastIndex = $index;
                $last = $gid;
            }
        }

        return $last;
    }

    /** Next ayah gid after $gid in reverse-path order, or null at path end. */
    public function nextPathGid(int $gid): ?int
    {
        $index = $this->catalog->pathIndexOfGid($gid);

        return $index === null ? null : $this->catalog->gidAtPathIndex($index + 1);
    }

    /**
     * Student's stored position (current_surah/current_ayah) as a gid, or
     * null when unset/invalid. A missing ayah means the end of that surah.
     */
    public function currentPositionGid(Student $student): ?int
    {
        if (! $student->current_surah) {
            return null;
        }
        $surahNumber = $this->catalog->surahNumber((string) $student->current_surah);
        if ($surahNumber === null) {
            return null;
        }
        $ayah = $student->current_ayah !== null
            ? (int) $student->current_ayah
            : $this->catalog->ayahCount($surahNumber);
        if (! $this->catalog->isValidAyah($surahNumber, $ayah)) {
            return null;
        }

        return $this->catalog->gid($surahNumber, $ayah);
    }

    /**
     * Weekly start position for one student, resolved from that student's
     * own data only:
     *  1. next path ayah after the furthest approved covered ayah before the
     *     week (null when the path is exhausted);
     *  2. student has no approved memorization records at all: next path
     *     ayah after the stored current position (current_surah/current_ayah);
     *  3. otherwise the path beginning (An-Nas:1, page 604) — e.g. a student
     *     whose first approved records fall inside the reported week.
     *
     * The stored current position is never used when records exist: it is a
     * present-day field updated by every new record, so it would leak
     * in-week/future progress into a week's start position.
     *
     * @param  array<int,true>  $coverageBefore
     */
    public function resolveStartGid(Student $student, array $coverageBefore, bool $hasAnyApprovedRecords = false): ?int
    {
        if ($coverageBefore !== []) {
            $last = $this->lastApprovedGid($coverageBefore);

            return $last === null ? $this->catalog->pathStartGid() : $this->nextPathGid($last);
        }

        if (! $hasAnyApprovedRecords) {
            $currentGid = $this->currentPositionGid($student);
            if ($currentGid !== null) {
                return $this->nextPathGid($currentGid);
            }
        }

        return $this->catalog->pathStartGid();
    }

    /**
     * Walk the path from $startGid, simulating coverage, until $minimum
     * pages that were not already completed become complete.
     *
     * @param  array<int,true>  $coverageBefore
     * @param  array<int,true>  $completedBefore
     * @return array{0:?int,1:int} [target gid or null, newly-completable page count]
     */
    public function targetFrom(?int $startGid, array $coverageBefore, array $completedBefore, int $minimum): array
    {
        if ($startGid === null || $minimum <= 0) {
            return [null, 0];
        }

        $startIndex = $this->catalog->pathIndexOfGid($startGid);
        if ($startIndex === null) {
            return [null, 0];
        }

        $pageCounts = [];
        foreach (array_keys($coverageBefore) as $gid) {
            $page = $this->catalog->pageOfGid($gid);
            if ($page !== null) {
                $pageCounts[$page] = ($pageCounts[$page] ?? 0) + 1;
            }
        }

        $newlyCompleted = 0;
        for ($index = $startIndex; $index < $this->catalog->totalAyahs(); $index++) {
            $gid = $this->catalog->gidAtPathIndex($index);
            if (isset($coverageBefore[$gid])) {
                continue;
            }
            $page = $this->catalog->pageOfGid($gid);
            $pageCounts[$page] = ($pageCounts[$page] ?? 0) + 1;
            $range = $this->catalog->pageRange($page);
            if ($range && $pageCounts[$page] >= $range['ayah_count'] && ! isset($completedBefore[$page])) {
                $completedBefore[$page] = true;
                $newlyCompleted++;
                if ($newlyCompleted >= $minimum) {
                    return [$gid, $newlyCompleted];
                }
            }
        }

        return [$this->catalog->gidAtPathIndex($this->catalog->totalAyahs() - 1), $newlyCompleted];
    }

    /**
     * Expected scheduled days of a circle inside [$start, $end] (the first
     * number of the X/Y pair), derived solely from the circle's study-days
     * settings. Days are never counted as held without a real session.
     */
    public function expectedScheduledDays(Circle $circle, CarbonInterface|string $start, CarbonInterface|string $end): int
    {
        return count($circle->scheduledWeekDates($start, $end));
    }

    /**
     * Actually registered meetings (the second number of the X/Y pair):
     * distinct class-session dates recorded for the circle in the period.
     * Each session is attributed to the period containing its real date,
     * so a meeting is never counted twice across weeks/months.
     */
    public function registeredSessionsCount(?int $circleId, CarbonInterface|string $start, CarbonInterface|string $end): int
    {
        if (! $circleId) {
            return 0;
        }

        return ClassSession::query()
            ->where('circle_id', $circleId)
            ->whereDate('session_date', '>=', Carbon::parse($start)->toDateString())
            ->whereDate('session_date', '<=', Carbon::parse($end)->toDateString())
            ->distinct()
            ->count('session_date');
    }

    /** @return array{0:int,1:int} [presentDays, absentDays] in the week. */
    private function attendanceCounts(int $studentId, string $weekStart, string $weekEnd): array
    {
        $rows = AttendanceRecord::query()
            ->where('attendance_records.student_id', $studentId)
            ->join('class_sessions', 'class_sessions.id', '=', 'attendance_records.class_session_id')
            ->when(Schema::hasColumn('class_sessions', 'deleted_at'), fn ($query) => $query->whereNull('class_sessions.deleted_at'))
            ->whereBetween('class_sessions.session_date', [$weekStart, $weekEnd])
            ->selectRaw("attendance_records.status, COUNT(*) as total")
            ->groupBy('attendance_records.status')
            ->get()
            ->pluck('total', 'status');

        return [(int) ($rows['present'] ?? 0), (int) ($rows['absent'] ?? 0)];
    }
}
