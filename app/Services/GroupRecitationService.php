<?php

namespace App\Services;

use App\Models\AttendanceRecord;
use App\Models\ClassSession;
use App\Models\MemorizationRecord;
use App\Models\Student;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Group recitation inside an approved attendance session (Laravel is the
 * single source of truth, same as the weekly follow-up).
 *
 * Rules implemented here:
 *  - Only students marked present in that exact session can recite; the
 *    attendance records themselves are never modified by this flow.
 *  - The expected range starts at the first due ayah after the student's
 *    furthest approved covered ayah (reverse path 30 -> 1) through the
 *    session date, reusing WeeklyReportService::resolveStartGid() — the
 *    same rule as the weekly plan, including the stored-position fallback
 *    for students with no approved records yet.
 *  - "N pages" means: walk the reverse path from the start until N mushaf
 *    pages that were not already complete become complete (the same
 *    simulation as WeeklyReportService::targetFrom()). Only ayahs not yet
 *    covered become records, split into one MemorizationRecord per surah
 *    segment (the existing single-surah storage shape).
 *  - A teacher may override the range manually (explicit from/to
 *    surah+ayah); it is validated against the catalog and path order.
 *  - Saving is per-student and atomic: one student failing never rolls
 *    back another student's success, and a failed student can be retried
 *    without duplicating anyone. Once a student has group-recitation
 *    records for a session, re-saving is a no-op reported as
 *    "already_recorded" (records are linked via class_session_id).
 *  - The student's stored position (current_surah/current_ayah) is only
 *    updated after that student's records were created successfully.
 *  - pages = 0 means "did not recite": no record, attendance untouched.
 */
class GroupRecitationService
{
    public const STATUS_READY = 'ready';

    public const STATUS_NOT_RECITED = 'not_recited';

    public const STATUS_ALREADY_RECORDED = 'already_recorded';

    public const STATUS_SAVED = 'saved';

    public const STATUS_SKIPPED = 'skipped';

    public const STATUS_FAILED = 'failed';

    private ?bool $hasSessionColumn = null;

    public function __construct(
        private readonly QuranCatalog $catalog,
        private readonly WeeklyReportService $weekly,
    ) {
    }

    private function hasSessionColumn(): bool
    {
        return $this->hasSessionColumn ??= Schema::hasColumn('memorization_records', 'class_session_id');
    }

    /** Students marked present in this session (attendance records only). */
    public function presentStudents(ClassSession $session): Collection
    {
        return $session->attendanceRecords()
            ->where('status', 'present')
            ->with('student.user')
            ->get()
            ->map(fn (AttendanceRecord $record) => $record->student)
            ->filter()
            ->values();
    }

    public function isPresent(ClassSession $session, int $studentId): bool
    {
        return AttendanceRecord::query()
            ->where('class_session_id', $session->id)
            ->where('student_id', $studentId)
            ->where('status', 'present')
            ->exists();
    }

    public function alreadyRecorded(ClassSession $session, int $studentId): bool
    {
        if (! $this->hasSessionColumn()) {
            return false;
        }

        return MemorizationRecord::query()
            ->where('class_session_id', $session->id)
            ->where('student_id', $studentId)
            ->exists();
    }

    /**
     * @return Collection<int,Student>
     */
    public function existingRecords(ClassSession $session, int $studentId): Collection
    {
        if (! $this->hasSessionColumn()) {
            return collect();
        }

        return MemorizationRecord::query()
            ->where('class_session_id', $session->id)
            ->where('student_id', $studentId)
            ->orderBy('id')
            ->get();
    }

    /**
     * First due ayah gid for this student as of the session date: next path
     * ayah after the furthest covered ayah through that date (records
     * recited later than the session are ignored), with the weekly-plan
     * fallback chain (stored position when no approved records exist,
     * otherwise the path beginning An-Nas:1).
     */
    public function startGidFor(Student $student, string $sessionDate): ?int
    {
        $coverage = $this->weekly->coverage($student->id, null, $sessionDate);

        return $this->weekly->resolveStartGid($student, $coverage, $coverage !== []);
    }

