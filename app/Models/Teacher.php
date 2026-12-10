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

    public function getWhatsappNumberAttribute(): ?string
    {
        $number = preg_replace('/\D+/', '', $this->phone ?? '');

        if (strlen($number) < 8) {
            return null;
        }

        if (str_starts_with($number, '00')) {
            $number = substr($number, 2);
        } elseif (str_starts_with($number, '0')) {
            $number = '970'.ltrim($number, '0');
        } elseif (strlen($number) === 9 && str_starts_with($number, '5')) {
            $number = '970'.$number;
        }

        return strlen($number) >= 10 ? $number : null;
    }

    public function getWhatsappUrlAttribute(): ?string
    {
        $number = $this->whatsapp_number;

        return $number ? 'https://wa.me/'.$number : null;
    }
}
