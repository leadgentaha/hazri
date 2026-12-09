<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('candidates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->foreignId('department_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('designation_id')->constrained()->restrictOnDelete();
            $table->string('full_name');
            $table->text('email')->nullable();
            $table->text('phone')->nullable();
            $table->date('applied_on');
            $table->string('source', 100)->nullable();
            $table->decimal('experience_years', 5, 2)->nullable();
            $table->decimal('expected_salary', 14, 2)->nullable();
            $table->char('currency_code', 3)->nullable();
            $table->string('status', 24)->default('applied')->index();
            $table->text('notes')->nullable();
            $table->foreignId('converted_employee_id')->nullable()->unique()->constrained('employees')->restrictOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['branch_id', 'status', 'applied_on']);
            $table->index(['department_id', 'status']);
        });

        Schema::create('candidate_interviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('candidate_id')->constrained()->restrictOnDelete();
            $table->string('stage', 100);
            $table->timestamp('scheduled_at')->nullable();
            $table->unsignedTinyInteger('rating')->nullable();
            $table->string('outcome', 32)->nullable();
            $table->longText('notes')->nullable();
            $table->foreignId('interviewer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['candidate_id', 'scheduled_at']);
        });

        Schema::create('candidate_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('candidate_id')->constrained()->restrictOnDelete();
            $table->string('category', 64);
            $table->string('original_name');
            $table->string('storage_path')->unique();
            $table->string('mime_type', 127);
            $table->unsignedBigInteger('size_bytes');
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('archived_at')->nullable()->index();
            $table->timestamps();
            $table->index(['candidate_id', 'archived_at', 'created_at']);
        });

        Schema::create('hiring_budgets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->foreignId('department_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('designation_id')->nullable()->constrained()->restrictOnDelete();
            $table->date('period_starts_on');
            $table->date('period_ends_on');
            $table->decimal('requested_amount', 14, 2);
            $table->decimal('approved_amount', 14, 2)->nullable();
            $table->char('currency_code', 3);
            $table->string('status', 24)->default('pending')->index();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
            $table->index(['branch_id', 'period_starts_on', 'period_ends_on'], 'hiring_budget_branch_period_idx');
        });

        Schema::create('hiring_budget_expenses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('budget_id')->constrained('hiring_budgets')->restrictOnDelete();
            $table->string('entry_type', 16);
            $table->string('category', 100);
            $table->decimal('amount', 14, 2);
            $table->date('incurred_on');
            $table->text('notes')->nullable();
            $table->string('status', 24)->default('pending')->index();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
            $table->index(['budget_id', 'entry_type', 'status', 'incurred_on'], 'hiring_expense_budget_type_idx');
        });

        Schema::create('hr_letter_templates', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('letter_type', 32);
            $table->unsignedInteger('version');
            $table->longText('body');
            $table->string('signatory_name')->nullable();
            $table->string('signatory_title')->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['name', 'version']);
        });

        Schema::create('employee_letters', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->restrictOnDelete();
            $table->foreignId('template_id')->nullable()->constrained('hr_letter_templates')->nullOnDelete();
            $table->string('template_name');
            $table->unsignedInteger('template_version')->nullable();
            $table->string('document_number')->unique();
            $table->string('title');
            $table->longText('rendered_body');
            $table->boolean('contains_salary')->default(false);
            $table->date('issued_on');
            $table->string('status', 24)->default('issued')->index();
            $table->foreignId('issued_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('revoked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('revoked_at')->nullable();
            $table->text('revocation_reason')->nullable();
            $table->timestamps();
            $table->index(['employee_id', 'issued_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('employee_letters');
        Schema::dropIfExists('hr_letter_templates');
        Schema::dropIfExists('hiring_budget_expenses');
        Schema::dropIfExists('hiring_budgets');
        Schema::dropIfExists('candidate_documents');
        Schema::dropIfExists('candidate_interviews');
        Schema::dropIfExists('candidates');
    }
};
