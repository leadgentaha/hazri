<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;

class StoreEmployeeCompensationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('employees.salary.manage') ?? false;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'currency_code' => is_string($this->input('currency_code'))
                ? Str::upper(trim($this->input('currency_code')))
                : $this->input('currency_code'),
            'allowances' => is_array($this->input('allowances'))
                ? array_values(array_filter($this->input('allowances'), fn ($allowance) => is_array($allowance)
                    ? trim((string) ($allowance['name'] ?? '')) !== '' || trim((string) ($allowance['amount'] ?? '')) !== ''
                    : true)
                )
                : $this->input('allowances', []),
        ]);
    }

    public function rules(): array
    {
        return [
            'basic_salary' => ['required', 'numeric', 'gt:0', 'max:999999999999.99', 'decimal:0,2'],
            'currency_code' => ['required', 'string', 'regex:/^[A-Z]{3}$/'],
            'allowances' => ['nullable', 'array', 'max:20'],
            'allowances.*.name' => ['required', 'string', 'max:100'],
            'allowances.*.amount' => ['required', 'numeric', 'min:0', 'max:999999999999.99', 'decimal:0,2'],
            'effective_from' => ['required', 'date_format:Y-m-d'],
        ];
    }
}
