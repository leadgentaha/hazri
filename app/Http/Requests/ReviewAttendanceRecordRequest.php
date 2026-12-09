<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ReviewAttendanceRecordRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('attendance.review') ?? false;
    }

    public function rules(): array
    {
        return [
            'decision' => ['required', Rule::in(['reviewed', 'returned'])],
            'reason' => ['required_if:decision,returned', 'nullable', 'string', 'max:2000'],
        ];
    }
}
