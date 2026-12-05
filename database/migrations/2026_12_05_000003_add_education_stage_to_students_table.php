<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('students', 'education_stage')) {
            Schema::table('students', function (Blueprint $table) {
                $table->string('education_stage', 20)->nullable()->after('guardian_phone')->index();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('students', 'education_stage')) {
            Schema::table('students', function (Blueprint $table) {
                $table->dropIndex(['education_stage']);
                $table->dropColumn('education_stage');
            });
        }
    }
};
