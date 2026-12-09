<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employee_leave_types', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->string('code', 32);
            $table->string('name');
            $table->boolean('is_paid')->default(false);
            $table->decimal('annual_allowance_days', 6, 2)->nullable();
            $table->boolean('accrual_enabled')->default(false);
            $table->boolean('is_active')->default(true)->index();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['branch_id', 'code']);
        });

        Schema::create('employee_leave_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->restrictOnDelete();
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->foreignId('leave_type_id')->constrained('employee_leave_types')->restrictOnDelete();
            $table->date('starts_on');
            $table->date('ends_on');
            $table->text('reason');
            $table->string('status', 24)->default('pending')->index();
            $table->foreignId('submitted_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
            $table->index(['branch_id', 'status', 'starts_on', 'ends_on'], 'leave_branch_status_dates_idx');
            $table->index(['employee_id', 'starts_on', 'ends_on'], 'leave_employee_dates_idx');
        });

        Schema::create('employee_leave_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('leave_request_id')->constrained('employee_leave_requests')->restrictOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('event', 32);
            $table->text('note')->nullable();
            $table->timestamp('created_at');
            $table->index(['leave_request_id', 'created_at']);
        });

        Schema::create('branch_holidays', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->date('holiday_date');
            $table->string('name');
            $table->string('category', 32)->default('organization');
            $table->boolean('is_active')->default(true)->index();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['branch_id', 'holiday_date', 'name']);
            $table->index(['branch_id', 'holiday_date']);
        });

        Schema::create('employee_advances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->restrictOnDelete();
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->decimal('requested_amount', 14, 2);
            $table->char('currency_code', 3);
            $table->text('reason');
            $table->string('status', 24)->default('pending')->index();
            $table->decimal('approved_amount', 14, 2)->nullable();
            $table->date('requested_disbursement_date')->nullable();
            $table->date('disbursed_on')->nullable();
            $table->foreignId('submitted_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
            $table->index(['branch_id', 'status', 'created_at'], 'advance_branch_status_idx');
            $table->index(['employee_id', 'status'], 'advance_employee_status_idx');
        });

        Schema::create('employee_advance_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('advance_id')->constrained('employee_advances')->restrictOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('event', 32);
            $table->text('note')->nullable();
            $table->timestamp('created_at');
            $table->index(['advance_id', 'created_at']);
        });

        Schema::create('employee_advance_repayments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('advance_id')->constrained('employee_advances')->restrictOnDelete();
            $table->decimal('amount', 14, 2);
            $table->date('repaid_on');
            $table->string('reference', 100)->nullable();
            $table->text('note')->nullable();
            $table->foreignId('recorded_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->index(['advance_id', 'repaid_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('employee_advance_repayments');
        Schema::dropIfExists('employee_advance_events');
        Schema::dropIfExists('employee_advances');
        Schema::dropIfExists('branch_holidays');
        Schema::dropIfExists('employee_leave_events');
        Schema::dropIfExists('employee_leave_requests');
        Schema::dropIfExists('employee_leave_types');
    }
};
