<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class LoadDryerRequest extends FormRequest
{
    public function authorize(): bool { return true; }

    public function rules(): array
    {
        return [
            'dryer_id'              => 'required|integer|exists:dryers,id',
            'loaded_qty'            => 'required|numeric|gt:0|max:99999999',
            'loaded_by_employee_id' => 'required|integer|exists:employees,id',
            'confirm_over_capacity' => 'nullable|boolean',
            'notes'                 => 'nullable|string|max:1000',
        ];
    }

    public function messages(): array
    {
        return ['loaded_qty.gt' => 'The quantity loaded must be more than zero.'];
    }
}
