<?php

namespace App\Modules\Admin\Requests;

use App\Enums\Role;
use Illuminate\Foundation\Http\FormRequest;

class StoreAdminUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('email'))) {
            $this->merge([
                'email' => mb_strtolower(trim($this->input('email'))),
            ]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $rules = [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8'],
            'role' => ['required', 'string', 'in:admin,patient'],
            'is_active' => ['sometimes', 'boolean'],
        ];

        if ($this->input('role') === Role::Patient->value) {
            $rules['document_number'] = ['required', 'string', 'max:30', 'unique:patients,document_number'];
            $rules['birth_date'] = ['nullable', 'date', 'before:today'];
            $rules['phone'] = ['nullable', 'string', 'max:30'];
        }

        return $rules;
    }
}
