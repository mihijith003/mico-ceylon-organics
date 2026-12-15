<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreProductionBatchRequest extends FormRequest
{
    public function authorize(): bool { return true; }

    public function rules(): array
    {
        return [
            'planned_qty'     => 'required|numeric|gt:0|max:99999999',
            'batch_date'      => 'required|date',
            'override_reason' => 'nullable|string|max:500',
            'notes'           => 'nullable|string|max:1000',
        ];
    }

    public function messages(): array
    {
        return ['planned_qty.gt' => 'The batch quantity must be more than zero.'];
    }
}
