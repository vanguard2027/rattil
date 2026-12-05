<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CircleEnrollment extends Model
{
    protected $fillable = ['student_id', 'circle_id', 'started_at', 'ended_at', 'status', 'created_by'];
    protected function casts(): array { return ['started_at' => 'date', 'ended_at' => 'date']; }
    public function student(): BelongsTo { return $this->belongsTo(Student::class)->withTrashed(); }
    public function circle(): BelongsTo { return $this->belongsTo(Circle::class); }
}
