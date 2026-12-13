<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Additive-only migration enabling archive/restore (Soft Deletes) for
 * attendance session records (class_sessions) and memorization records.
 * Archived rows stay in the database with all relations intact; they are
 * only hidden from the active lists and excluded from report counts.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['class_sessions', 'memorization_records'] as $tableName) {
            if (! Schema::hasColumn($tableName, 'deleted_at')) {
                Schema::table($tableName, function (Blueprint $table) {
                    $table->softDeletes();
                });
            }
        }
    }

    public function down(): void
    {
        foreach (['class_sessions', 'memorization_records'] as $tableName) {
            if (Schema::hasColumn($tableName, 'deleted_at')) {
                Schema::table($tableName, function (Blueprint $table) {
                    $table->dropSoftDeletes();
                });
            }
        }
    }
};
