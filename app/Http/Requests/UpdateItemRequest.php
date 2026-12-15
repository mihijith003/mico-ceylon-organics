<?php

namespace App\Http\Requests;

use App\Models\Item;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateItemRequest extends FormRequest
{
    public function authorize(): bool { return true; }

    public function messages(): array
    {
        return [
            'source_item_id.required_if' => 'Choose the source fruit for a finished product.',
            'yield_ratio.required_if'    => 'Enter the yield ratio for a finished product.',
        ];
    }

    public function rules(): array
    {
        return [
            'name'             => 'required|string|max:200',
            'description'      => 'nullable|string',
            'item_type'        => ['required', 'in:raw_fruit,finished_product,packaging',
                // A fruit that products are made from must stay a raw fruit.
                function ($attribute, $value, $fail) {
                    if ($value !== 'raw_fruit' && Item::where('source_item_id', $this->route('id'))->exists()) {
                        $fail('This item is the source fruit of a finished product, so it must stay a raw fruit.');
                    }
                }],
            'item_category_id' => 'nullable|exists:item_categories,id',
            'uom_id'           => 'required|exists:units_of_measure,id',
            'fruit_variety'    => 'nullable|string|max:150',
            'reorder_level'    => 'nullable|numeric|min:0',
            'shelf_life_days'  => 'nullable|integer|min:1',
            'standard_cost'    => 'nullable|numeric|min:0',
            'selling_price'    => 'nullable|numeric|min:0',
            'source_item_id'   => ['nullable', 'required_if:item_type,finished_product',
                Rule::exists('items', 'id')->where('item_type', 'raw_fruit')->whereNull('deleted_at')],
            'yield_ratio'      => 'nullable|required_if:item_type,finished_product|numeric|gt:0|max:99999',
        ];
    }
}
