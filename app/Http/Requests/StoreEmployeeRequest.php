<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class StoreEmployeeRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge([
            'employee_code' => is_string($this->input('employee_code'))
                ? Str::upper(trim($this->input('employee_code')))
                : $this->input('employee_code'),
            'full_name' => is_string($this->input('full_name'))
                ? trim($this->input('full_name'))
                : $this->input('full_name'),
            'email' => is_string($this->input('email'))
                ? Str::lower(trim($this->input('email')))
                : $this->input('email'),
        ]);
    }

    public function authorize(): bool
    {
        return $this->user()?->can($this->isMethod('POST') ? 'employees.create' : 'employees.update') ?? false;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $employee = $this->route('employee');

        $rules = [
            'employee_code' => [
                'required', 'string', 'max:64',
                Rule::unique('employees', 'employee_code')->ignore($employee?->id),
            ],
            'full_name' => ['required', 'string', 'max:255'],
            'joining_date' => ['required', 'date'],
            'employment_type' => ['required', 'string', 'max:64'],
            'status' => ['sometimes', Rule::in(['active', 'inactive'])],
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
        ];

        if ($this->user()?->can('employees.sensitive.view')) {
            $rules += [
                'email' => ['nullable', 'email', 'max:255'],
                'phone' => ['nullable', 'string', 'max:32'],
                'address' => ['nullable', 'string', 'max:5000'],
                'emergency_contact_name' => ['nullable', 'string', 'max:255'],
                'emergency_contact_phone' => ['nullable', 'string', 'max:32'],
            ];
        }

        if ($this->user()?->can('employees.account.manage')) {
            $userRule = Rule::unique('employees', 'user_id');
            if ($employee) {
                $userRule->ignore($employee->id);
            }
            $rules['user_id'] = ['nullable', 'integer', Rule::exists('users', 'id'), $userRule];
        }

        $salaryRules = $this->isMethod('POST') && $this->user()?->can('employees.salary.manage')
            ? [
                'basic_salary' => ['nullable', 'numeric', 'min:0', 'max:99999999.99'],
                'currency_code' => ['nullable', 'string', 'size:3', 'alpha'],
                'salary_effective_from' => ['nullable', 'date'],
            ]
            : [];

        return $rules + $salaryRules + [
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
