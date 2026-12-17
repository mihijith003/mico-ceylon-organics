<?php

namespace App\Http\Requests;

class FinalizeGradingRequest extends SaveGradingRequest
{
    public function rules(): array
    {
        return array_merge(parent::rules(), [
            'lines'                 => 'required|array|min:1|max:50',
            'graded_by_employee_id' => 'required|integer|exists:employees,id',
        ]);
    }

    public function messages(): array
    {
        return [
            'lines.required'                 => 'Enter a quantity for at least one grade before finalizing.',
            'graded_by_employee_id.required' => 'Choose who graded this batch.',
        ];
    }
}
