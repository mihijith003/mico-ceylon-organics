<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateUomRequest extends FormRequest
{
    public function authorize(): bool { return true; }

    public function rules(): array
    {
        return [
            'code' => ['required', 'string', 'max:10', Rule::unique('units_of_measure', 'code')->ignore($this->route('id'))->whereNull('deleted_at')],
            'name' => 'required|string|max:100',
        ];
    }
}
