<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('attendance_status_options', 'branch_id')) {
            return;
        }

        $options = DB::table('attendance_status_options')
            ->orderByDesc('is_active')
            ->orderBy('id')
            ->get();

        $canonicalByCode = [];
        foreach ($options as $option) {
            $key = mb_strtolower(trim((string) $option->code));
            if (! isset($canonicalByCode[$key])) {
                $canonicalByCode[$key] = $option->id;
                DB::table('attendance_status_options')
                    ->where('id', $option->id)
                    ->update(['code' => strtoupper(trim((string) $option->code))]);

                continue;
            }

            $canonicalId = $canonicalByCode[$key];
            DB::table('attendance_records')
                ->where('status_option_id', $option->id)
                ->update(['status_option_id' => $canonicalId]);

            DB::table('attendance_status_options')
                ->where('id', $option->id)
                ->delete();
        }

        Schema::table('attendance_status_options', function (Blueprint $table): void {
            $table->dropForeign(['branch_id']);
            if (Schema::hasIndex('attendance_status_options', 'attendance_status_options_branch_id_is_active_index')) {
                $table->dropIndex('attendance_status_options_branch_id_is_active_index');
            }
            $table->dropUnique(['branch_id', 'code']);
            $table->dropColumn('branch_id');
            $table->unique('code');
        });
    }

    public function down(): void
    {
        // One-way consolidation to company-wide attendance status options.
    }
};
