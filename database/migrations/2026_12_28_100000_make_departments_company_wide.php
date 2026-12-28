<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Merge duplicate department names across branches into one canonical global department.
        $departments = DB::table('departments')->orderBy('id')->get(['id', 'name', 'is_active']);
        $byName = [];

        foreach ($departments as $dept) {
            $key = mb_strtolower(trim((string) $dept->name));
            if (! isset($byName[$key])) {
                $byName[$key] = ['canonical_id' => $dept->id, 'any_active' => (bool) $dept->is_active, 'duplicates' => []];
            } else {
                $byName[$key]['any_active'] = $byName[$key]['any_active'] || (bool) $dept->is_active;
                $byName[$key]['duplicates'][] = $dept->id;
            }
        }

        foreach ($byName as $group) {
            if ($group['duplicates'] === []) {
                continue;
            }
            $canonicalId = $group['canonical_id'];
            if ($group['any_active']) {
                DB::table('departments')->where('id', $canonicalId)->update(['is_active' => true]);
            }
            DB::table('employees')->whereIn('department_id', $group['duplicates'])->update(['department_id' => $canonicalId]);
            DB::table('shifts')->whereIn('department_id', $group['duplicates'])->update(['department_id' => $canonicalId]);
            DB::table('hiring_budgets')->whereIn('department_id', $group['duplicates'])->update(['department_id' => $canonicalId]);
            if (Schema::hasTable('candidates')) {
                DB::table('candidates')->whereIn('department_id', $group['duplicates'])->update(['department_id' => $canonicalId]);
            }
            DB::table('departments')->whereIn('id', $group['duplicates'])->delete();
        }

        Schema::table('departments', function (Blueprint $table): void {
            $table->dropForeign(['branch_id']);
            $table->dropUnique(['branch_id', 'name']);
            $table->dropColumn('branch_id');
            $table->unique('name');
        });
    }

    public function down(): void
    {
        Schema::table('departments', function (Blueprint $table): void {
            $table->dropUnique(['name']);
            $table->foreignId('branch_id')->nullable()->constrained()->restrictOnDelete();
            $table->unique(['branch_id', 'name']);
        });
    }
};
