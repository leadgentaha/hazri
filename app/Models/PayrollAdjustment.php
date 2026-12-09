<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PayrollAdjustment extends Model
{
    public $timestamps = false;

    protected $fillable = ['payroll_item_id', 'amount', 'currency_code', 'reason', 'created_by', 'created_at'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'reason' => 'encrypted', 'created_at' => 'datetime'];
    }

    public function payrollItem(): BelongsTo
    {
        return $this->belongsTo(PayrollItem::class);
    }
}
