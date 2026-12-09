<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateAttendanceRecordRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('attendance.update') ?? false;
    }

    public function rules(): array
    {
        return [
            'status_option_id' => ['required', 'integer', 'exists:attendance_status_options,id'],
            'check_in' => ['nullable', 'date_format:H:i'],
            'check_out' => ['nullable', 'date_format:H:i'],
            'note' => ['nullable', 'string', 'max:5000'],
            'correction_reason' => ['required', 'string', 'max:2000'],
        ];
    }
}
