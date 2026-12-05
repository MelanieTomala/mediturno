<?php

namespace App\Modules\Admin\Requests;

use App\Models\User;
use App\Modules\Tenancy\Services\TenantContext;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateAdminUserRequest extends FormRequest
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
        /** @var User $target */
        $target = $this->route('user');
        $tenantId = app(TenantContext::class)->id();

        $rules = [
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'email' => [
                'sometimes',
                'required',
                'email',
                'max:255',
                function (string $attribute, mixed $value, Closure $fail) use ($target): void {
                    if (
                        is_string($value)
                        && User::whereRaw('lower(email) = ?', [mb_strtolower($value)])
                            ->where('id', '!=', $target->id)
                            ->exists()
                    ) {
                        $fail('The email has already been taken.');
                    }
                },
            ],
            'password' => ['sometimes', 'nullable', 'string', 'min:8'],
        ];

        if ($target->isPatient()) {
            $patientId = $target->patient?->id;

            $rules['document_number'] = [
                'sometimes',
                'required',
                'string',
                'max:30',
                Rule::unique('patients', 'document_number')
                    ->where('tenant_id', $tenantId)
                    ->ignore($patientId),
            ];
            $rules['birth_date'] = ['sometimes', 'nullable', 'date', 'before:today'];
            $rules['phone'] = ['sometimes', 'nullable', 'string', 'max:30'];
        }

        return $rules;
    }
}
