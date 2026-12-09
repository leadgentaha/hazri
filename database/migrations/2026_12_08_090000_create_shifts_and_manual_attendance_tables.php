<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shifts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->foreignId('department_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('code', 64);
            $table->string('name');
            $table->time('starts_at');
            $table->time('ends_at');
            $table->boolean('ends_next_day')->default(false);
            $table->unsignedSmallInteger('grace_period_minutes')->nullable();
            $table->unsignedSmallInteger('break_duration_minutes')->nullable();
            $table->json('scheduled_weekdays')->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
            $table->unique(['branch_id', 'code']);
            $table->index(['branch_id', 'department_id', 'is_active']);
        });

        Schema::create('employee_shift_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->restrictOnDelete();
            $table->foreignId('shift_id')->constrained()->restrictOnDelete();
            $table->date('effective_from');
            $table->date('effective_until')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['employee_id', 'effective_from', 'effective_until'], 'employee_shift_effective_idx');
            $table->index(['shift_id', 'effective_from', 'effective_until'], 'shift_assignment_effective_idx');
        });

        Schema::create('attendance_status_options', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->string('code', 32);
            $table->string('label', 64);
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
            $table->unique(['branch_id', 'code']);
            $table->index(['branch_id', 'is_active']);
        });

        Schema::create('attendance_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->restrictOnDelete();
            $table->foreignId('shift_id')->constrained()->restrictOnDelete();
            $table->foreignId('status_option_id')->constrained('attendance_status_options')->restrictOnDelete();
            $table->date('work_date');
            $table->time('check_in')->nullable();
            $table->time('check_out')->nullable();
            $table->text('note')->nullable();
            $table->string('workflow_state', 24)->default('entered');
            $table->foreignId('entered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
            $table->unique(['employee_id', 'work_date', 'shift_id'], 'attendance_employee_date_shift_unique');
            $table->index(['work_date', 'shift_id', 'workflow_state']);
            $table->index(['employee_id', 'work_date']);
        });

        Schema::create('attendance_record_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('attendance_record_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('version_number');
            $table->string('action', 24);
            $table->longText('snapshot');
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
            $table->unique(['attendance_record_id', 'version_number'], 'attendance_record_version_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attendance_record_versions');
        Schema::dropIfExists('attendance_records');
        Schema::dropIfExists('attendance_status_options');
        Schema::dropIfExists('employee_shift_assignments');
        Schema::dropIfExists('shifts');
    }
};
