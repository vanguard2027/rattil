<?php

namespace App\Services;

use App\Models\AttendanceRecord;
use App\Models\Circle;
use App\Models\CircleEnrollment;
use App\Models\MemorizationRecord;
use App\Models\StudentWeeklyReport;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Dataset for the circles PDF export (admin only).
 *
 * Scopes to a single circle or the whole center, with an optional period
 * applied to attendance / memorization / weekly-follow-up records
 * (enrollments are matched by overlap with the period). Passwords and
 * authentication data are never selected.
 */
class CircleExportService
{
    /** Exportable section keys, in display order. */
    public const SECTION_KEYS = ['circles', 'teachers', 'students', 'attendance', 'memorization', 'weekly'];

    private ?bool $hasSessionColumn = null;

    private const ATTENDANCE_LABELS = [
        'present' => 'حاضر',
        'absent' => 'غائب',
        'late' => 'متأخر',
    ];

    /**
     * @param  list<string>|null  $sections  Section keys to include (null = all).
     * @return array{title:string,period:string,circle:?Circle,sections:list<array{title:string,headers:list<string>,rows:list<list<mixed>>}>}
     */
    public function dataset(string $scope, ?int $circleId, ?string $from, ?string $to, ?array $sections = null): array
    {
        $circles = Circle::query()
            ->with(['teacher.user'])
            ->withCount(['enrollments as active_students_count' => fn ($query) => $query->where('status', 'active')->whereNull('ended_at')])
            ->when($scope === 'circle', fn ($query) => $query->whereKey($circleId))
            ->orderBy('name')
            ->get();

        $circleIds = $circles->pluck('id')->all();
        $circle = $scope === 'circle' ? $circles->first() : null;

        $selected = $sections === null
            ? self::SECTION_KEYS
            : array_values(array_intersect(self::SECTION_KEYS, $sections));

        $builders = [
            'circles' => fn () => $this->circlesSection($circles),
            'teachers' => fn () => $this->teachersSection($circles),
            'students' => fn () => $this->studentsSection($circleIds, $from, $to),
            'attendance' => fn () => $this->attendanceSection($circleIds, $from, $to),
            'memorization' => fn () => $this->memorizationSection($circleIds, $from, $to),
            'weekly' => fn () => $this->weeklySection($circleIds, $from, $to),
        ];

        return [
            'title' => $scope === 'circle' && $circle
                ? 'تصدير حلقة: '.$circle->name
                : 'تصدير جميع حلقات المركز',
            'period' => $this->periodLabel($from, $to),
            'circle' => $circle,
            'sections' => array_values(array_map(fn (string $key) => $builders[$key](), $selected)),
        ];
    }

    private function periodLabel(?string $from, ?string $to): string
    {
        if ($from && $to) {
            return $from.' إلى '.$to;
        }
        if ($from) {
            return 'من '.$from;
        }
        if ($to) {
            return 'حتى '.$to;
        }

        return 'كل الفترات المسجلة';
    }

    /** @param  \Illuminate\Support\Collection<int,Circle>  $circles */
    private function circlesSection($circles): array
    {
        return [
            'title' => 'الحلقات',
            'headers' => ['الحلقة', 'المرحلة', 'المحفّظ', 'أيام الدوام', 'عدد الطلاب النشطين', 'الحالة', 'ملاحظات'],
            'rows' => $circles->map(fn (Circle $circle) => [
                $circle->name,
                $circle->education_stage_label,
                $circle->teacher?->full_name ?: ($circle->teacher?->user?->name ?? 'غير مسندة'),
                $circle->scheduledDayNames() ? implode('، ', $circle->scheduledDayNames()) : ($circle->study_days ?: ''),
                $circle->active_students_count,
                $circle->is_active ? 'نشطة' : 'متوقفة',
                $circle->notes ?? '',
            ])->all(),
        ];
    }

