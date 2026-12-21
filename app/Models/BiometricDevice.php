<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BiometricDevice extends Model
{
    protected $fillable = [
        'branch_id',
        'name',
        'serial_number',
        'ip_address',
        'port',
        'protocol',
        'comm_key',
        'sync_token',
        'connection_mode',
        'default_shift_id',
        'auto_create_attendance',
        'is_active',
        'last_synced_at',
        'last_sync_status',
        'last_sync_message',
        'created_by',
    ];

    protected $hidden = [
        'comm_key',
        'sync_token',
    ];

    protected function casts(): array
    {
        return [
            'port' => 'integer',
            'comm_key' => 'encrypted',
            'auto_create_attendance' => 'boolean',
            'is_active' => 'boolean',
            'last_synced_at' => 'datetime',
        ];
    }

    public function ensureSyncToken(): string
    {
        if (! $this->sync_token) {
            $this->forceFill(['sync_token' => bin2hex(random_bytes(24))])->saveQuietly();
        }

        return (string) $this->sync_token;
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function defaultShift(): BelongsTo
    {
        return $this->belongsTo(Shift::class, 'default_shift_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function logs(): HasMany
    {
        return $this->hasMany(BiometricAttendanceLog::class);
    }
}
