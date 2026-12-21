<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('biometric_devices', function (Blueprint $table): void {
            $table->string('sync_token', 64)->nullable()->unique()->after('comm_key');
        });
    }

    public function down(): void
    {
        Schema::table('biometric_devices', function (Blueprint $table): void {
            $table->dropUnique(['sync_token']);
            $table->dropColumn('sync_token');
        });
    }
};
