<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StorePurchaseOrderRequest extends FormRequest
{
    public function authorize(): bool { return true; }

    public function rules(): array
    {
        return [
            'supplier_id'            => ['required', Rule::exists('suppliers', 'id')->where('status', 1)->whereNull('deleted_at')],
            'order_date'             => 'required|date',
            'expected_delivery_date' => 'nullable|date|after_or_equal:order_date',
            'discount_amount'        => 'nullable|numeric|min:0|max:999999999',
            'terms_conditions'       => 'nullable|string|max:5000',
            'notes'                  => 'nullable|string|max:5000',
            'action'                 => 'nullable|in:draft,issue',

            'items'                  => 'required|array|min:1',
            'items.*.item_id'        => ['required', 'distinct', Rule::exists('items', 'id')->where('status', 1)->whereNull('deleted_at')],
            'items.*.uom_id'         => ['required', Rule::exists('units_of_measure', 'id')->whereNull('deleted_at')],
            'items.*.qty_ordered'    => 'required|numeric|gt:0|max:999999999',
            'items.*.unit_price'     => 'required|numeric|min:0|max:99999999',
            'items.*.tax_rate'       => 'nullable|numeric|min:0|max:100',
            'items.*.remarks'        => 'nullable|string|max:1000',
        ];
    }

    public function messages(): array
    {
        return [
            'items.required'            => 'Add at least one line item.',
            'items.min'                 => 'Add at least one line item.',
            'items.*.item_id.distinct'  => 'The same item cannot appear twice in a purchase order.',
            'items.*.item_id.required'  => 'Select an item for every line.',
            'items.*.item_id.exists'    => 'A selected item is not active or does not exist.',
            'items.*.qty_ordered.gt'    => 'Quantity must be greater than zero.',
        ];
    }
}
