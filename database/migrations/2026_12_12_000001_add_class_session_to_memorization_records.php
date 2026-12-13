<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Additive-only migration for group recitation inside an approved
 * attendance session.
 *
 * - Adds memorization_records.class_session_id (nullable FK): links the
 *   records created by the group-recitation flow to the class session
 *   (attendance day) they were recorded from. Existing individual records
 *   keep null and behave exactly as before.
 * - Unique index on (class_session_id, student_id, surah, from_ayah,
 *   to_ayah) as a database backstop against duplicate segments for the
 *   same session; the service-level guard (one recitation per student per
 *   session) is the primary protection.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('memorization_records', 'class_session_id')) {
            Schema::table('memorization_records', function (Blueprint $table) {
                $table->foreignId('class_session_id')->nullable()->after('circle_id')
                    ->constrained('class_sessions')->nullOnDelete();
                $table->unique(['class_session_id', 'student_id', 'surah', 'from_ayah', 'to_ayah'], 'memorization_records_session_student_range_unique');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('memorization_records', 'class_session_id')) {
            Schema::table('memorization_records', function (Blueprint $table) {
                $table->dropUnique('memorization_records_session_student_range_unique');
                $table->dropConstrainedForeignId('class_session_id');
            });
        }
    }
};
