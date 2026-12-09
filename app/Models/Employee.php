<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Employee extends Model
{
    protected $fillable = [
        'employee_code',
        'full_name',
        'email',
        'phone',
        'address',
        'emergency_contact_name',
        'emergency_contact_phone',
        'user_id',
        'photo_path',
        'photo_mime_type',
        'photo_size_bytes',
        'joining_date',
        'employment_type',
        'status',
        'branch_id',
        'department_id',
        'designation_id',
        'reporting_manager_id',
        'created_by',
        'updated_by',
        'archived_at',
    ];

    protected function casts(): array
    {
        return [
            'email' => 'encrypted',
            'phone' => 'encrypted',
            'address' => 'encrypted',
            'emergency_contact_name' => 'encrypted',
            'emergency_contact_phone' => 'encrypted',
            'joining_date' => 'date',
            'archived_at' => 'datetime',
        ];
    }

    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if ($user->hasAnyRole(['super-admin', 'hr-admin'])) {
            return $query;
        }

        return $query->whereIn($query->qualifyColumn('branch_id'), $user->branches()->select('branches.id'));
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

    public function reportingManager(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reporting_manager_id');
    }

    public function documents(): HasMany
    {
        return $this->hasMany(EmployeeDocument::class);
    }

    public function employmentEvents(): HasMany
    {
        return $this->hasMany(EmployeeEmploymentEvent::class);
    }

    public function shiftAssignments(): HasMany
    {
        return $this->hasMany(EmployeeShiftAssignment::class);
    }

    public function attendanceRecords(): HasMany
    {
        return $this->hasMany(AttendanceRecord::class);
    }

    public function compensationRecords(): HasMany
    {
        return $this->hasMany(EmployeeCompensationRecord::class);
    }

    public function bankDetails(): HasMany
    {
        return $this->hasMany(EmployeeBankDetail::class);
    }

    public function leaveRequests(): HasMany
    {
        return $this->hasMany(EmployeeLeaveRequest::class);
    }

    public function advances(): HasMany
    {
        return $this->hasMany(EmployeeAdvance::class);
    }

    public function letters(): HasMany
    {
        return $this->hasMany(EmployeeLetter::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function wouldCreateReportingCycle(?int $managerId): bool
    {
        $seen = [];
        $currentManagerId = $managerId;

        while ($currentManagerId !== null) {
            if ($currentManagerId === $this->id || isset($seen[$currentManagerId])) {
                return true;
            }

            $seen[$currentManagerId] = true;
            $currentManagerId = self::query()
                ->whereKey($currentManagerId)
                ->value('reporting_manager_id');
        }

        return false;
    }
}
