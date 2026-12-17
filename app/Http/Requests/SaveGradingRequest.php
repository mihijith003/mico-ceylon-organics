<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class SaveGradingRequest extends FormRequest
{
    public function authorize(): bool { return true; }

    public function rules(): array
    {
        return [
            'lines'                 => 'nullable|array|max:50',
            'lines.*.grade_id'      => 'required|integer|exists:grades,id',
            'lines.*.qty'           => 'nullable|numeric|min:0|max:99999999',
            'lines.*.remarks'       => 'nullable|string|max:500',
            'graded_by_employee_id' => 'nullable|integer|exists:employees,id',
            'graded_at'             => 'nullable|date',
            'notes'                 => 'nullable|string|max:1000',
            'unaccounted_reason'    => 'nullable|string|max:1000',
        ];
    }
}
