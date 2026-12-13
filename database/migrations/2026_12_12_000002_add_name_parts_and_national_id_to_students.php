<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Additive-only migration for the four-part student name and national id.
 *
 * - Adds students.first_name / father_name / grandfather_name / family_name
 *   (nullable so existing rows and API-created students keep working).
 * - Adds students.national_id as VARCHAR(9) (preserves a leading zero)
 *   with a unique index; nulls stay allowed for pre-existing students.
 * - Backfills the four parts from the legacy users.name of each student
 *   (1 word -> first; 2 -> first+family; 3 -> first+father+family;
 *   4+ -> first+father+grandfather+rest as family) so no existing name
 *   is lost and the full name can always be reassembled exactly.
 * - users.name itself is untouched: it keeps holding the full name for
 *   every existing consumer (login, notifications, API).
 */
return new class extends Migration
{
    public function up(): void
    {
        $columns = [
            'first_name' => ['string', 100],
            'father_name' => ['string', 100],
            'grandfather_name' => ['string', 100],
            'family_name' => ['string', 100],
        ];
        foreach ($columns as $column => [$type, $length]) {
            if (! Schema::hasColumn('students', $column)) {
                Schema::table('students', function (Blueprint $table) use ($column, $length) {
                    $table->string($column, $length)->nullable();
                });
            }
        }

        if (! Schema::hasColumn('students', 'national_id')) {
            Schema::table('students', function (Blueprint $table) {
                $table->string('national_id', 9)->nullable()->unique();
            });
        }

        // Backfill parts from the stored full name (idempotent: only rows
        // whose parts were never filled are touched). A cursor is used
        // because chunkById cannot be combined with the qualified select
        // below, and offset-chunking would skip rows as they get filled.
        $rows = DB::table('students')
            ->join('users', 'users.id', '=', 'students.user_id')
            ->whereNull('students.first_name')
            ->select('students.id as student_id', 'users.name as user_name')
            ->orderBy('students.id')
            ->cursor();
        foreach ($rows as $row) {
            $words = preg_split('/\s+/u', trim((string) $row->user_name)) ?: [];
            $words = array_values(array_filter($words, fn ($word) => $word !== ''));
            if ($words === []) {
                continue;
            }
            $parts = ['first_name' => null, 'father_name' => null, 'grandfather_name' => null, 'family_name' => null];
            $parts['first_name'] = $words[0];
            if (count($words) === 2) {
                $parts['family_name'] = $words[1];
            } elseif (count($words) === 3) {
                $parts['father_name'] = $words[1];
                $parts['family_name'] = $words[2];
            } elseif (count($words) >= 4) {
                $parts['father_name'] = $words[1];
                $parts['grandfather_name'] = $words[2];
                $parts['family_name'] = implode(' ', array_slice($words, 3));
            }
            DB::table('students')->where('id', $row->student_id)->update($parts);
        }
    }

    public function down(): void
    {
        foreach (['first_name', 'father_name', 'grandfather_name', 'family_name'] as $column) {
            if (Schema::hasColumn('students', $column)) {
                Schema::table('students', function (Blueprint $table) use ($column) {
                    $table->dropColumn($column);
                });
            }
        }
        if (Schema::hasColumn('students', 'national_id')) {
            Schema::table('students', function (Blueprint $table) {
                $table->dropUnique(['national_id']);
                $table->dropColumn('national_id');
            });
        }
    }
};
