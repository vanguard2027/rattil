<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CourseEnrollment extends Model
{
    protected $fillable = ['course_id', 'student_id', 'enrolled_at', 'status'];
    protected function casts(): array { return ['enrolled_at' => 'date']; }
    public function course(): BelongsTo { return $this->belongsTo(Course::class); }
    public function student(): BelongsTo { return $this->belongsTo(Student::class)->withTrashed(); }
}
