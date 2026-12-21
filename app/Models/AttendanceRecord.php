<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AttendanceRecord extends Model
{
    protected $fillable = [
        'employee_id',
        'shift_id',
        'status_option_id',
        'work_date',
        'check_in',
        'check_out',
        'note',
        'workflow_state',
        'entered_by',
        'submitted_at',
        'reviewed_by',
        'reviewed_at',
    ];

    protected function casts(): array
    {
        return [
            'work_date' => 'date',
            'note' => 'encrypted',
            'submitted_at' => 'datetime',
            'reviewed_at' => 'datetime',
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

    public function statusOption(): BelongsTo
    {
        return $this->belongsTo(AttendanceStatusOption::class, 'status_option_id');
    }

    public function enteredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'entered_by');
    }

    public function reviewedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function workedMinutes(): ?int
    {
        if (! $this->check_in || ! $this->check_out) {
            return null;
        }

        $toSeconds = static function (string $time): int {
            $parts = array_map('intval', explode(':', $time) + [0, 0, 0]);

            return $parts[0] * 3600 + $parts[1] * 60 + $parts[2];
        };

        $in = $toSeconds($this->check_in);
        $out = $toSeconds($this->check_out);
        if ($out < $in) {
            $out += 86400;
        }

        return intdiv($out - $in, 60);
    }

    public function workedDurationLabel(): ?string
    {
        $minutes = $this->workedMinutes();
        if ($minutes === null) {
            return null;
        }

        $hours = intdiv($minutes, 60);
        $mins = $minutes % 60;

        return sprintf('%dh %02dm', $hours, $mins);
    }

    public function versions(): HasMany
    {
        return $this->hasMany(AttendanceRecordVersion::class);
    }
}
