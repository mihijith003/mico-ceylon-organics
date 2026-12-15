<?php

namespace App\Http\Requests;

/** Order placed by a customer in the portal: no customer, order date or price from the form. */
class StoreCustomerOrderRequest extends StoreSalesOrderRequest
{
    public function rules(): array
    {
        $lines = $this->lineRules();
        unset($lines['lines.*.unit_price']);

        return [
            'required_date' => 'nullable|date|after_or_equal:today',
            'notes'         => 'nullable|string|max:2000',
            'action'        => 'nullable|in:draft,submit',
            ...$lines,
        ];
    }
}
