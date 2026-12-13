<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Additive-only migration for weekly follow-up & evaluation.
 *
 * - Creates quran_pages (Madinah mushaf 604-page reference data, seeded from
 *   config/quran_pages.php via QuranPagesSeeder).
 * - Adds students.weekly_minimum_pages (per-student weekly minimum in pages).
 * - Adds memorization_records.status (default 'approved' so every existing
 *   record stays valid exactly as before; new records created through the
 *   existing web/API flows are approved by entry, as today).
 * - Creates student_weekly_reports snapshots.
 *
 * No existing table, column, or endpoint is renamed or removed.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('quran_pages')) {
            Schema::create('quran_pages', function (Blueprint $table) {
                $table->unsignedSmallInteger('page_number')->primary();
                $table->unsignedTinyInteger('juz_number')->nullable();
                $table->unsignedSmallInteger('start_surah_number');
                $table->string('start_surah', 100);
                $table->unsignedSmallInteger('start_ayah');
                $table->unsignedSmallInteger('end_surah_number');
                $table->string('end_surah', 100);
                $table->unsignedSmallInteger('end_ayah');
                $table->unsignedInteger('path_order')->nullable()->comment('First path index (0-based, An-Nas:1 = 0) reached by this page in the reverse memorization path.');
                $table->timestamps();
            });
        }

        if (! Schema::hasColumn('students', 'weekly_minimum_pages')) {
            Schema::table('students', function (Blueprint $table) {
                $table->unsignedSmallInteger('weekly_minimum_pages')->nullable()
                    ->comment('Teacher-set minimum new pages per week; null = not configured yet.');
            });
        }

        if (! Schema::hasColumn('memorization_records', 'status')) {
            Schema::table('memorization_records', function (Blueprint $table) {
                $table->string('status', 20)->default('approved')->index()
                    ->comment('approved = counts toward weekly progress; existing rows take the default.');
            });
        }

        if (! Schema::hasTable('student_weekly_reports')) {
            Schema::create('student_weekly_reports', function (Blueprint $table) {
                $table->id();
                $table->foreignId('student_id')->constrained()->cascadeOnDelete();
                $table->foreignId('teacher_id')->nullable()->constrained('teachers')->nullOnDelete();
                $table->foreignId('circle_id')->nullable()->constrained('circles')->nullOnDelete();
                $table->date('week_start');
                $table->date('week_end');
                $table->unsignedSmallInteger('minimum_pages')->default(0);

                $table->unsignedSmallInteger('start_surah_number')->nullable();
                $table->string('start_surah', 100)->nullable();
                $table->unsignedSmallInteger('start_ayah')->nullable();
                $table->unsignedSmallInteger('start_page')->nullable();
                $table->unsignedTinyInteger('start_juz')->nullable();

                $table->unsignedSmallInteger('target_surah_number')->nullable();
                $table->string('target_surah', 100)->nullable();
                $table->unsignedSmallInteger('target_ayah')->nullable();
                $table->unsignedSmallInteger('target_page')->nullable();
                $table->unsignedTinyInteger('target_juz')->nullable();
                $table->unsignedSmallInteger('target_page_count')->default(0);

                $table->json('completed_pages')->nullable();
                $table->unsignedSmallInteger('completed_page_count')->default(0);
                $table->unsignedInteger('new_ayahs_count')->default(0);
                $table->decimal('progress_percent', 6, 2)->default(0);
                $table->unsignedSmallInteger('remaining_pages')->default(0);
                $table->string('week_result', 30)->default('below_minimum')->index();
                $table->unsignedSmallInteger('attendance_present_days')->default(0);
                $table->unsignedSmallInteger('attendance_absent_days')->default(0);
                $table->string('commitment_evaluation', 30)->default('no_sessions');
                $table->text('teacher_notes')->nullable();
                $table->string('status', 30)->default('in_progress')->index();
                $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('approved_at')->nullable();
                $table->timestamps();

                $table->unique(['student_id', 'week_start']);
                $table->index(['week_start', 'status']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('student_weekly_reports');

        if (Schema::hasColumn('memorization_records', 'status')) {
            Schema::table('memorization_records', function (Blueprint $table) {
                $table->dropColumn('status');
            });
        }

        if (Schema::hasColumn('students', 'weekly_minimum_pages')) {
            Schema::table('students', function (Blueprint $table) {
                $table->dropColumn('weekly_minimum_pages');
            });
        }

        Schema::dropIfExists('quran_pages');
    }
};
