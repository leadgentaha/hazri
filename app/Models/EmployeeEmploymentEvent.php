<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EmployeeEmploymentEvent extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'employee_id',
        'event_type',
        'effective_date',
        'details',
        'created_by',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'effective_date' => 'date',
            'details' => 'encrypted:array',
            'created_at' => 'datetime',
        ];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
