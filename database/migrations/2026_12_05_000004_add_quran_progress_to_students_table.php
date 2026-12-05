<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('students', function (Blueprint $table) {
            if (! Schema::hasColumn('students', 'current_surah')) {
                $table->string('current_surah', 100)->nullable();
            }
            if (! Schema::hasColumn('students', 'current_ayah')) {
                $table->unsignedSmallInteger('current_ayah')->nullable();
            }
            if (! Schema::hasColumn('students', 'tested_juz')) {
                $table->json('tested_juz')->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('students', function (Blueprint $table) {
            $columns = array_filter(['current_surah', 'current_ayah', 'tested_juz'], fn ($column) => Schema::hasColumn('students', $column));
            if ($columns) {
                $table->dropColumn(array_values($columns));
            }
        });
    }
};
