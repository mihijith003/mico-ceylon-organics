<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateSupplierRequest extends FormRequest
{
    public function authorize(): bool { return true; }

    public function rules(): array
    {
        return [
            'name'          => 'required|string|max:200',
            'contact_person'=> 'nullable|string|max:150',
            'email'         => 'nullable|email|max:200',
            'phone'         => 'nullable|string|max:30',
            'mobile'        => 'nullable|string|max:30',
            'address'       => 'nullable|string',
            'city'          => 'nullable|string|max:100',
            'tax_number'    => 'nullable|string|max:50',
            'payment_terms' => 'nullable|string|max:255',
            'notes'         => 'nullable|string',
        ];
    }
}
