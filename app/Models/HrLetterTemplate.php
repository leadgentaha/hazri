<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class HrLetterTemplate extends Model
{
    /** Letter types with their label and the prefix used for document numbers. */
    public const TYPES = [
        'experience' => ['label' => 'Experience', 'prefix' => 'EXP'],
        'salary' => ['label' => 'Salary', 'prefix' => 'SAL'],
        'employment' => ['label' => 'Employment certificate', 'prefix' => 'EMP'],
        'appointment' => ['label' => 'Appointment', 'prefix' => 'APT'],
        'other' => ['label' => 'Other', 'prefix' => 'LTR'],
    ];

    protected $fillable = [
        'name', 'letter_type', 'version', 'body', 'signatory_name', 'signatory_title', 'is_active', 'created_by',
    ];

    protected function casts(): array
    {
        return ['version' => 'integer', 'is_active' => 'boolean'];
    }

    public static function typeLabel(?string $type): string
    {
        return self::TYPES[$type]['label'] ?? 'Other';
    }

    public static function typePrefix(?string $type): string
    {
        return self::TYPES[$type]['prefix'] ?? 'LTR';
    }

    public function issuedLetters(): HasMany
    {
        return $this->hasMany(EmployeeLetter::class, 'template_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
