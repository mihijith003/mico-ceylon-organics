<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreUserRequest extends FormRequest
{
    public function authorize(): bool { return true; }

    public function messages(): array
    {
        return ['customer_id.required_if' => 'Choose the customer this login belongs to.'];
    }

    public function rules(): array
    {
        return [
            'name'        => 'required|string|max:255',
            'email'       => 'required|email|max:255|unique:users,email',
            'password'    => 'required|string|min:8|confirmed',
            'role'        => 'required|in:Admin,Supplier,Customer,Production Staff',
            'supplier_id' => 'nullable|exists:suppliers,id',
            'customer_id' => 'nullable|required_if:role,Customer|exists:customers,id',
        ];
    }
}
