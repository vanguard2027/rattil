<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MemorizationRecord extends Model
{
    protected $fillable = ['student_id', 'teacher_id', 'circle_id', 'recited_at', 'record_type', 'surah', 'from_ayah', 'to_ayah', 'amount', 'notes'];
    protected function casts(): array { return ['recited_at' => 'date']; }
    public function student(): BelongsTo { return $this->belongsTo(Student::class); }
    public function teacher(): BelongsTo { return $this->belongsTo(Teacher::class)->withTrashed(); }
    public function circle(): BelongsTo { return $this->belongsTo(Circle::class); }
}
