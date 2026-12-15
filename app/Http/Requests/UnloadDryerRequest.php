<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UnloadDryerRequest extends FormRequest
{
    public function authorize(): bool { return true; }

    public function rules(): array
    {
        return [
            'dried_qty_out'           => 'required|numeric|min:0|max:99999999',
            'unloaded_by_employee_id' => 'required|integer|exists:employees,id',
            'notes'                   => 'nullable|string|max:1000',
        ];
    }
}
