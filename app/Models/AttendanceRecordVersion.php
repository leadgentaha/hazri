<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AttendanceRecordVersion extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'attendance_record_id',
        'version_number',
        'action',
        'snapshot',
        'actor_id',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'snapshot' => 'encrypted:array',
            'created_at' => 'datetime',
        ];
    }

    public function record(): BelongsTo
    {
        return $this->belongsTo(AttendanceRecord::class, 'attendance_record_id');
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
