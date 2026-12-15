<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class CorrectCuttingTimesRequest extends FormRequest
{
    public function authorize(): bool { return true; }

    public function rules(): array
    {
        return [
            'started_at' => 'required|date',
            'ended_at'   => 'nullable|date',
            'reason'     => 'required|string|min:3|max:1000',
        ];
    }

    public function messages(): array
    {
        return ['reason.required' => 'Give a reason for changing the times.'];
    }
}
