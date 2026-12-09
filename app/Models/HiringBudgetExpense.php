<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HiringBudgetExpense extends Model
{
    protected $fillable = [
        'budget_id', 'entry_type', 'category', 'amount', 'incurred_on', 'notes',
        'status', 'created_by', 'decided_by', 'decided_at',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'incurred_on' => 'date',
            'notes' => 'encrypted',
            'decided_at' => 'datetime',
        ];
    }

    public function budget(): BelongsTo
    {
        return $this->belongsTo(HiringBudget::class, 'budget_id');
    }
}
