<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class EndShiftAssignmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('shifts.manage') ?? false;
    }

    public function rules(): array
    {
        return [
            'effective_until' => ['required', 'date_format:Y-m-d'],
        ];
    }
}
