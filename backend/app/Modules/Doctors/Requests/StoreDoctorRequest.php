<?php

namespace App\Modules\Doctors\Requests;

use App\Models\User;
use App\Modules\Tenancy\Services\TenantContext;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreDoctorRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('email') && is_string($this->email)) {
            $this->merge(['email' => mb_strtolower(trim($this->email))]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $tenantId = app(TenantContext::class)->id();

        return [
            'name' => ['required', 'string', 'max:120'],
            'email' => [
                'required',
                'string',
                'email',
                'max:255',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (is_string($value) && User::withoutTenantScope()->whereRaw('lower(email) = ?', [mb_strtolower($value)])->exists()) {
                        $fail('The email has already been taken.');
                    }
                },
            ],
            'password' => ['required', 'string', 'min:8'],
            'license_number' => [
                'required',
                'string',
                'max:30',
                Rule::unique('doctors', 'license_number')->where('tenant_id', $tenantId),
            ],
            'phone' => ['nullable', 'string', 'max:20'],
            'bio' => ['nullable', 'string', 'max:2000'],
            'specialty_ids' => ['required', 'array', 'min:1'],
            'specialty_ids.*' => [
                'integer',
                'distinct',
                Rule::exists('specialties', 'id')
                    ->where('is_active', true)
                    ->where('tenant_id', $tenantId),
            ],
        ];
    }
}
