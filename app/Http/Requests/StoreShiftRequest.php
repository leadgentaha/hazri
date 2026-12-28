<?php

namespace App\Http\Requests;

use App\Models\Shift;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class StoreShiftRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $branchId = $this->input('branch_id');
        $this->merge([
            'branch_id' => ($branchId === '' || $branchId === 'central' || $branchId === null) ? null : $branchId,
            'code' => is_string($this->input('code')) ? Str::upper(trim($this->input('code'))) : $this->input('code'),
            'name' => is_string($this->input('name')) ? trim($this->input('name')) : $this->input('name'),
        ]);
    }

    public function authorize(): bool
    {
        return $this->user()?->can('shifts.manage') ?? false;
    }

    public function rules(): array
    {
        $shift = $this->route('shift');
        $rawBranchId = $this->input('branch_id');
        $branchId = $rawBranchId !== null && $rawBranchId !== ''
            ? (int) $rawBranchId
            : ($this->has('branch_id') ? null : ($shift instanceof Shift ? $shift->branch_id : null));

        return [
            'branch_id' => ['nullable', 'integer', Rule::exists('branches', 'id')->where('is_active', true)],
            'department_id' => [
                'nullable', 'integer',
                Rule::exists('departments', 'id')->where('is_active', true),
            ],
            'code' => [
                'required', 'string', 'max:64', 'regex:/^[A-Za-z0-9_-]+$/',
                Rule::unique('shifts', 'code')
                    ->where(fn ($q) => $branchId !== null ? $q->where('branch_id', $branchId) : $q->whereNull('branch_id'))
                    ->ignore($shift?->id),
            ],
            'name' => ['required', 'string', 'max:255'],
            'starts_at' => ['required', 'date_format:H:i'],
            'ends_at' => ['required', 'date_format:H:i'],
            'ends_next_day' => ['required', 'boolean'],
            'grace_period_minutes' => ['nullable', 'integer', 'min:0', 'max:1440'],
            'break_duration_minutes' => ['nullable', 'integer', 'min:0', 'max:1440'],
            'scheduled_weekdays' => ['nullable', 'array'],
            'scheduled_weekdays.*' => ['integer', 'between:1,7', 'distinct'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
