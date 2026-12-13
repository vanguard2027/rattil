<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StudentWeeklyReport extends Model
{
    public const STATUS_IN_PROGRESS = 'in_progress';

    public const STATUS_PENDING_APPROVAL = 'pending_approval';

    public const STATUS_APPROVED = 'approved';

    public const RESULT_BELOW_MINIMUM = 'below_minimum';

    public const RESULT_MET_MINIMUM = 'met_minimum';

    public const RESULT_EXCEEDED_MINIMUM = 'exceeded_minimum';

    public const COMMITMENT_NO_SESSIONS = 'no_sessions';

    public const COMMITMENT_EXCELLENT = 'excellent';

    public const COMMITMENT_GOOD = 'good';

    public const COMMITMENT_ACCEPTABLE = 'acceptable';

    public const COMMITMENT_WEAK = 'weak';

    public const STATUS_LABELS = [
        self::STATUS_IN_PROGRESS => 'قيد المتابعة',
        self::STATUS_PENDING_APPROVAL => 'بانتظار الاعتماد',
        self::STATUS_APPROVED => 'معتمد',
    ];

    public const RESULT_LABELS = [
        self::RESULT_BELOW_MINIMUM => 'لم يحقق الحد الأدنى',
        self::RESULT_MET_MINIMUM => 'حقق الحد الأدنى',
        self::RESULT_EXCEEDED_MINIMUM => 'تجاوز الحد الأدنى',
    ];

    public const COMMITMENT_LABELS = [
        self::COMMITMENT_NO_SESSIONS => 'لا توجد جلسات مسجلة',
        self::COMMITMENT_EXCELLENT => 'ممتاز',
        self::COMMITMENT_GOOD => 'جيد',
        self::COMMITMENT_ACCEPTABLE => 'مقبول',
        self::COMMITMENT_WEAK => 'ضعيف',
    ];

    protected $fillable = [
        'student_id', 'teacher_id', 'circle_id', 'week_start', 'week_end', 'minimum_pages',
        'start_surah_number', 'start_surah', 'start_ayah', 'start_page', 'start_juz',
        'target_surah_number', 'target_surah', 'target_ayah', 'target_page', 'target_juz', 'target_page_count',
        'completed_pages', 'completed_page_count', 'new_ayahs_count', 'progress_percent', 'remaining_pages',
        'week_result', 'attendance_present_days', 'attendance_absent_days', 'commitment_evaluation',
        'teacher_notes', 'status', 'approved_by', 'approved_at',
    ];

    protected function casts(): array
    {
        return [
            'week_start' => 'date',
            'week_end' => 'date',
            'minimum_pages' => 'int',
            'start_surah_number' => 'int',
            'start_ayah' => 'int',
            'start_page' => 'int',
            'start_juz' => 'int',
            'target_surah_number' => 'int',
            'target_ayah' => 'int',
            'target_page' => 'int',
            'target_juz' => 'int',
            'target_page_count' => 'int',
            'completed_pages' => 'array',
            'completed_page_count' => 'int',
            'new_ayahs_count' => 'int',
            'progress_percent' => 'float',
            'remaining_pages' => 'int',
            'attendance_present_days' => 'int',
            'attendance_absent_days' => 'int',
            'approved_at' => 'datetime',
        ];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function teacher(): BelongsTo
    {
        return $this->belongsTo(Teacher::class)->withTrashed();
    }

    public function circle(): BelongsTo
    {
        return $this->belongsTo(Circle::class);
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function getStatusLabelAttribute(): string
    {
        return self::STATUS_LABELS[$this->status] ?? (string) $this->status;
    }

    public function getWeekResultLabelAttribute(): string
    {
        return self::RESULT_LABELS[$this->week_result] ?? (string) $this->week_result;
    }

    public function getCommitmentLabelAttribute(): string
    {
        return self::COMMITMENT_LABELS[$this->commitment_evaluation] ?? (string) $this->commitment_evaluation;
    }

    /** @return array{surah_number:int|null,surah:string|null,ayah:int|null,page:int|null,juz:int|null} */
    public function startPosition(): array
    {
        return $this->position('start');
    }

    /** @return array{surah_number:int|null,surah:string|null,ayah:int|null,page:int|null,juz:int|null} */
    public function targetPosition(): array
    {
        return $this->position('target');
    }

    public function isApproved(): bool
    {
        return $this->status === self::STATUS_APPROVED;
    }

    private function position(string $prefix): array
    {
        $surahNumber = $this->{$prefix.'_surah_number'};

        return [
            'surah_number' => $surahNumber !== null ? (int) $surahNumber : null,
            'surah' => $this->{$prefix.'_surah'},
            'ayah' => $this->{$prefix.'_ayah'} !== null ? (int) $this->{$prefix.'_ayah'} : null,
            'page' => $this->{$prefix.'_page'} !== null ? (int) $this->{$prefix.'_page'} : null,
            'juz' => $this->{$prefix.'_juz'} !== null ? (int) $this->{$prefix.'_juz'} : null,
        ];
    }
}
