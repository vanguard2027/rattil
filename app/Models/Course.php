<?php

namespace App\Models;

use App\Models\Circle;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Course extends Model
{
    use SoftDeletes;
    public const EDUCATION_STAGES = Circle::EDUCATION_STAGES;

    protected $fillable = ['name', 'description', 'trainer_name', 'education_stage', 'starts_on', 'ends_on', 'meeting_count', 'status'];
    protected function casts(): array { return ['starts_on' => 'date', 'ends_on' => 'date']; }
    public function getEducationStageLabelAttribute(): string { return self::EDUCATION_STAGES[$this->education_stage] ?? 'غير محددة'; }
    public function enrollments(): HasMany { return $this->hasMany(CourseEnrollment::class); }
}
