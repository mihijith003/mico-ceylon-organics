<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreStockAdjustmentRequest extends FormRequest
{
    public function authorize(): bool { return true; }

    public function rules(): array
    {
        return [
            'stock_batch_id'  => ['required', Rule::exists('stock_batches', 'id')->whereNull('deleted_at')],
            'adjustment_type' => 'required|in:ADJUSTMENT_IN,ADJUSTMENT_OUT',
            'qty'             => 'required|numeric|gt:0|max:999999999',
            'notes'           => 'required|string|min:3|max:1000',
        ];
    }

    public function messages(): array
    {
        return [
            'qty.gt'         => 'Adjustment quantity must be greater than zero.',
            'notes.required' => 'A reason / note is required for stock adjustments.',
        ];
    }
}
