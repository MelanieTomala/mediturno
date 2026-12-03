<?php

namespace App\Modules\Specialties\Requests;

use App\Models\Specialty;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

class StoreSpecialtyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => [
                'required',
                'string',
                'max:100',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (is_string($value) && Specialty::whereRaw('lower(name) = ?', [mb_strtolower(trim($value))])->exists()) {
                        $fail('The specialty name has already been taken.');
                    }
                },
            ],
            'description' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
