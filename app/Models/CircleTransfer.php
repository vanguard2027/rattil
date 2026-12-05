<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CircleTransfer extends Model
{
    protected $fillable = ['student_id', 'from_circle_id', 'to_circle_id', 'transferred_at', 'transferred_by', 'reason'];
    protected function casts(): array { return ['transferred_at' => 'date']; }
    public function student(): BelongsTo { return $this->belongsTo(Student::class)->withTrashed(); }
    public function fromCircle(): BelongsTo { return $this->belongsTo(Circle::class, 'from_circle_id'); }
    public function toCircle(): BelongsTo { return $this->belongsTo(Circle::class, 'to_circle_id'); }
}
