<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class EmployeeLeaveRequest extends Model
{
    protected $fillable = [
        'employee_id',
        'branch_id',
        'leave_type_id',
        'starts_on',
        'ends_on',
        'reason',
        'status',
        'submitted_by',
        'decided_by',
        'decided_at',
    ];

    protected function casts(): array
    {
        return [
            'reason' => 'encrypted',
            'starts_on' => 'date',
            'ends_on' => 'date',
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

    public function leaveType(): BelongsTo
    {
        return $this->belongsTo(EmployeeLeaveType::class, 'leave_type_id');
    }

    public function events(): HasMany
    {
        return $this->hasMany(EmployeeLeaveEvent::class, 'leave_request_id');
    }
}
