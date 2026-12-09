<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateCustomerRequest extends FormRequest
{
    public function authorize(): bool { return true; }

    public function rules(): array
    {
        return [
            'name'             => 'required|string|max:200',
            'customer_type'    => 'nullable|string|max:100',
            'contact_person'   => 'nullable|string|max:150',
            'email'            => 'nullable|email|max:200',
            'phone'            => 'nullable|string|max:30',
            'mobile'           => 'nullable|string|max:30',
            'billing_address'  => 'nullable|string',
            'delivery_address' => 'nullable|string',
            'city'             => 'nullable|string|max:100',
            'tax_number'       => 'nullable|string|max:50',
            'credit_terms'     => 'nullable|string|max:255',
            'credit_limit'     => 'nullable|numeric|min:0',
            'notes'            => 'nullable|string',
        ];
    }
}
