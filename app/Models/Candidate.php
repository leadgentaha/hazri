<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Candidate extends Model
{
    public const STAGES = [
        'applied' => 'Applied',
        'screening' => 'Screening',
        'interview' => 'Interview',
        'offer' => 'Offer',
        'hired' => 'Hired',
        'rejected' => 'Rejected',
        'withdrawn' => 'Withdrawn',
    ];

    public const ACTIVE_STAGES = ['applied', 'screening', 'interview', 'offer'];

    public const MANUAL_STAGES = ['applied', 'screening', 'interview', 'offer', 'rejected', 'withdrawn'];

    protected $fillable = [
        'branch_id', 'department_id', 'designation_id', 'full_name', 'email', 'phone',
        'applied_on', 'source', 'experience_years', 'expected_salary', 'currency_code',
        'status', 'notes', 'converted_employee_id', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'email' => 'encrypted',
            'phone' => 'encrypted',
            'applied_on' => 'date',
            'experience_years' => 'decimal:2',
            'expected_salary' => 'encrypted',
            'notes' => 'encrypted',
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

    public function interviews(): HasMany
    {
        return $this->hasMany(CandidateInterview::class);
    }

    public function documents(): HasMany
    {
        return $this->hasMany(CandidateDocument::class);
    }

    public function convertedEmployee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'converted_employee_id');
    }
}
