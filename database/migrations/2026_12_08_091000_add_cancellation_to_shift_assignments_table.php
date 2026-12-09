<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employee_shift_assignments', function (Blueprint $table) {
            $table->timestamp('cancelled_at')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('employee_shift_assignments', function (Blueprint $table) {
            $table->dropColumn('cancelled_at');
        });
    }
};
