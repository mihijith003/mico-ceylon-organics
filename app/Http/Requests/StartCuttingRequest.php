<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StartCuttingRequest extends FormRequest
{
    public function authorize(): bool { return true; }

    public function rules(): array
    {
        return [
            'cut_shape_id'       => 'required|integer|exists:cut_shapes,id',
            'cutter_employee_id' => 'required|integer|exists:employees,id',
            'peeler_employee_id' => 'nullable|integer|exists:employees,id|different:cutter_employee_id',
            'qty_in'             => 'required|numeric|gt:0|max:99999999',
            'notes'              => 'nullable|string|max:1000',
        ];
    }

    public function messages(): array
    {
        return [
            'qty_in.gt'                    => 'The quantity going into cutting must be more than zero.',
            'peeler_employee_id.different' => 'The peeler and the cutter must be different people.',
        ];
    }
}