    /**
     * Split the reverse-path range [$fromGid, $toGid] into single-surah
     * segments. When $coverage is given, already-covered ayahs are skipped
     * (auto ranges never re-record an ayah); each returned segment is a
     * list item [surah_number, surah, from_ayah, to_ayah] in path order.
     *
     * @param  array<int,true>|null  $coverage
     * @return list<array{0:int,1:string,2:int,3:int}>
     */
    public function segmentsBetween(int $fromGid, int $toGid, ?array $coverage = null): array
    {
        $fromIndex = $this->catalog->pathIndexOfGid($fromGid);
        $toIndex = $this->catalog->pathIndexOfGid($toGid);
        if ($fromIndex === null || $toIndex === null || $toIndex < $fromIndex) {
            return [];
        }

        $segments = [];
        $open = null;
        for ($index = $fromIndex; $index <= $toIndex; $index++) {
            $gid = $this->catalog->gidAtPathIndex($index);
            if ($gid === null) {
                break;
            }
            if ($coverage !== null && isset($coverage[$gid])) {
                $open = null;
                continue;
            }
            $surahAyah = $this->catalog->surahAyahFromGid($gid);
            if ($surahAyah === null) {
                $open = null;
                continue;
            }
            [$surahNumber, $ayah] = $surahAyah;
            if ($open !== null && $open[0] === $surahNumber && $open[3] === $ayah - 1) {
                $open[3] = $ayah;
                continue;
            }
            if ($open !== null) {
                $segments[] = $open;
            }
            $open = [$surahNumber, $this->catalog->surahName($surahNumber), $ayah, $ayah];
        }
        if ($open !== null) {
            $segments[] = $open;
        }

        return $segments;
    }

    /**
     * Human-readable description of a path range.
     *
     * @return array{from:array|null,to:array|null,ayah_count:int,pages_touched:list<int>,juz_from:?int,juz_to:?int}
     */
    public function describeRange(int $fromGid, int $toGid): array
    {
        $pages = [];
        $fromIndex = $this->catalog->pathIndexOfGid($fromGid);
        $toIndex = $this->catalog->pathIndexOfGid($toGid);
        if ($fromIndex !== null && $toIndex !== null) {
            for ($index = $fromIndex; $index <= $toIndex; $index++) {
                $gid = $this->catalog->gidAtPathIndex($index);
                $page = $gid === null ? null : $this->catalog->pageOfGid($gid);
                if ($page !== null) {
                    $pages[$page] = true;
                }
            }
        }
        $touched = array_keys($pages);
        sort($touched);

        $from = $this->catalog->positionFromGid($fromGid);
        $to = $this->catalog->positionFromGid($toGid);

        return [
            'from' => $from,
            'to' => $to,
            'ayah_count' => ($toIndex !== null && $fromIndex !== null) ? max(0, $toIndex - $fromIndex + 1) : 0,
            'pages_touched' => $touched,
            'juz_from' => $from['juz'] ?? null,
            'juz_to' => $to['juz'] ?? null,
        ];
    }

    /**
     * Resolve the effective range for one student.
     *
     * @param  array{from_surah_number:int,from_ayah:int,to_surah_number:int,to_ayah:int}|null  $manual
     * @return array{from_gid:int,to_gid:int,segments:list<array>,manual:bool,pages:int}|null
     */
    public function resolveRange(Student $student, string $sessionDate, int $pages, ?array $manual = null): ?array
    {
        if ($manual !== null) {
            [$fromGid, $toGid] = $this->manualGids($manual);

            return [
                'from_gid' => $fromGid,
                'to_gid' => $toGid,
                'segments' => $this->segmentsBetween($fromGid, $toGid),
                'manual' => true,
                'pages' => $pages,
            ];
        }

        if ($pages <= 0) {
            return null;
        }

        $coverage = $this->weekly->coverage($student->id, null, $sessionDate);
        $completed = $this->weekly->completedPages($coverage);
        $startGid = $this->weekly->resolveStartGid($student, $coverage, $coverage !== []);
        if ($startGid === null) {
            return null;
        }

        [$targetGid] = $this->weekly->targetFrom($startGid, $coverage, $completed, $pages);
        if ($targetGid === null) {
            return null;
        }

        return [
            'from_gid' => $startGid,
            'to_gid' => $targetGid,
            'segments' => $this->segmentsBetween($startGid, $targetGid, $coverage),
            'manual' => false,
            'pages' => $pages,
        ];
    }

