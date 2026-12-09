<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CandidateDocument extends Model
{
    protected $fillable = [
        'candidate_id', 'category', 'original_name', 'storage_path', 'mime_type', 'size_bytes', 'uploaded_by', 'archived_at',
    ];

    protected function casts(): array
    {
        return ['size_bytes' => 'integer', 'archived_at' => 'datetime'];
    }

    public function candidate(): BelongsTo
    {
        return $this->belongsTo(Candidate::class);
    }
}
