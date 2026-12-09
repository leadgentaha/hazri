<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class EmployeeAdvance extends Model
{
    protected $fillable = [
        'employee_id',
        'branch_id',
        'requested_amount',
        'currency_code',
        'reason',
        'status',
        'approved_amount',
        'requested_disbursement_date',
        'disbursed_on',
        'submitted_by',
        'decided_by',
        'decided_at',
    ];

    protected function casts(): array
    {
        return [
            'requested_amount' => 'decimal:2',
            'reason' => 'encrypted',
            'approved_amount' => 'decimal:2',
            'requested_disbursement_date' => 'date',
            'disbursed_on' => 'date',
            'decided_at' => 'datetime',
        ];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(EmployeeAdvanceEvent::class, 'advance_id');
    }

    public function repayments(): HasMany
    {
        return $this->hasMany(EmployeeAdvanceRepayment::class, 'advance_id');
    }
}
