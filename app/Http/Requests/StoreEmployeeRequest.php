<?php

namespace App\Http\Requests;

use App\Models\Employee;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
class StoreEmployeeRequest extends FormRequest
{
    public function authorize(): bool { return true; }

    public function rules(): array
    {
        return [
            'name'        => 'required|string|max:150',
            'designation' => ['required', Rule::in(array_keys(Employee::DESIGNATIONS))],
            'phone'       => 'nullable|string|max:30',
            'user_id'     => ['nullable', 'exists:users,id', Rule::unique('employees', 'user_id')->ignore($this->route('id'))],
        ];
    }

    public function messages(): array
    {
        return ['user_id.unique' => 'That user account is already linked to another employee.'];
    }
}
