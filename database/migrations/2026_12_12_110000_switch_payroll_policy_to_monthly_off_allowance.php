<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Owner rule (2026-12-12): salary covers 30 days including 4 allowed off days
 * (normally Sundays) per month. Off days beyond the allowance are deducted.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('branch_payroll_policies', function (Blueprint $table) {
            $table->renameColumn('free_leave_days_per_month', 'allowed_off_days_per_month');
            $table->renameColumn('absent_status_code', 'off_status_codes');
        });
        Schema::table('branch_payroll_policies', function (Blueprint $table) {
            $table->string('off_status_codes', 120)->default('absent,off,leave')->change();
        });
        DB::table('branch_payroll_policies')->where('off_status_codes', 'absent')
            ->update(['off_status_codes' => 'absent,off,leave']);
    }

    public function down(): void
    {
        Schema::table('branch_payroll_policies', function (Blueprint $table) {
            $table->string('off_status_codes', 32)->default('absent')->change();
        });
        Schema::table('branch_payroll_policies', function (Blueprint $table) {
            $table->renameColumn('allowed_off_days_per_month', 'free_leave_days_per_month');
            $table->renameColumn('off_status_codes', 'absent_status_code');
        });
    }
};
