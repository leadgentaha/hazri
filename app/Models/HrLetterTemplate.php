<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class HrLetterTemplate extends Model
{
    protected $fillable = [
        'name', 'letter_type', 'version', 'body', 'signatory_name', 'signatory_title', 'is_active', 'created_by',
    ];

    protected function casts(): array
    {
        return ['version' => 'integer', 'is_active' => 'boolean'];
    }

    public function issuedLetters(): HasMany
    {
        return $this->hasMany(EmployeeLetter::class, 'template_id');
    }
}
