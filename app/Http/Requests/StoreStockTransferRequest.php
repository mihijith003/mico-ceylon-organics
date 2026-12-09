<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreStockTransferRequest extends FormRequest
{
    public function authorize(): bool { return true; }

    public function rules(): array
    {
        return [
            'stock_batch_id'             => ['required', Rule::exists('stock_batches', 'id')->whereNull('deleted_at')],
            'target_storage_location_id' => ['required', Rule::exists('storage_locations', 'id')->where('status', 1)->whereNull('deleted_at')],
            'qty'                        => 'required|numeric|gt:0|max:999999999',
            'notes'                      => 'nullable|string|max:1000',
        ];
    }

    public function messages(): array
    {
        return [
            'qty.gt' => 'Transfer quantity must be greater than zero.',
        ];
    }
}
