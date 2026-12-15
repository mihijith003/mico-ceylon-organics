<?php

namespace App\Http\Requests;

use App\Models\Item;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Order entered by Admin on a customer's behalf. */
class StoreSalesOrderRequest extends FormRequest
{
    public function authorize(): bool { return true; }

    public function rules(): array
    {
        return [
            'customer_id'          => ['required', Rule::exists('customers', 'id')->where('status', 1)->whereNull('deleted_at')],
            'order_date'           => 'required|date',
            'required_date'        => 'nullable|date|after_or_equal:order_date',
            'notes'                => 'nullable|string|max:2000',
            'action'               => 'nullable|in:draft,submit',
            ...$this->lineRules(),
        ];
    }

    protected function lineRules(): array
    {
        return [
            'lines'                => 'required|array|min:1|max:50',
            'lines.*.item_id'      => ['required', 'distinct', function ($attribute, $value, $fail) {
                $item = Item::with('uom')->find($value);
                if (! $item || $item->item_type !== 'finished_product' || ! $item->status || $item->trashed()) {
                    $fail('Choose an active finished product.');
                } elseif (! $item->isProducible()) {
                    $fail("{$item->name} is not set up for production (it needs a source fruit, a yield ratio and the unit KG).");
                }
            }],
            'lines.*.qty_ordered'  => 'required|numeric|gt:0|max:99999999',
            'lines.*.unit_price'   => 'nullable|numeric|min:0|max:99999999',
            'lines.*.remarks'      => 'nullable|string|max:500',
        ];
    }

    public function messages(): array
    {
        return [
            'lines.required'         => 'Add at least one product line.',
            'lines.min'              => 'Add at least one product line.',
            'lines.*.item_id.required' => 'Choose a product on every line.',
            'lines.*.item_id.distinct' => 'A product can appear only once per order.',
            'lines.*.qty_ordered.required' => 'Enter a quantity on every line.',
            'lines.*.qty_ordered.gt' => 'Quantities must be greater than zero.',
        ];
    }
}