    /**
     * Validate a manual range and return [fromGid, toGid].
     *
     * @param  array<string,mixed>  $manual
     * @return array{0:int,1:int}
     */
    public function manualGids(array $manual): array
    {
        $fromSurah = (int) ($manual['from_surah_number'] ?? 0);
        $fromAyah = (int) ($manual['from_ayah'] ?? 0);
        $toSurah = (int) ($manual['to_surah_number'] ?? 0);
        $toAyah = (int) ($manual['to_ayah'] ?? 0);

        if (! $this->catalog->isValidAyah($fromSurah, $fromAyah) || ! $this->catalog->isValidAyah($toSurah, $toAyah)) {
            throw ValidationException::withMessages(['range' => 'النطاق اليدوي غير صحيح: تأكد من رقم السورة والآية.']);
        }

        $fromGid = $this->catalog->gid($fromSurah, $fromAyah);
        $toGid = $this->catalog->gid($toSurah, $toAyah);
        $fromIndex = $this->catalog->pathIndexOfGid($fromGid);
        $toIndex = $this->catalog->pathIndexOfGid($toGid);
        if ($fromIndex === null || $toIndex === null || $toIndex < $fromIndex) {
            throw ValidationException::withMessages(['range' => 'نهاية النطاق يجب أن تكون بعد بدايته في مسار الحفظ.']);
        }

        return [$fromGid, $toGid];
    }

    /**
     * Preview (no writes) for one student in a session.
     *
     * @param  array<string,mixed>|null  $manual
     * @return array<string,mixed>
     */
    public function previewFor(ClassSession $session, Student $student, int $pages = 1, ?array $manual = null): array
    {
        $base = ['student_id' => (int) $student->id];
        $sessionDate = $session->session_date->toDateString();

        if ($this->alreadyRecorded($session, $student->id)) {
            return $base + [
                'status' => self::STATUS_ALREADY_RECORDED,
                'pages' => $pages,
                'range' => $this->recordedRange($session, $student->id),
                'message' => 'تم تسجيل تسميع هذا الطالب في هذه الحصة مسبقًا.',
            ];
        }

        if (! $this->isPresent($session, $student->id)) {
            return $base + [
                'status' => self::STATUS_FAILED,
                'pages' => $pages,
                'range' => null,
                'message' => 'الطالب ليس حاضرًا في سجل هذه الحصة.',
            ];
        }

        if ($pages <= 0 && $manual === null) {
            return $base + [
                'status' => self::STATUS_NOT_RECITED,
                'pages' => 0,
                'range' => null,
                'message' => 'لم يسمّع.',
            ];
        }

        try {
            $resolved = $this->resolveRange($student, $sessionDate, $pages, $manual);
        } catch (ValidationException $exception) {
            return $base + [
                'status' => self::STATUS_FAILED,
                'pages' => $pages,
                'range' => null,
                'message' => collect($exception->errors())->flatten()->first() ?: 'النطاق غير صحيح.',
            ];
        }

        if ($resolved === null || $resolved['segments'] === []) {
            return $base + [
                'status' => self::STATUS_FAILED,
                'pages' => $pages,
                'range' => null,
                'message' => 'لا يوجد نطاق جديد متاح لهذا الطالب (ربما أكمل المسار كاملًا).',
            ];
        }

        return $base + [
            'status' => self::STATUS_READY,
            'pages' => $pages,
            'manual' => $resolved['manual'],
            'range' => $this->describeRange($resolved['from_gid'], $resolved['to_gid']),
            'segments' => $resolved['segments'],
            'message' => 'جاهز للتسميع.',
        ];
    }

    /**
     * Default preview (1 page) for every present student — used to render
     * the attendance page cards. Keyed by student_id.
     *
     * @return array<int,array<string,mixed>>
     */
    public function previewForSession(ClassSession $session): array
    {
        $previews = [];
        foreach ($this->presentStudents($session) as $student) {
            $previews[(int) $student->id] = $this->previewFor($session, $student, 1);
        }

        return $previews;
    }

