<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EmployeeAdvanceEvent extends Model
{
    public $timestamps = false;

    protected $fillable = ['advance_id', 'actor_id', 'event', 'note', 'created_at'];

    protected function casts(): array
    {
        return ['note' => 'encrypted', 'created_at' => 'datetime'];
    }

    public function advance(): BelongsTo
    {
        return $this->belongsTo(EmployeeAdvance::class, 'advance_id');
    }
}
