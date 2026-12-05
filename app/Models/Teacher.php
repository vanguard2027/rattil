<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Teacher extends Model
{
    use SoftDeletes;

    protected $fillable = ['user_id', 'phone', 'qualification', 'notes'];

    public function user(): BelongsTo { return $this->belongsTo(User::class); }
    public function circles(): HasMany { return $this->hasMany(Circle::class); }
    public function memorizationRecords(): HasMany { return $this->hasMany(MemorizationRecord::class); }
}
