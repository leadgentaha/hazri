<?php

namespace App\Http\Requests;

use App\Models\Employee;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class OffboardEmployeeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('employees.offboard') ?? false;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        /** @var Employee $employee */
        $employee = $this->route('employee');

        return [
            'exit_type' => ['required', Rule::in(['resignation', 'termination', 'retirement', 'other'])],
            'reason' => ['required', 'string', 'max:5000'],
            'last_working_day' => [
                'required', 'date', 'before_or_equal:today',
                'after_or_equal:'.$employee->joining_date->format('Y-m-d'),
            ],
        ];
    }
}
