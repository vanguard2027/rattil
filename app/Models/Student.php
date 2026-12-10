<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Student extends Model
{
    use SoftDeletes;

    protected $fillable = ['user_id', 'phone', 'guardian_phone', 'guardian_phone_country_code', 'education_stage', 'current_surah', 'current_ayah', 'tested_juz', 'birth_date', 'address', 'school', 'grade', 'notes'];
    protected function casts(): array { return ['birth_date' => 'date', 'tested_juz' => 'array']; }

    public function user(): BelongsTo { return $this->belongsTo(User::class); }
    public function enrollments(): HasMany { return $this->hasMany(CircleEnrollment::class); }
    public function courseEnrollments(): HasMany { return $this->hasMany(CourseEnrollment::class); }
    public function attendanceRecords(): HasMany { return $this->hasMany(AttendanceRecord::class); }
    public function memorizationRecords(): HasMany { return $this->hasMany(MemorizationRecord::class); }
    public function messages(): HasMany { return $this->hasMany(StudentMessage::class); }
    public function transfers(): HasMany { return $this->hasMany(CircleTransfer::class); }

    public function getGuardianWhatsappNumberAttribute(): ?string
    {
        $number = preg_replace('/\D+/', '', $this->guardian_phone ?? '');
        if (strlen($number) < 8) {
            return null;
        }

        if (str_starts_with($number, '00')) {
            $number = substr($number, 2);
        }

        if (! str_starts_with($number, '970') && ! str_starts_with($number, '972')) {
            $countryCode = preg_replace('/\D+/', '', $this->guardian_phone_country_code ?? '+970');
            $number = $countryCode.ltrim($number, '0');
        }

        return strlen($number) >= 10 ? $number : null;
    }

    public function getGuardianWhatsappUrlAttribute(): ?string
    {
        $number = $this->guardian_whatsapp_number;

        return $number ? 'https://wa.me/'.$number : null;
    }

    public function activeEnrollment(): HasMany
    {
        return $this->enrollments()->where('status', 'active')->whereNull('ended_at');
    }
}
