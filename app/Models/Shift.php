<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Shift extends Model
{
    public const WEEKDAYS = [
        1 => 'Mon',
        2 => 'Tue',
        3 => 'Wed',
        4 => 'Thu',
        5 => 'Fri',
        6 => 'Sat',
        7 => 'Sun',
    ];

    public const WEEKDAY_FULL = [
        1 => 'Monday',
        2 => 'Tuesday',
        3 => 'Wednesday',
        4 => 'Thursday',
        5 => 'Friday',
        6 => 'Saturday',
        7 => 'Sunday',
    ];

    protected $fillable = [
        'branch_id',
        'department_id',
        'code',
        'name',
        'starts_at',
        'ends_at',
        'ends_next_day',
        'grace_period_minutes',
        'break_duration_minutes',
        'scheduled_weekdays',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'ends_next_day' => 'boolean',
            'scheduled_weekdays' => 'array',
            'is_active' => 'boolean',
        ];
    }

    public function scopeForBranches(Builder $query, array $branchIds): Builder
    {
        return $query->where(fn (Builder $q) => $q->whereNull('branch_id')->orWhereIn('branch_id', $branchIds));
    }

    public function isCentral(): bool
    {
        return $this->branch_id === null;
    }

    public function branchLabel(): string
    {
        return $this->branch?->name ?? 'All Branches (Central)';
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(EmployeeShiftAssignment::class);
    }

    public function attendanceRecords(): HasMany
    {
        return $this->hasMany(AttendanceRecord::class);
    }

    public function durationMinutes(): int
    {
        $start = $this->timeToMinutes($this->starts_at);
        $end = $this->timeToMinutes($this->ends_at);
        if ($this->ends_next_day) {
            $end += 1440;
        }

        return max(0, $end - $start);
    }

    public function netWorkingMinutes(): int
    {
        return max(0, $this->durationMinutes() - (int) ($this->break_duration_minutes ?? 0));
    }

    public function formattedNetHours(): string
    {
        return self::formatMinutes($this->netWorkingMinutes());
    }

    public function timingLabel(): string
    {
        $label = substr((string) $this->starts_at, 0, 5).'–'.substr((string) $this->ends_at, 0, 5);

        return $this->ends_next_day ? $label.' (+1d)' : $label;
    }

    public function summaryLine(): string
    {
        $parts = [$this->timingLabel()];
        $net = $this->formattedNetHours();

        if ($this->break_duration_minutes !== null && $this->break_duration_minutes > 0) {
            $parts[] = "{$net} work after {$this->break_duration_minutes}m break";
        } else {
            $parts[] = "{$net} work";
        }

        if ($this->grace_period_minutes !== null) {
            $parts[] = "{$this->grace_period_minutes}m grace";
        }

        return implode(' · ', $parts);
    }

    /**
     * @return list<string>
     */
    public function weekdayLabels(): array
    {
        if (! is_array($this->scheduled_weekdays) || $this->scheduled_weekdays === []) {
            return [];
        }

        $labels = [];
        foreach ($this->scheduled_weekdays as $day) {
            $dayInt = (int) $day;
            if (isset(self::WEEKDAYS[$dayInt])) {
                $labels[] = self::WEEKDAYS[$dayInt];
            }
        }

        return $labels;
    }

    public static function formatMinutes(int $minutes): string
    {
        $hours = intdiv($minutes, 60);
        $mins = $minutes % 60;

        if ($hours > 0 && $mins > 0) {
            return "{$hours}h {$mins}m";
        }
        if ($hours > 0) {
            return "{$hours}h";
        }

        return "{$mins}m";
    }

    private function timeToMinutes(string $time): int
    {
        $parts = explode(':', $time);

        return ((int) ($parts[0] ?? 0) * 60) + (int) ($parts[1] ?? 0);
    }
}
