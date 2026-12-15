<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreSalesProductionOrderRequest extends FormRequest
{
    public function authorize(): bool { return true; }

    public function rules(): array
    {
        return [
            'sales_order_item_id' => 'required|integer|exists:sales_order_items,id',
            'target_date'         => 'nullable|date|after_or_equal:today',
            'notes'               => 'nullable|string|max:1000',
        ];
    }
}
