<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BranchPayrollPolicy extends Model
{
    /**
     * Owner-confirmed defaults (2026-12-12): salary covers 30 days, of which
     * 4 off days a month (normally Sundays) are allowed. Every day not worked
     * (no attendance, an off/absent/leave status, or approved leave) is an off
     * day; off days beyond the allowance are deducted at basic salary / 30.
     * Every 3 late arrivals deduct one day when late deduction is on.
     */
    public const DEFAULTS = [
        'auto_absent_enabled' => true,
        'off_status_codes' => 'absent,off,leave',
        'late_deduction_enabled' => true,
        'lates_per_deducted_day' => 3,
        'allowed_off_days_per_month' => '4.00',
        'daily_rate_divisor' => 30,
    ];

    protected $fillable = [
        'branch_id',
        'auto_absent_enabled',
        'off_status_codes',
        'late_deduction_enabled',
        'lates_per_deducted_day',
        'allowed_off_days_per_month',
        'daily_rate_divisor',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'auto_absent_enabled' => 'boolean',
            'late_deduction_enabled' => 'boolean',
            'lates_per_deducted_day' => 'integer',
            'allowed_off_days_per_month' => 'decimal:2',
            'daily_rate_divisor' => 'integer',
        ];
    }

    public static function forBranch(int $branchId): self
    {
        return self::query()->firstOrNew(['branch_id' => $branchId], self::DEFAULTS);
    }

    /**
     * @return list<string>
     */
    public function offStatusCodes(): array
    {
        return array_values(array_filter(array_map(
            fn (string $code) => strtolower(trim($code)),
            explode(',', (string) $this->off_status_codes),
        )));
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }
}
