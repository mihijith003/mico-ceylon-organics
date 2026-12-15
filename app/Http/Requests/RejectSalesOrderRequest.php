<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class RejectSalesOrderRequest extends FormRequest
{
    public function authorize(): bool { return true; }

    public function rules(): array
    {
        return ['reason' => 'required|string|min:3|max:1000'];
    }

    public function messages(): array
    {
        return ['reason.required' => 'Give a reason for rejecting the order.'];
    }
}