    /**
     * Save one student's group recitation. Never touches attendance.
     * Per-student failures are returned, not thrown, so other students in
     * the same request still succeed.
     *
     * @param  array<string,mixed>|null  $manual
     * @return array<string,mixed>
     */
    public function saveFor(ClassSession $session, Student $student, int $pages = 1, ?array $manual = null): array
    {
        $base = ['student_id' => (int) $student->id];
        $sessionDate = $session->session_date->toDateString();

        if (! $this->isPresent($session, $student->id)) {
            return $base + [
                'status' => self::STATUS_FAILED,
                'pages' => $pages,
                'message' => 'الطالب ليس حاضرًا في سجل هذه الحصة.',
            ];
        }

        if ($pages <= 0 && $manual === null) {
            return $base + [
                'status' => self::STATUS_SKIPPED,
                'pages' => 0,
                'message' => 'لم يسمّع.',
            ];
        }

        try {
            return DB::transaction(function () use ($session, $student, $pages, $manual, $sessionDate, $base) {
                $circle = $session->circle;
                if ($circle === null || ! $circle->teacher_id) {
                    throw ValidationException::withMessages(['teacher' => 'لا يوجد محفّظ مرتبط بحلقة هذه الحصة.']);
                }

                $locked = Student::query()->whereKey($student->id)->lockForUpdate()->firstOrFail();
                if ($this->alreadyRecorded($session, $student->id)) {
                    return $base + [
                        'status' => self::STATUS_ALREADY_RECORDED,
                        'pages' => $pages,
                        'range' => $this->recordedRange($session, $student->id),
                        'message' => 'تم تسجيل تسميع هذا الطالب في هذه الحصة مسبقًا.',
                    ];
                }

                $resolved = $this->resolveRange($locked, $sessionDate, $pages, $manual);
                if ($resolved === null || $resolved['segments'] === []) {
                    throw ValidationException::withMessages(['range' => 'لا يوجد نطاق جديد متاح لهذا الطالب (ربما أكمل المسار كاملًا).']);
                }

                $describe = $this->describeRange($resolved['from_gid'], $resolved['to_gid']);
                $touched = count($describe['pages_touched']);
                $amount = $touched > 0 ? $touched.' '.($touched === 1 ? 'صفحة' : 'صفحات') : null;

                foreach ($resolved['segments'] as [$surahNumber, $surahName, $fromAyah, $toAyah]) {
                    $attributes = [
                        'student_id' => $locked->id,
                        'teacher_id' => (int) $circle->teacher_id,
                        'circle_id' => $circle->id,
                        'recited_at' => $sessionDate,
                        'record_type' => 'memorization',
                        'surah' => $surahName,
                        'from_ayah' => $fromAyah,
                        'to_ayah' => $toAyah,
                        'amount' => $amount,
                        'notes' => 'تسميع جماعي من سجل حضور '.$sessionDate,
                    ];
                    // Only send the session link when the migration has run;
                    // including the key with null still breaks the insert
                    // on databases where the column does not exist yet.
                    if ($this->hasSessionColumn()) {
                        $attributes['class_session_id'] = $session->id;
                    }
                    MemorizationRecord::create($attributes);
                }

                $endPosition = $this->catalog->positionFromGid($resolved['to_gid']);
                if ($endPosition !== null) {
                    $locked->update([
                        'current_surah' => $endPosition['surah'],
                        'current_ayah' => $endPosition['ayah'],
                    ]);
                }

                return $base + [
                    'status' => self::STATUS_SAVED,
                    'pages' => $pages,
                    'manual' => $resolved['manual'],
                    'range' => $describe,
                    'segments_count' => count($resolved['segments']),
                    'message' => 'تم حفظ تسميع الطالب.',
                ];
            });
        } catch (ValidationException $exception) {
            return $base + [
                'status' => self::STATUS_FAILED,
                'pages' => $pages,
                'message' => collect($exception->errors())->flatten()->first() ?: 'بيانات غير صحيحة.',
            ];
        } catch (Throwable $exception) {
            Log::error('Group recitation save failed', [
                'session_id' => $session->id,
                'student_id' => $student->id,
                'error' => $exception->getMessage(),
            ]);

            return $base + [
                'status' => self::STATUS_FAILED,
                'pages' => $pages,
                'message' => 'تعذر حفظ سجل هذا الطالب. يمكنك إعادة المحاولة.',
            ];
        }
    }

