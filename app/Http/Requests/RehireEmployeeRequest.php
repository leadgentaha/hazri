<?php

namespace App\Http\Requests;

use App\Models\Employee;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RehireEmployeeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('employees.rehire') ?? false;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        /** @var Employee $employee */
        $employee = $this->route('employee');
        $lastWorkingDay = $employee->employmentEvents()
            ->where('event_type', 'offboarded')
            ->max('effective_date');

        return [
            'joining_date' => [
                'required',
                'date',
                ...($lastWorkingDay ? ['after_or_equal:'.$lastWorkingDay] : []),
            ],
            'employment_type' => ['required', 'string', 'max:64'],
            'branch_id' => ['required', 'integer', Rule::exists('branches', 'id')->where('is_active', true)],
            'department_id' => [
                'nullable', 'integer',
                Rule::exists('departments', 'id')
                    ->where('branch_id', (int) $this->input('branch_id'))
                    ->where('is_active', true),
            ],
            'designation_id' => [
                'required', 'integer',
                Rule::exists('designations', 'id')->where('is_active', true),
            ],
            'reporting_manager_id' => [
                'nullable', 'integer',
                Rule::exists('employees', 'id')
                    ->where('branch_id', (int) $this->input('branch_id'))
                    ->where('status', 'active')
                    ->whereNull('archived_at'),
            ],
        ];
    }
}
