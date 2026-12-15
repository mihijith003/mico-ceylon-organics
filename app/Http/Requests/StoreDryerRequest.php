<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
class StoreDryerRequest extends FormRequest
{
    public function authorize(): bool { return true; }

    public function rules(): array
    {
        return [
            'name'        => 'required|string|max:100',
            'capacity_kg' => 'nullable|numeric|gt:0|max:999999',
            'min_temp_c'  => 'nullable|numeric|min:0|max:300',
            'max_temp_c'  => ['nullable', 'numeric', 'min:0', 'max:300', ...($this->filled('min_temp_c') ? ['gt:min_temp_c'] : [])],
            // 'in_use' is only ever set by loading a dryer.
            'status'      => 'nullable|in:available,maintenance',
        ];
    }

    public function messages(): array
    {
        return ['max_temp_c.gt' => 'Maximum temperature must be higher than the minimum.'];
    }
}
