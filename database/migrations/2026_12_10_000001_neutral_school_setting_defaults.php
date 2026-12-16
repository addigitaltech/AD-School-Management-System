<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Replaces the old school-specific column DEFAULTS with neutral ones for new installations.
 *
 * Non-destructive: only the default values for FUTURE rows change. No existing row,
 * including a school's saved name or Student ID prefix, is read, rewritten or deleted.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('school_settings', function (Blueprint $table): void {
            $table->string('school_name')->default('My School')->change();
            $table->string('short_name')->default('My School')->change();
            $table->string('student_id_prefix', 12)->default('SCH')->change();
        });
    }

    public function down(): void
    {
        Schema::table('school_settings', function (Blueprint $table): void {
            $table->string('school_name')->default('Abu Science College')->change(); // brand-guard:allow rollback of legacy default
            $table->string('short_name')->default('Abu Science College')->change(); // brand-guard:allow rollback of legacy default
            $table->string('student_id_prefix', 12)->default('EAC')->change(); // brand-guard:allow rollback of legacy default
        });
    }
};
