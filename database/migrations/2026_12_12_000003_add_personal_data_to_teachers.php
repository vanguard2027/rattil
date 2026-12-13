<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Additive-only migration for the teacher's (المحفّظ) optional personal
 * data: four-part name, national id and birth date. All columns are
 * nullable — a teacher account can be created without any of them and
 * completed later. national_id is VARCHAR(9) with a unique index so a
 * leading zero survives; nulls stay allowed for existing teachers.
 * Student data is untouched by this migration.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['first_name', 'father_name', 'grandfather_name', 'family_name'] as $column) {
            if (! Schema::hasColumn('teachers', $column)) {
                Schema::table('teachers', function (Blueprint $table) use ($column) {
                    $table->string($column, 100)->nullable();
                });
            }
        }

        if (! Schema::hasColumn('teachers', 'national_id')) {
            Schema::table('teachers', function (Blueprint $table) {
                $table->string('national_id', 9)->nullable()->unique();
            });
        }

        if (! Schema::hasColumn('teachers', 'birth_date')) {
            Schema::table('teachers', function (Blueprint $table) {
                $table->date('birth_date')->nullable();
            });
        }
    }

    public function down(): void
    {
        foreach (['first_name', 'father_name', 'grandfather_name', 'family_name', 'birth_date'] as $column) {
            if (Schema::hasColumn('teachers', $column)) {
                Schema::table('teachers', function (Blueprint $table) use ($column) {
                    $table->dropColumn($column);
                });
            }
        }
        if (Schema::hasColumn('teachers', 'national_id')) {
            Schema::table('teachers', function (Blueprint $table) {
                $table->dropUnique(['national_id']);
                $table->dropColumn('national_id');
            });
        }
    }
};
