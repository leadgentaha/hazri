<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UploadEmployeePhotoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('employees.photo.manage') ?? false;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'photo' => [
                'required',
                'image',
                'mimes:jpg,jpeg,png',
                'extensions:jpg,jpeg,png',
                'max:5120',
                'dimensions:max_width=2048,max_height=2048',
            ],
        ];
    }
}
