<?php

namespace App\Modules\Admin\Requests;

use App\Enums\Role;
use App\Models\User;
use App\Modules\Tenancy\Services\TenantContext;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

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
        $tenantId = app(TenantContext::class)->id();

        $rules = [
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'required',
                'email',
                'max:255',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (is_string($value) && User::whereRaw('lower(email) = ?', [mb_strtolower($value)])->exists()) {
                        $fail('The email has already been taken.');
                    }
                },
            ],
            'password' => ['required', 'string', 'min:8'],
            'role' => ['required', 'string', 'in:admin,patient'],
            'is_active' => ['sometimes', 'boolean'],
        ];

        if ($this->input('role') === Role::Patient->value) {
            $rules['document_number'] = [
                'required',
                'string',
                'max:30',
                Rule::unique('patients', 'document_number')->where('tenant_id', $tenantId),
            ];
            $rules['birth_date'] = ['nullable', 'date', 'before:today'];
            $rules['phone'] = ['nullable', 'string', 'max:30'];
        }

        return $rules;
    }
}
