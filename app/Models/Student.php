<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Student extends Model
{
    use SoftDeletes;

    protected $fillable = ['user_id', 'first_name', 'father_name', 'grandfather_name', 'family_name', 'national_id', 'phone', 'guardian_phone', 'guardian_phone_country_code', 'education_stage', 'current_surah', 'current_ayah', 'tested_juz', 'weekly_minimum_pages', 'birth_date', 'address', 'school', 'grade', 'notes'];
    protected function casts(): array { return ['birth_date' => 'date', 'tested_juz' => 'array', 'weekly_minimum_pages' => 'int']; }

    public function user(): BelongsTo { return $this->belongsTo(User::class); }
    public function enrollments(): HasMany { return $this->hasMany(CircleEnrollment::class); }
    public function courseEnrollments(): HasMany { return $this->hasMany(CourseEnrollment::class); }
    public function attendanceRecords(): HasMany { return $this->hasMany(AttendanceRecord::class); }
    public function memorizationRecords(): HasMany { return $this->hasMany(MemorizationRecord::class); }
    public function messages(): HasMany { return $this->hasMany(StudentMessage::class); }
    public function transfers(): HasMany { return $this->hasMany(CircleTransfer::class); }
    public function weeklyReports(): HasMany { return $this->hasMany(StudentWeeklyReport::class); }

    /**
     * Four-part name accessors. Stored parts win; when a part was never
     * filled (legacy/API-created students) it is derived from the stored
     * users.name with the same split as the backfill migration, so the
     * displays below always work and never change the stored name.
     * $student->full_name  = first father grandfather family (detail pages)
     * $student->short_name = first family (everywhere else)
     * $student->given_name = first only (welcome card)
     */
    public function getFirstNameAttribute($value): ?string
    {
        $part = $value !== null && trim((string) $value) !== '' ? trim((string) $value) : $this->legacyNameParts()['first_name'] ?? null;

        return $part ?: null;
    }

    public function getFatherNameAttribute($value): ?string
    {
        $part = $value !== null && trim((string) $value) !== '' ? trim((string) $value) : $this->legacyNameParts()['father_name'] ?? null;

        return $part ?: null;
    }

    public function getGrandfatherNameAttribute($value): ?string
    {
        $part = $value !== null && trim((string) $value) !== '' ? trim((string) $value) : $this->legacyNameParts()['grandfather_name'] ?? null;

        return $part ?: null;
    }

    public function getFamilyNameAttribute($value): ?string
    {
        $part = $value !== null && trim((string) $value) !== '' ? trim((string) $value) : $this->legacyNameParts()['family_name'] ?? null;

        return $part ?: null;
    }

    /** Full four-part name for the student detail pages. */
    public function getFullNameAttribute(): string
    {
        $parts = array_filter([
            $this->first_name,
            $this->father_name,
            $this->grandfather_name,
            $this->family_name,
        ], fn ($part) => $part !== null && $part !== '');

        return $parts !== [] ? implode(' ', $parts) : (string) ($this->user?->name ?? '');
    }

    /** First name + family name — used everywhere except detail pages. */
    public function getShortNameAttribute(): string
    {
        $parts = array_filter(
            [$this->first_name, $this->family_name],
            fn ($part) => $part !== null && $part !== ''
        );

        return $parts !== [] ? implode(' ', $parts) : (string) ($this->user?->name ?? '');
    }

    /** First name only — the student welcome card. */
    public function getGivenNameAttribute(): string
    {
        return (string) ($this->first_name ?: ($this->user?->name ?? ''));
    }

    /**
     * Same split as the backfill migration, applied on the fly for
     * students whose parts were never stored.
     *
     * @return array<string,?string>
     */
    private function legacyNameParts(): array
    {
        $empty = ['first_name' => null, 'father_name' => null, 'grandfather_name' => null, 'family_name' => null];
        $words = preg_split('/\s+/u', trim((string) ($this->user?->name ?? ''))) ?: [];
        $words = array_values(array_filter($words, fn ($word) => $word !== ''));
        if ($words === []) {
            return $empty;
        }
        $empty['first_name'] = $words[0];
        if (count($words) === 2) {
            $empty['family_name'] = $words[1];
        } elseif (count($words) === 3) {
            $empty['father_name'] = $words[1];
            $empty['family_name'] = $words[2];
        } elseif (count($words) >= 4) {
            $empty['father_name'] = $words[1];
            $empty['grandfather_name'] = $words[2];
            $empty['family_name'] = implode(' ', array_slice($words, 3));
        }

        return $empty;
    }

    /**
     * Tokenized name/national-id search: every whitespace-separated token
     * must match somewhere (any name part, the legacy user name/username,
     * or the national id), so the full name, the short name, a single
     * part and the id all find the student.
     */
    public function scopeSearchName($query, ?string $term)
    {
        $tokens = array_values(array_filter(preg_split('/\s+/u', trim((string) $term)) ?: [], fn ($token) => $token !== ''));
        foreach ($tokens as $token) {
            $like = '%'.$token.'%';
            $query->where(function ($group) use ($like) {
                $group->whereHas('user', fn ($users) => $users->where('name', 'like', $like)->orWhere('username', 'like', $like))
                    ->orWhere('first_name', 'like', $like)
                    ->orWhere('father_name', 'like', $like)
                    ->orWhere('grandfather_name', 'like', $like)
                    ->orWhere('family_name', 'like', $like)
                    ->orWhere('national_id', 'like', $like);
            });
        }

        return $query;
    }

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
