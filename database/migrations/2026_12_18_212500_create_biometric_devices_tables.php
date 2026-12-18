<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('biometric_devices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('serial_number', 100)->nullable();
            $table->string('ip_address', 64);
            $table->unsignedInteger('port')->default(4370);
            $table->string('protocol', 10)->default('tcp');
            $table->text('comm_key')->nullable();
            $table->string('connection_mode', 20)->default('bridge');
            $table->foreignId('default_shift_id')->nullable()->constrained('shifts')->nullOnDelete();
            $table->boolean('auto_create_attendance')->default(true);
            $table->boolean('is_active')->default(true)->index();
            $table->timestamp('last_synced_at')->nullable();
            $table->string('last_sync_status', 20)->nullable();
            $table->text('last_sync_message')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('biometric_attendance_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('biometric_device_id')->constrained('biometric_devices')->cascadeOnDelete();
            $table->foreignId('employee_id')->nullable()->constrained()->nullOnDelete();
            $table->string('device_user_id', 64);
            $table->dateTime('punched_at')->index();
            $table->unsignedTinyInteger('punch_state')->default(0);
            $table->unsignedTinyInteger('verify_mode')->default(1);
            $table->foreignId('attendance_record_id')->nullable()->constrained('attendance_records')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['biometric_device_id', 'device_user_id', 'punched_at'], 'bio_log_unique_punch');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('biometric_attendance_logs');
        Schema::dropIfExists('biometric_devices');
    }
};
