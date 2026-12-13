<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MemorizationRecord extends Model
{
    use SoftDeletes;
    protected $fillable = ['student_id', 'teacher_id', 'circle_id', 'class_session_id', 'recited_at', 'record_type', 'surah', 'from_ayah', 'to_ayah', 'amount', 'notes', 'status'];
    protected $attributes = ['status' => 'approved'];
    protected function casts(): array { return ['recited_at' => 'date']; }
    public function student(): BelongsTo { return $this->belongsTo(Student::class); }
    public function teacher(): BelongsTo { return $this->belongsTo(Teacher::class)->withTrashed(); }
    public function circle(): BelongsTo { return $this->belongsTo(Circle::class); }
    public function classSession(): BelongsTo { return $this->belongsTo(ClassSession::class, 'class_session_id'); }
}
