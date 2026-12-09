<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class StoreAttendanceStatusRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge([
            'code' => is_string($this->input('code')) ? Str::upper(trim($this->input('code'))) : $this->input('code'),
            'label' => is_string($this->input('label')) ? trim($this->input('label')) : $this->input('label'),
        ]);
    }

    public function authorize(): bool
    {
        return $this->user()?->can('attendance.policy.manage') ?? false;
    }

    public function rules(): array
    {
        $branchId = (int) $this->input('branch_id');

        return [
            'branch_id' => ['required', 'integer', Rule::exists('branches', 'id')->where('is_active', true)],
            'code' => [
                'required', 'string', 'max:32', 'regex:/^[A-Za-z0-9_-]+$/',
                Rule::unique('attendance_status_options', 'code')->where('branch_id', $branchId),
            ],
            'label' => ['required', 'string', 'max:64'],
        ];
    }
}
