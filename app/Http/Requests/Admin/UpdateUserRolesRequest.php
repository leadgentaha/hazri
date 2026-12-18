<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateUserRolesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('roles.manage') ?? false;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'role_ids' => ['required_without:permission_ids', 'nullable', 'array'],
            'role_ids.*' => ['required', 'integer', Rule::exists('roles', 'id')->where('guard_name', 'web')],
            'permission_ids' => ['nullable', 'array'],
            'permission_ids.*' => ['required', 'integer', Rule::exists('permissions', 'id')->where('guard_name', 'web')],
            'branch_ids' => ['nullable', 'array'],
            'branch_ids.*' => ['required', 'integer', Rule::exists('branches', 'id')->where('is_active', true)],
        ];
    }
}
