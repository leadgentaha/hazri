<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreEmployeeBankDetailsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('employees.bank.manage') ?? false;
    }

    protected function prepareForValidation(): void
    {
        foreach (['bank_name', 'account_holder', 'account_number', 'iban'] as $field) {
            if (is_string($this->input($field))) {
                $this->merge([$field => trim($this->input($field))]);
            }
        }
    }

    public function rules(): array
    {
        return [
            'bank_name' => ['required', 'string', 'max:255'],
            'account_holder' => ['required', 'string', 'max:255'],
            'account_number' => ['required', 'string', 'max:100'],
            'iban' => ['nullable', 'string', 'max:100'],
            'effective_from' => ['required', 'date_format:Y-m-d'],
        ];
    }
}
