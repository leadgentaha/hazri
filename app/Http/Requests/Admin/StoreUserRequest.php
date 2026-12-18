<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class StoreUserRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('email'))) {
            $this->merge(['email' => Str::lower(trim($this->input('email')))]);
        }
    }

    public function authorize(): bool
    {
        return $this->user()?->can('users.manage') ?? false;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'password_mode' => ['nullable', Rule::in(['invite', 'manual'])],
            'password' => ['required_if:password_mode,manual', 'nullable', 'string', 'confirmed', Password::min(8)],
            'role_ids' => ['required_without:permission_ids', 'nullable', 'array'],
            'role_ids.*' => ['required', 'integer', Rule::exists('roles', 'id')->where('guard_name', 'web')],
            'permission_ids' => ['nullable', 'array'],
            'permission_ids.*' => ['required', 'integer', Rule::exists('permissions', 'id')->where('guard_name', 'web')],
            'branch_ids' => ['nullable', 'array'],
            'branch_ids.*' => ['required', 'integer', Rule::exists('branches', 'id')->where('is_active', true)],
        ];
    }
}
