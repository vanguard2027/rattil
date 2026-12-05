<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('circles', 'education_stage')) {
            Schema::table('circles', function (Blueprint $table) {
                $table->string('education_stage', 20)->nullable()->index();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('circles', 'education_stage')) {
            Schema::table('circles', function (Blueprint $table) {
                $table->dropIndex(['education_stage']);
                $table->dropColumn('education_stage');
            });
        }
    }
};