    /** @param  \Illuminate\Support\Collection<int,Circle>  $circles */
    private function teachersSection($circles): array
    {
        $teachers = $circles->map(fn (Circle $circle) => $circle->teacher)
            ->filter()
            ->unique('id')
            ->sortBy(fn ($teacher) => $teacher->full_name ?: '')
            ->values();

        $circleNamesByTeacher = $circles->groupBy('teacher_id');

        return [
            'title' => 'المحفّظون',
            'headers' => ['الاسم الرباعي', 'رقم الهوية', 'الهاتف', 'المؤهل', 'تاريخ الميلاد', 'الحلقات', 'ملاحظات'],
            'rows' => $teachers->map(fn ($teacher) => [
                $teacher->full_name,
                $teacher->national_id ?? '',
                $teacher->phone ?? '',
                $teacher->qualification ?? '',
                $teacher->birth_date?->toDateString() ?? '',
                ($circleNamesByTeacher->get($teacher->id) ?? collect())->pluck('name')->implode('، '),
                $teacher->notes ?? '',
            ])->all(),
        ];
    }

    private function studentsSection(array $circleIds, ?string $from, ?string $to): array
    {
        $enrollments = CircleEnrollment::query()
            ->with(['student.user', 'circle'])
            ->whereIn('circle_id', $circleIds ?: [0])
            ->when($to, fn ($query) => $query->where(fn ($q) => $q->whereNull('started_at')->orWhereDate('started_at', '<=', $to)))
            ->when($from, fn ($query) => $query->where(fn ($q) => $q->whereNull('ended_at')->orWhereDate('ended_at', '>=', $from)))
            ->orderBy('circle_id')
            ->orderBy('started_at')
            ->limit(10000)
            ->get()
            ->sortBy([
                fn ($enrollment) => $enrollment->circle?->name ?? '',
                fn ($enrollment) => $enrollment->student?->first_name ?? '',
                fn ($enrollment) => $enrollment->student?->family_name ?? '',
            ])
            ->values();

        return [
            'title' => 'الطلاب',
            'headers' => ['الاسم الرباعي', 'رقم الهوية', 'الحلقة', 'الهاتف', 'هاتف ولي الأمر', 'الحد الأدنى الأسبوعي (صفحة)', 'الحالة', 'تاريخ الالتحاق', 'تاريخ الانتهاء'],
            'rows' => $enrollments->map(fn (CircleEnrollment $enrollment) => [
                $enrollment->student?->full_name ?? '',
                $enrollment->student?->national_id ?? '',
                $enrollment->circle?->name ?? '',
                $enrollment->student?->phone ?? '',
                $enrollment->student?->guardian_phone ?? '',
                $enrollment->student?->weekly_minimum_pages ?: '',
                $enrollment->status,
                $enrollment->started_at?->toDateString() ?? '',
                $enrollment->ended_at?->toDateString() ?? '',
            ])->all(),
        ];
    }

    private function attendanceSection(array $circleIds, ?string $from, ?string $to): array
    {
        $records = AttendanceRecord::query()
            ->with(['student.user', 'session.circle'])
            ->whereHas('session', function ($query) use ($circleIds, $from, $to) {
                $query->whereIn('circle_id', $circleIds ?: [0])
                    ->when($from, fn ($q) => $q->whereDate('session_date', '>=', $from))
                    ->when($to, fn ($q) => $q->whereDate('session_date', '<=', $to));
            })
            ->orderBy('class_session_id')
            ->orderBy('id')
            ->limit(10000)
            ->get()
            ->sortBy([
                fn ($record) => $record->session?->session_date?->toDateString() ?? '',
                fn ($record) => $record->session?->circle?->name ?? '',
                fn ($record) => $record->student?->short_name ?? '',
            ])
            ->values();

        return [
            'title' => 'الحضور والغياب',
            'headers' => ['التاريخ', 'الحلقة', 'الطالب', 'الحالة', 'ملاحظة'],
            'rows' => $records->map(fn (AttendanceRecord $record) => [
                $record->session?->session_date?->toDateString() ?? '',
                $record->session?->circle?->name ?? '',
                $record->student?->short_name ?? '',
                self::ATTENDANCE_LABELS[$record->status] ?? $record->status,
                $record->note ?? '',
            ])->all(),
        ];
    }

