<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employee_compensation_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->restrictOnDelete();
            $table->decimal('basic_salary', 14, 2);
            $table->char('currency_code', 3);
            $table->longText('allowances');
            $table->date('effective_from');
            $table->date('effective_until')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['employee_id', 'effective_from'], 'employee_compensation_effective_unique');
            $table->index(['employee_id', 'effective_from', 'effective_until'], 'employee_compensation_period_idx');
        });

        Schema::create('employee_bank_details', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->restrictOnDelete();
            $table->text('bank_name');
            $table->text('account_holder');
            $table->text('account_number');
            $table->text('iban')->nullable();
            $table->date('effective_from');
            $table->date('effective_until')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['employee_id', 'effective_from'], 'employee_bank_effective_unique');
            $table->index(['employee_id', 'effective_from', 'effective_until'], 'employee_bank_period_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('employee_bank_details');
        Schema::dropIfExists('employee_compensation_records');
    }
};
