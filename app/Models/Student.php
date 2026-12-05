<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Student extends Model
{
    use SoftDeletes;

    protected $fillable = ['user_id', 'phone', 'guardian_phone', 'education_stage', 'current_surah', 'current_ayah', 'tested_juz', 'birth_date', 'notes'];
    protected function casts(): array { return ['birth_date' => 'date', 'tested_juz' => 'array']; }

    public function user(): BelongsTo { return $this->belongsTo(User::class); }
    public function enrollments(): HasMany { return $this->hasMany(CircleEnrollment::class); }
    public function courseEnrollments(): HasMany { return $this->hasMany(CourseEnrollment::class); }
    public function attendanceRecords(): HasMany { return $this->hasMany(AttendanceRecord::class); }
    public function memorizationRecords(): HasMany { return $this->hasMany(MemorizationRecord::class); }

    public function activeEnrollment(): HasMany
    {
        return $this->enrollments()->where('status', 'active')->whereNull('ended_at');
    }
}