    private function memorizationSection(array $circleIds, ?string $from, ?string $to): array
    {
        // Legacy rows (and rows saved by admins without picking a circle)
        // carry circle_id = NULL, so scoping must also match through the
        // student's enrollments in the exported circles and through the
        // linked class session — otherwise real records silently vanish.
        $records = MemorizationRecord::query()
            ->with(['student.user', 'student.enrollments.circle', 'circle', 'teacher.user', 'classSession.circle'])
            ->where(function ($query) use ($circleIds) {
                $query->whereIn('memorization_records.circle_id', $circleIds ?: [0])
                    ->orWhereExists(function ($sub) use ($circleIds) {
                        $sub->select(DB::raw('1'))
                            ->from('circle_enrollments')
                            ->whereColumn('circle_enrollments.student_id', 'memorization_records.student_id')
                            ->whereIn('circle_enrollments.circle_id', $circleIds ?: [0]);
                    });

                if ($this->hasSessionColumn()) {
                    $query->orWhereExists(function ($sub) use ($circleIds) {
                        $sub->select(DB::raw('1'))
                            ->from('class_sessions')
                            ->whereColumn('class_sessions.id', 'memorization_records.class_session_id')
                            ->whereIn('class_sessions.circle_id', $circleIds ?: [0]);
                    });
                }
            })
            ->when($from, fn ($query) => $query->whereDate('recited_at', '>=', $from))
            ->when($to, fn ($query) => $query->whereDate('recited_at', '<=', $to))
            ->orderBy('recited_at')
            ->orderBy('id')
            ->limit(10000)
            ->get();

        $circleName = function (MemorizationRecord $record) use ($circleIds): string {
            if ($record->circle?->name) {
                return $record->circle->name;
            }
            if ($record->classSession?->circle?->name) {
                return $record->classSession->circle->name;
            }
            $enrollment = $record->student?->enrollments
                ->first(fn ($enrollment) => in_array((int) $enrollment->circle_id, $circleIds, true));

            return $enrollment?->circle?->name ?? '';
        };

        return [
            'title' => 'الحفظ والتسميع',
            'headers' => ['التاريخ', 'الطالب', 'الحلقة', 'المحفّظ', 'النوع', 'من آية', 'إلى آية', 'المقدار', 'الحالة', 'ملاحظات'],
            'rows' => $records->map(fn (MemorizationRecord $record) => [
                $record->recited_at?->toDateString() ?? '',
                $record->student?->short_name ?? '',
                $circleName($record),
                $record->teacher?->full_name ?: ($record->teacher?->user?->name ?? ''),
                ($record->record_type ?? 'memorization') === 'revision' ? 'مراجعة' : 'حفظ جديد',
                $record->surah ? $record->surah.': '.$record->from_ayah : $record->from_ayah,
                $record->to_ayah,
                $record->amount ?? '',
                $record->status === 'approved' ? 'معتمد' : $record->status,
                $record->notes ?? '',
            ])->all(),
        ];
    }

    private function weeklySection(array $circleIds, ?string $from, ?string $to): array
    {
        $headers = ['الطالب', 'الحلقة', 'من', 'إلى', 'الحد الأدنى (صفحة)', 'المنجز (صفحة)', 'الصفحات المكتملة', 'نسبة الإنجاز %', 'المتبقي', 'النتيجة', 'الحضور / الغياب', 'الالتزام', 'الحالة'];

        if (! Schema::hasTable('student_weekly_reports')) {
            return ['title' => 'المتابعة الأسبوعية', 'headers' => $headers, 'rows' => []];
        }

        $reports = StudentWeeklyReport::query()
            ->with(['student.user', 'circle'])
            ->whereIn('circle_id', $circleIds ?: [0])
            ->when($from, fn ($query) => $query->whereDate('week_end', '>=', $from))
            ->when($to, fn ($query) => $query->whereDate('week_start', '<=', $to))
            ->orderBy('week_start')
            ->orderBy('id')
            ->limit(10000)
            ->get();

        return [
            'title' => 'المتابعة الأسبوعية',
            'headers' => $headers,
            'rows' => $reports->map(fn (StudentWeeklyReport $report) => [
                $report->student?->short_name ?? '',
                $report->circle?->name ?? '',
                $report->week_start?->toDateString() ?? '',
                $report->week_end?->toDateString() ?? '',
                $report->minimum_pages > 0 ? $report->minimum_pages : '',
                $report->completed_page_count,
                $report->completed_pages ? implode(', ', $report->completed_pages) : '',
                number_format((float) $report->progress_percent, 1),
                $report->remaining_pages,
                $report->week_result_label,
                $report->attendance_present_days.' / '.$report->attendance_absent_days,
                $report->commitment_label,
                $report->status_label,
            ])->all(),
        ];
    }

    private function hasSessionColumn(): bool
    {
        return $this->hasSessionColumn ??= Schema::hasColumn('memorization_records', 'class_session_id');
    }
}
