<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('branch_payroll_policies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->unique()->constrained()->restrictOnDelete();
            $table->boolean('auto_absent_enabled')->default(true);
            $table->string('absent_status_code', 32)->default('absent');
            $table->boolean('late_deduction_enabled')->default(true);
            $table->unsignedSmallInteger('lates_per_deducted_day')->default(3);
            $table->decimal('free_leave_days_per_month', 5, 2)->default(4);
            $table->unsignedSmallInteger('daily_rate_divisor')->default(30);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('payroll_components', function (Blueprint $table) {
            $table->string('source', 16)->default('manual')->after('component_type');
        });

        Schema::table('payroll_items', function (Blueprint $table) {
            $table->longText('calculation_snapshot')->nullable()->after('attendance_snapshot');
        });
    }

    public function down(): void
    {
        Schema::table('payroll_items', function (Blueprint $table) {
            $table->dropColumn('calculation_snapshot');
        });
        Schema::table('payroll_components', function (Blueprint $table) {
            $table->dropColumn('source');
        });
        Schema::dropIfExists('branch_payroll_policies');
    }
};
