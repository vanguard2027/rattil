<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AttendanceAdjustment extends Model
{
    protected $fillable = ['attendance_record_id', 'old_status', 'new_status', 'reason', 'changed_by'];
    public function record(): BelongsTo { return $this->belongsTo(AttendanceRecord::class, 'attendance_record_id'); }
    public function editor(): BelongsTo { return $this->belongsTo(User::class, 'changed_by'); }
}
