<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employee_import_batches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('created_by')->constrained('users')->cascadeOnDelete();
            $table->string('status')->default('previewed');
            $table->unsignedSmallInteger('valid_row_count')->default(0);
            $table->unsignedSmallInteger('error_row_count')->default(0);
            $table->longText('payload');
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            $table->index(['created_by', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('employee_import_batches');
    }
};
