<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateItemRequest extends FormRequest
{
    public function authorize(): bool { return true; }

    public function rules(): array
    {
        return [
            'name'             => 'required|string|max:200',
            'description'      => 'nullable|string',
            'item_type'        => 'required|in:raw_fruit,finished_product,packaging',
            'item_category_id' => 'nullable|exists:item_categories,id',
            'uom_id'           => 'required|exists:units_of_measure,id',
            'fruit_variety'    => 'nullable|string|max:150',
            'reorder_level'    => 'nullable|numeric|min:0',
            'shelf_life_days'  => 'nullable|integer|min:1',
            'standard_cost'    => 'nullable|numeric|min:0',
            'selling_price'    => 'nullable|numeric|min:0',
        ];
    }
}
