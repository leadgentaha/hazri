<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            $table->text('email')->nullable()->change();
            $table->text('phone')->nullable()->change();
            $table->text('emergency_contact_name')->nullable()->change();
            $table->text('emergency_contact_phone')->nullable()->change();
        });

        DB::table('employees')
            ->select([
                'id',
                'email',
                'phone',
                'address',
                'emergency_contact_name',
                'emergency_contact_phone',
            ])
            ->orderBy('id')
            ->chunkById(100, function ($employees): void {
                foreach ($employees as $employee) {
                    $encrypted = [];
                    foreach (['email', 'phone', 'address', 'emergency_contact_name', 'emergency_contact_phone'] as $field) {
                        if ($employee->{$field} !== null) {
                            $encrypted[$field] = Crypt::encryptString($employee->{$field});
                        }
                    }

                    if ($encrypted !== []) {
                        DB::table('employees')->where('id', $employee->id)->update($encrypted);
                    }
                }
            });
    }

    public function down(): void
    {
        DB::table('employees')
            ->select([
                'id',
                'email',
                'phone',
                'address',
                'emergency_contact_name',
                'emergency_contact_phone',
            ])
            ->orderBy('id')
            ->chunkById(100, function ($employees): void {
                foreach ($employees as $employee) {
                    $plainText = [];
                    foreach (['email', 'phone', 'address', 'emergency_contact_name', 'emergency_contact_phone'] as $field) {
                        if ($employee->{$field} !== null) {
                            $plainText[$field] = Crypt::decryptString($employee->{$field});
                        }
                    }

                    if ($plainText !== []) {
                        DB::table('employees')->where('id', $employee->id)->update($plainText);
                    }
                }
            });

        Schema::table('employees', function (Blueprint $table) {
            $table->string('email')->nullable()->change();
            $table->string('phone', 32)->nullable()->change();
            $table->string('emergency_contact_name')->nullable()->change();
            $table->string('emergency_contact_phone', 32)->nullable()->change();
        });
    }
};
