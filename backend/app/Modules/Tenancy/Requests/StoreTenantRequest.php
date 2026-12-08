<?php

namespace App\Modules\Tenancy\Requests;

use App\Models\Tenant;
use App\Models\User;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreTenantRequest extends FormRequest
{
    /**
     * @var list<string>
     */
    private const RESERVED_SLUGS = [
        'www',
        'api',
        'admin',
        'central',
        'localhost',
    ];

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $updates = [];

        if (is_string($this->input('slug'))) {
            $updates['slug'] = mb_strtolower(trim($this->input('slug')));
        }

        if (is_array($this->input('admin')) && is_string($this->input('admin.email'))) {
            $admin = $this->input('admin');
            $admin['email'] = mb_strtolower(trim($admin['email']));
            $updates['admin'] = $admin;
        }

        if ($updates !== []) {
            $this->merge($updates);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'slug' => [
                'required',
                'string',
                'max:63',
                'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/',
                Rule::notIn(self::RESERVED_SLUGS),
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (is_string($value) && Tenant::query()->whereRaw('lower(slug) = ?', [mb_strtolower($value)])->exists()) {
                        $fail('The slug has already been taken.');
                    }
                },
            ],
            'timezone' => ['sometimes', 'required', 'string', 'timezone:all'],
            'settings' => ['sometimes', 'array'],
            'settings.cancellation_min_hours' => ['sometimes', 'integer', 'min:0', 'max:72'],
            'settings.booking_max_days_ahead' => ['sometimes', 'integer', 'min:1', 'max:365'],
            'settings.allow_patient_overlap' => ['sometimes', 'boolean'],
            'settings.slot_minutes' => ['sometimes', 'array', 'min:1'],
            'settings.slot_minutes.*' => ['integer', 'distinct', 'in:15,20,30,45,60'],
            'settings.branding' => ['sometimes', 'array'],
            'settings.branding.primary_color' => ['sometimes', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'settings.branding.logo_url' => ['sometimes', 'nullable', 'url', 'max:2048'],
            'admin' => ['required', 'array'],
            'admin.name' => ['required', 'string', 'max:120'],
            'admin.email' => [
                'required',
                'string',
                'email',
                'max:255',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (is_string($value) && User::withoutTenantScope()->whereRaw('lower(email) = ?', [mb_strtolower($value)])->exists()) {
                        $fail('The admin email has already been taken.');
                    }
                },
            ],
            'admin.password' => ['required', 'string', 'min:8'],
        ];
    }
}
