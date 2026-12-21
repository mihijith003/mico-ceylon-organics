<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** One round of sorting and issue: per lot the picked, ripe, unripe, rotten and damaged quantities. */
class IssueRawRoundRequest extends FormRequest
{
    public function authorize(): bool { return true; }

    public function rules(): array
    {
        return [
            'lines'                    => 'required|array|min:1|max:60',
            'lines.*.stock_batch_id'   => 'required|integer|exists:stock_batches,id',
            'lines.*.picked'           => 'nullable|numeric|min:0|max:99999999',
            'lines.*.ripe'             => 'nullable|numeric|min:0|max:99999999',
            'lines.*.unripe'           => 'nullable|numeric|min:0|max:99999999',
            'lines.*.rotten'           => 'nullable|numeric|min:0|max:99999999',
            'lines.*.damaged'          => 'nullable|numeric|min:0|max:99999999',
            'lines.*.waste_reason'     => 'nullable|string|max:100',
            'lines.*.notes'            => 'nullable|string|max:500',
            'sorted_by_employee_id'    => 'required|integer|exists:employees,id',
            'override_reason'          => 'nullable|string|max:1000',
        ];
    }

    public function messages(): array
    {
        return [
            'lines.required'                 => 'Enter the quantities for at least one lot.',
            'sorted_by_employee_id.required' => 'Choose who sorted the fruit.',
        ];
    }
}
