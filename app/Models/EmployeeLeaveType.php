<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class EmployeeLeaveType extends Model
{
    protected $fillable = [
        'branch_id',
        'code',
        'name',
        'is_paid',
        'annual_allowance_days',
        'accrual_enabled',
        'is_active',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'is_paid' => 'boolean',
            'annual_allowance_days' => 'decimal:2',
            'accrual_enabled' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function requests(): HasMany
    {
        return $this->hasMany(EmployeeLeaveRequest::class, 'leave_type_id');
    }
}