    /**
     * Display summary for the approved-session page: for every present
     * student, the old memorization position (before this session), the
     * position reached in this session's recitation, and whether the
     * student actually recited. Only approved memorization records count
     * (linked to this session, or legacy same-day/circle records that
     * predate the session link); presence alone never marks a student as
     * recited, and nothing is invented or written here.
     *
     * @return list<array{student:Student,recited:bool,old_position:array|null,reached_position:array|null}>
     */
    public function recitationSummaryForSession(ClassSession $session): array
    {
        $sessionDate = $session->session_date->toDateString();
        $summary = [];

        foreach ($this->presentStudents($session) as $student) {
            $records = $this->approvedSessionRecords($session, (int) $student->id);

            $coverage = $this->weekly->coverage((int) $student->id, null, $sessionDate);
            foreach ($records as $record) {
                $surahNumber = $this->catalog->surahNumber((string) $record->surah);
                if ($surahNumber === null) {
                    continue;
                }
                $fromIndex = $this->catalog->pathIndexOfGid($this->catalog->gid($surahNumber, (int) $record->from_ayah));
                $toIndex = $this->catalog->pathIndexOfGid($this->catalog->gid($surahNumber, (int) $record->to_ayah));
                if ($fromIndex === null || $toIndex === null) {
                    continue;
                }
                for ($index = $fromIndex; $index <= $toIndex; $index++) {
                    $gid = $this->catalog->gidAtPathIndex($index);
                    if ($gid !== null) {
                        unset($coverage[$gid]);
                    }
                }
            }

            $oldGid = $this->weekly->resolveStartGid($student, $coverage, $coverage !== []);

            $reachedPosition = null;
            if ($records->isNotEmpty()) {
                $fromIndex = null;
                $toIndex = null;
                foreach ($records as $record) {
                    $surahNumber = $this->catalog->surahNumber((string) $record->surah);
                    if ($surahNumber === null) {
                        continue;
                    }
                    $recordFrom = $this->catalog->pathIndexOfGid($this->catalog->gid($surahNumber, (int) $record->from_ayah));
                    $recordTo = $this->catalog->pathIndexOfGid($this->catalog->gid($surahNumber, (int) $record->to_ayah));
                    if ($recordFrom !== null && $recordTo !== null) {
                        $fromIndex = $fromIndex === null ? $recordFrom : min($fromIndex, $recordFrom);
                        $toIndex = $toIndex === null ? $recordTo : max($toIndex, $recordTo);
                    }
                }
                if ($toIndex !== null) {
                    $reachedGid = $this->catalog->gidAtPathIndex($toIndex);
                    $reachedPosition = $reachedGid !== null ? $this->catalog->positionFromGid($reachedGid) : null;
                }
            }

            $summary[] = [
                'student' => $student,
                'recited' => $records->isNotEmpty(),
                'old_position' => $oldGid !== null ? $this->catalog->positionFromGid($oldGid) : null,
                'reached_position' => $reachedPosition,
            ];
        }

        return $summary;
    }

    /** Approved memorization records belonging to this session for one student. */
    private function approvedSessionRecords(ClassSession $session, int $studentId): Collection
    {
        return MemorizationRecord::query()
            ->where('student_id', $studentId)
            ->where(fn ($query) => $query->whereNull('record_type')->orWhere('record_type', '')->orWhere('record_type', 'memorization'))
            ->whereDate('recited_at', $session->session_date->toDateString())
            ->when(Schema::hasColumn('memorization_records', 'status'), fn ($query) => $query->where(fn ($inner) => $inner->whereNull('status')->orWhere('status', 'approved')))
            ->where(function ($query) use ($session) {
                if ($this->hasSessionColumn()) {
                    $query->where('class_session_id', $session->id)
                        ->orWhere(fn ($legacy) => $legacy->whereNull('class_session_id')
                            ->where(fn ($circle) => $circle->where('circle_id', $session->circle_id)->orWhereNull('circle_id')));
                } else {
                    $query->where('circle_id', $session->circle_id);
                }
            })
            ->orderBy('id')
            ->get();
    }

    /** Describe the already-saved group-recitation range for a student. */
    private function recordedRange(ClassSession $session, int $studentId): ?array
    {
        $records = $this->existingRecords($session, $studentId);
        if ($records->isEmpty()) {
            return null;
        }

        $fromIndex = null;
        $toIndex = null;
        $segments = [];
        foreach ($records as $record) {
            $surahNumber = $this->catalog->surahNumber((string) $record->surah);
            if ($surahNumber === null) {
                continue;
            }
            $segments[] = [$surahNumber, $this->catalog->surahName($surahNumber), (int) $record->from_ayah, (int) $record->to_ayah];
            $recordFrom = $this->catalog->pathIndexOfGid($this->catalog->gid($surahNumber, (int) $record->from_ayah));
            $recordTo = $this->catalog->pathIndexOfGid($this->catalog->gid($surahNumber, (int) $record->to_ayah));
            if ($recordFrom !== null && $recordTo !== null) {
                $fromIndex = $fromIndex === null ? $recordFrom : min($fromIndex, $recordFrom);
                $toIndex = $toIndex === null ? $recordTo : max($toIndex, $recordTo);
            }
        }

        if ($fromIndex === null || $toIndex === null) {
            return null;
        }

        $fromGid = $this->catalog->gidAtPathIndex($fromIndex);
        $toGid = $this->catalog->gidAtPathIndex($toIndex);
        if ($fromGid === null || $toGid === null) {
            return null;
        }

        return $this->describeRange($fromGid, $toGid) + ['segments' => $segments];
    }
}
