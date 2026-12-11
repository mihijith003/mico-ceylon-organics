<?php

namespace App\Http\Requests;

use App\Models\Grn;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreGrnRequest extends FormRequest
{
    public function authorize(): bool { return true; }

    /** Drop untouched lines (qty_received empty or 0) so only real receipts are validated. */
    protected function prepareForValidation(): void
    {
        $items = $this->input('items');
        if (is_array($items)) {
            $items = array_values(array_filter($items, function ($row) {
                return is_array($row) && isset($row['qty_received']) && $row['qty_received'] !== ''
                    && is_numeric($row['qty_received']) && (float) $row['qty_received'] > 0
                    || (is_array($row) && isset($row['qty_received']) && ! is_numeric($row['qty_received']) && $row['qty_received'] !== '');
            }));
            $this->merge(['items' => $items]);
        }
    }

    /** The PO this GRN belongs to (from payload on create, from the GRN on update). */
    protected function purchaseOrder(): ?PurchaseOrder
    {
        if ($id = $this->route('id')) {
            return Grn::find($id)?->purchaseOrder;
        }
        return PurchaseOrder::find($this->input('purchase_order_id'));
    }

    public function rules(): array
    {
        $rules = [
            'received_date'       => 'required|date',
            'storage_location_id' => ['required', Rule::exists('storage_locations', 'id')->where('status', 1)->whereNull('deleted_at')],
            'notes'               => 'nullable|string|max:5000',
            'action'              => 'nullable|in:draft,complete',
            'vi_mode'             => 'nullable|in:none,existing,inline',
            'vehicle_inspection_id' => 'required_if:vi_mode,existing|nullable|exists:vehicle_inspections,id,deleted_at,NULL',
            'vi.vehicle_number'   => 'required_if:vi_mode,inline|nullable|string|max:30',
            'vi.driver_name'      => 'nullable|string|max:150',
            'vi.driver_contact'   => 'nullable|string|max:30',
            'vi.overall_result'   => 'required_if:vi_mode,inline|nullable|in:passed,conditional,rejected',
            'vi.general_remarks'  => 'nullable|string|max:2000',
            'vi.results'          => 'required_if:vi_mode,inline|nullable|array',
            'vi.results.*.is_compliant' => 'nullable|in:0,1,true,false',
            'vi.results.*.comments'     => 'nullable|string|max:500',

            'items'                            => 'required|array|min:1',
            'items.*.purchase_order_item_id'   => 'required|distinct|integer',
            'items.*.qty_received'             => 'required|numeric|gt:0|max:999999999',
            'items.*.qty_rejected'             => 'nullable|numeric|min:0|max:999999999',
            'items.*.unit_cost'                => 'nullable|numeric|min:0|max:99999999',
            'items.*.expiry_date'              => 'nullable|date',
            'items.*.storage_location_id'      => ['nullable', Rule::exists('storage_locations', 'id')->where('status', 1)->whereNull('deleted_at')],
            'items.*.notes'                    => 'nullable|string|max:1000',
        ];

        if (! $this->route('id')) {
            $rules['purchase_order_id'] = 'required|exists:purchase_orders,id,deleted_at,NULL';
        }

        return $rules;
    }

    public function messages(): array
    {
        return [
            'items.required'               => 'Enter a received quantity for at least one line.',
            'items.min'                    => 'Enter a received quantity for at least one line.',
            'items.*.qty_received.gt'      => 'Received quantity must be greater than zero.',
            'items.*.purchase_order_item_id.distinct' => 'A PO line can only appear once in a GRN.',
            'vehicle_inspection_id.required_if'       => 'Select an existing Vehicle Inspection or switch mode.',
            'vi.vehicle_number.required_if'           => 'Vehicle registration number is required for inline inspection.',
            'vi.overall_result.required_if'           => 'Select an overall inspection outcome.',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $v) {
            if ($v->errors()->isNotEmpty()) {
                return;
            }

            if ($id = $this->route('id')) {
                $grn = Grn::find($id);
                if ($grn && ! $grn->isEditable()) {
                    return;
                }
            }

            $po = $this->purchaseOrder();
            if (! $po || ! in_array($po->status, ['issued', 'partially_received'], true)) {
                $v->errors()->add('purchase_order_id', 'Goods can only be received against an issued or partially received purchase order.');
                return;
            }

            foreach ($this->input('items', []) as $i => $row) {
                $line = PurchaseOrderItem::where('purchase_order_id', $po->id)->find($row['purchase_order_item_id']);
                if (! $line) {
                    $v->errors()->add("items.$i.purchase_order_item_id", 'This line does not belong to the selected purchase order.');
                    continue;
                }

                $received = (float) $row['qty_received'];
                $rejected = (float) ($row['qty_rejected'] ?? 0);

                if ($rejected > $received) {
                    $v->errors()->add("items.$i.qty_rejected", 'Rejected quantity cannot exceed received quantity.');
                    continue;
                }

                $accepted  = round($received - $rejected, 3);
                $remaining = round((float) $line->qty_ordered - (float) $line->qty_received, 3);
                if ($accepted > $remaining) {
                    $v->errors()->add("items.$i.qty_received", "Accepted quantity ({$accepted}) exceeds the remaining PO quantity ({$remaining}).");
                }
            }
        });
    }
}