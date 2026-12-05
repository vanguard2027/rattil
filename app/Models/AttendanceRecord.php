<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AttendanceRecord extends Model
{
    protected $fillable = ['class_session_id', 'student_id', 'status', 'note'];
    public function session(): BelongsTo { return $this->belongsTo(ClassSession::class, 'class_session_id'); }
    public function student(): BelongsTo { return $this->belongsTo(Student::class); }
    public function adjustments(): HasMany { return $this->hasMany(AttendanceAdjustment::class); }
}
