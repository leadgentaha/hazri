<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BiometricAttendanceLog extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'biometric_device_id',
        'employee_id',
        'device_user_id',
        'punched_at',
        'punch_state',
        'verify_mode',
        'attendance_record_id',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'punched_at' => 'datetime',
            'punch_state' => 'integer',
            'verify_mode' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    public function device(): BelongsTo
    {
        return $this->belongsTo(BiometricDevice::class, 'biometric_device_id');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function attendanceRecord(): BelongsTo
    {
        return $this->belongsTo(AttendanceRecord::class);
    }

    public function punchStateLabel(): string
    {
        return match ($this->punch_state) {
            0 => 'Check in',
            1 => 'Check out',
            2 => 'Break out',
            3 => 'Break in',
            4 => 'OT in',
            5 => 'OT out',
            default => 'Punch',
        };
    }
}
