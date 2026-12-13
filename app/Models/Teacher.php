<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Teacher extends Model
{
    use SoftDeletes;

    protected $fillable = ['user_id', 'first_name', 'father_name', 'grandfather_name', 'family_name', 'national_id', 'birth_date', 'phone', 'qualification', 'notes'];

    protected function casts(): array { return ['birth_date' => 'date']; }

    /**
     * Four-part teacher name for the teacher detail page; falls back to
     * the account name when no parts were ever filled.
     */
    public function getFullNameAttribute(): string
    {
        $parts = array_filter([
            $this->first_name, $this->father_name, $this->grandfather_name, $this->family_name,
        ], fn ($part) => $part !== null && trim((string) $part) !== '');

        return $parts !== [] ? implode(' ', array_map(fn ($part) => trim((string) $part), $parts)) : (string) ($this->user?->name ?? '');
    }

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
