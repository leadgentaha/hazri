<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EmployeeImportBatch extends Model
{
    protected $fillable = [
        'created_by',
        'status',
        'valid_row_count',
        'error_row_count',
        'payload',
        'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'payload' => 'encrypted:array',
            'completed_at' => 'datetime',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
