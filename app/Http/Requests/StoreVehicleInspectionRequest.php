<?php

namespace App\Http\Requests;

use App\Models\VehicleInspectionChecklistItem;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class StoreVehicleInspectionRequest extends FormRequest
{
    public function authorize(): bool { return true; }

    protected function prepareForValidation(): void
    {
        if ($this->filled('vehicle_number')) {
            $this->merge([
                'vehicle_number' => strtoupper(trim((string) $this->input('vehicle_number'))),
            ]);
        }
    }

    public function rules(): array
    {
        return [
            'vehicle_number'    => 'required|string|max:30',
            'driver_name'       => 'nullable|string|max:150',
            'driver_contact'    => 'nullable|string|max:30',
            'inspection_date'   => 'required|date',
            'supplier_id'       => 'nullable|exists:suppliers,id,deleted_at,NULL',
            'purchase_order_id' => 'nullable|exists:purchase_orders,id,deleted_at,NULL',
            'grn_id'            => 'nullable|exists:grns,id,deleted_at,NULL',
            'overall_result'    => 'required|in:passed,conditional,rejected',
            'general_remarks'   => 'required_if:overall_result,rejected|nullable|string|max:2000',
            'results'           => 'required|array|min:1',
            'results.*.is_compliant' => 'required|in:0,1,true,false',
            'results.*.comments'     => 'nullable|string|max:500',
        ];
    }

    public function messages(): array
    {
        return [
            'general_remarks.required_if' => 'General remarks are required when the vehicle is rejected.',
            'results.required'            => 'Please complete the inspection checklist.',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $v) {
            if ($v->errors()->isNotEmpty()) {
                return;
            }

            $results = $this->input('results', []);
            $activeItems = VehicleInspectionChecklistItem::active()->get();

            foreach ($activeItems as $item) {
                if (! array_key_exists($item->id, $results)) {
                    $v->errors()->add("results.{$item->id}", "Checklist item '{$item->name}' must be answered.");
                    continue;
                }
                $row = $results[$item->id];
                $compliant = filter_var($row['is_compliant'] ?? null, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
                if ($item->is_critical && $compliant === false && empty(trim((string) ($row['comments'] ?? '')))) {
                    $v->errors()->add("results.{$item->id}.comments", "Comments are required when '{$item->name}' is marked No.");
                }
            }
        });
    }
}
