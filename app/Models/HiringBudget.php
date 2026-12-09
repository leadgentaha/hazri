<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class HiringBudget extends Model
{
    protected $fillable = [
        'branch_id', 'department_id', 'designation_id', 'period_starts_on', 'period_ends_on',
        'requested_amount', 'approved_amount', 'currency_code', 'status', 'notes', 'created_by',
        'decided_by', 'decided_at',
    ];

    protected function casts(): array
    {
        return [
            'period_starts_on' => 'date',
            'period_ends_on' => 'date',
            'requested_amount' => 'decimal:2',
            'approved_amount' => 'decimal:2',
            'notes' => 'encrypted',
            'decided_at' => 'datetime',
        ];
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function designation(): BelongsTo
    {
        return $this->belongsTo(Designation::class);
    }

    public function expenses(): HasMany
    {
        return $this->hasMany(HiringBudgetExpense::class, 'budget_id');
    }
}
