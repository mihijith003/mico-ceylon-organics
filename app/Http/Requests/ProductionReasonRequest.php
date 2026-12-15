<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** A reason typed in when cancelling or closing something in production. */
class ProductionReasonRequest extends FormRequest
{
    public function authorize(): bool { return true; }

    public function rules(): array
    {
        return ['reason' => 'required|string|min:3|max:1000'];
    }

    public function messages(): array
    {
        return ['reason.required' => 'Please give a reason.'];
    }
}
