<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PayrollEvent extends Model
{
    public $timestamps = false;

    protected $fillable = ['payroll_run_id', 'actor_id', 'event', 'note', 'created_at'];

    protected function casts(): array
    {
        return ['note' => 'encrypted', 'created_at' => 'datetime'];
    }

    public function payrollRun(): BelongsTo
    {
        return $this->belongsTo(PayrollRun::class);
    }
}
