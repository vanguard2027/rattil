<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ClassSession extends Model
{
    use SoftDeletes;
    protected $fillable = ['circle_id', 'session_date', 'status', 'approved_by', 'approved_at'];
    protected function casts(): array { return ['session_date' => 'date', 'approved_at' => 'datetime']; }
    public function circle(): BelongsTo { return $this->belongsTo(Circle::class); }
    public function approver(): BelongsTo { return $this->belongsTo(User::class, 'approved_by'); }
    public function attendanceRecords(): HasMany { return $this->hasMany(AttendanceRecord::class); }
}
