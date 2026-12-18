<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EmployeeLetter extends Model
{
    protected $fillable = [
        'employee_id', 'template_id', 'template_name', 'template_version', 'document_number',
        'title', 'rendered_body', 'issued_on', 'status', 'issued_by', 'revoked_by',
        'revoked_at', 'revocation_reason', 'contains_salary',
    ];

    protected function casts(): array
    {
        return [
            'template_version' => 'integer',
            'rendered_body' => 'encrypted',
            'contains_salary' => 'boolean',
            'issued_on' => 'date',
            'revoked_at' => 'datetime',
            'revocation_reason' => 'encrypted',
        ];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(HrLetterTemplate::class, 'template_id');
    }

    public function issuer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by');
    }

    public function revoker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'revoked_by');
    }
}
