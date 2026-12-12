<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PayrollItem extends Model
{
    protected $fillable = [
        'payroll_run_id', 'employee_id', 'currency_code', 'earnings_total', 'deductions_total',
        'net_total', 'employee_snapshot', 'salary_snapshot', 'attendance_snapshot', 'calculation_snapshot',
    ];

    protected function casts(): array
    {
        return [
            'earnings_total' => 'decimal:2',
            'deductions_total' => 'decimal:2',
            'net_total' => 'decimal:2',
            'employee_snapshot' => 'encrypted:array',
            'salary_snapshot' => 'encrypted:array',
            'attendance_snapshot' => 'encrypted:array',
            'calculation_snapshot' => 'encrypted:array',
        ];
    }

    public function payrollRun(): BelongsTo
    {
        return $this->belongsTo(PayrollRun::class);
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function components(): HasMany
    {
        return $this->hasMany(PayrollComponent::class);
    }

    public function adjustments(): HasMany
    {
        return $this->hasMany(PayrollAdjustment::class);
    }
}
