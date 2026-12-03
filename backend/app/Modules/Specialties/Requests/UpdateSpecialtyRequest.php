<?php

namespace App\Modules\Specialties\Requests;

use App\Models\Specialty;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

class UpdateSpecialtyRequest extends FormRequest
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
        /** @var Specialty $specialty */
        $specialty = $this->route('specialty');

        return [
            'name' => [
                'sometimes',
                'required',
                'string',
                'max:100',
                function (string $attribute, mixed $value, Closure $fail) use ($specialty): void {
                    if (
                        is_string($value)
                        && Specialty::whereRaw('lower(name) = ?', [mb_strtolower(trim($value))])
                            ->where('id', '!=', $specialty->id)
                            ->exists()
                    ) {
                        $fail('The specialty name has already been taken.');
                    }
                },
            ],
            'description' => ['sometimes', 'nullable', 'string', 'max:1000'],
        ];
    }
}
