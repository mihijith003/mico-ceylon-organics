<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class RecordTemperatureRequest extends FormRequest
{
    public function authorize(): bool { return true; }

    public function rules(): array
    {
        return [
            'dryer_id'                => 'required|integer|exists:dryers,id',
            'temperature_c'           => 'required|numeric|between:-50,500',
            'recorded_by_employee_id' => 'required|integer|exists:employees,id',
            'notes'                   => 'nullable|string|max:500',
        ];
    }
}
