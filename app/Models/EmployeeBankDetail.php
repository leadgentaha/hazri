<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EmployeeBankDetail extends Model
{
    protected $fillable = [
        'employee_id',
        'bank_name',
        'account_holder',
        'account_number',
        'iban',
        'effective_from',
        'effective_until',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'bank_name' => 'encrypted',
            'account_holder' => 'encrypted',
            'account_number' => 'encrypted',
            'iban' => 'encrypted',
            'effective_from' => 'date',
            'effective_until' => 'date',
        ];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }
}
