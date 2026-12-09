<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EmployeeLeaveEvent extends Model
{
    public $timestamps = false;

    protected $fillable = ['leave_request_id', 'actor_id', 'event', 'note', 'created_at'];

    protected function casts(): array
    {
        return ['note' => 'encrypted', 'created_at' => 'datetime'];
    }

    public function leaveRequest(): BelongsTo
    {
        return $this->belongsTo(EmployeeLeaveRequest::class, 'leave_request_id');
    }
}
