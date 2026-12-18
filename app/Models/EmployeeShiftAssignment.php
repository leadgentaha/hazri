<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EmployeeShiftAssignment extends Model
{
    protected $fillable = [
        'employee_id',
        'shift_id',
        'effective_from',
        'effective_until',
        'cancelled_at',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'effective_from' => 'date',
            'effective_until' => 'date',
            'cancelled_at' => 'datetime',
        ];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function shift(): BelongsTo
    {
        return $this->belongsTo(Shift::class);
    }

    public function scopeNotCancelled(Builder $query): Builder
    {
        return $query->whereNull('cancelled_at');
    }

    public function scopeActiveOn(Builder $query, CarbonInterface|string $date): Builder
    {
        $dateString = $date instanceof CarbonInterface ? $date->format('Y-m-d') : $date;

        return $query
            ->whereNull('cancelled_at')
            ->whereDate('effective_from', '<=', $dateString)
            ->where(function (Builder $q) use ($dateString): void {
                $q->whereNull('effective_until')
                    ->orWhereDate('effective_until', '>=', $dateString);
            });
    }

    public function statusLabel(?CarbonInterface $referenceDate = null): string
    {
        if ($this->cancelled_at !== null) {
            return 'cancelled';
        }

        $today = ($referenceDate ?? today())->format('Y-m-d');
        $from = $this->effective_from->format('Y-m-d');
        $until = $this->effective_until?->format('Y-m-d');

        if ($from > $today) {
            return 'upcoming';
        }
        if ($until !== null && $until < $today) {
            return 'ended';
        }

        return 'active';
    }
}
