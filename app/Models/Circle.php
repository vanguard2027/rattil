<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Circle extends Model
{
    use SoftDeletes;

    public const EDUCATION_STAGES = ['primary' => 'ابتدائي', 'intermediate' => 'إعدادي', 'secondary' => 'ثانوي'];
    public const WEEK_DAYS = ['الأحد', 'الاثنين', 'الثلاثاء', 'الأربعاء', 'الخميس', 'الجمعة', 'السبت'];

    protected $fillable = ['name', 'teacher_id', 'education_stage', 'study_days', 'is_active', 'notes'];
    protected function casts(): array { return ['is_active' => 'boolean']; }

    public function getEducationStageLabelAttribute(): string { return self::EDUCATION_STAGES[$this->education_stage] ?? 'غير محددة'; }

    public function scopeOrderedByEducationStage(Builder $query): Builder
    {
        return $query->orderByRaw("CASE education_stage WHEN 'primary' THEN 1 WHEN 'intermediate' THEN 2 WHEN 'secondary' THEN 3 ELSE 4 END")->orderBy('name');
    }

    public function teacher(): BelongsTo { return $this->belongsTo(Teacher::class)->withTrashed(); }
    public function enrollments(): HasMany { return $this->hasMany(CircleEnrollment::class); }
    public function sessions(): HasMany { return $this->hasMany(ClassSession::class); }
    public function memorizationRecords(): HasMany { return $this->hasMany(MemorizationRecord::class); }
}
