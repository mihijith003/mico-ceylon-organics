<?php

namespace App\Http\Requests;

use App\Models\DailyFruitBatch;
use App\Models\ProductionOrder;
use App\Models\StockBatch;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreProductionOrderRequest extends FormRequest
{
    public function authorize(): bool { return true; }

    public function rules(): array
    {
        return [
            'order_reference'            => 'nullable|string|max:100',
            'customer_id'                => ['nullable', Rule::exists('customers', 'id')->whereNull('deleted_at')],
            'process_type'               => 'required|in:dehydrated,bottled',
            'production_date'            => 'required|date',
            'finished_item_id'           => ['required', Rule::exists('items', 'id')->where('item_type', 'finished_product')->where('status', 1)->whereNull('deleted_at')],
            'target_storage_location_id' => ['required', Rule::exists('storage_locations', 'id')->where('status', 1)->whereNull('deleted_at')],
            'finished_qty_produced'      => 'required|numeric|gt:0|max:999999999',
            'labor_cost'                 => 'nullable|numeric|min:0|max:99999999',
            'utility_energy_cost'        => 'nullable|numeric|min:0|max:99999999',
            'other_overhead_cost'        => 'nullable|numeric|min:0|max:99999999',
            'notes'                      => 'nullable|string|max:5000',
            'action'                     => 'nullable|in:draft,complete',

            'fruit_lines'                        => 'required|array|min:1',
            'fruit_lines.*.daily_fruit_batch_id' => ['required', 'distinct', Rule::exists('daily_fruit_batches', 'id')->whereNull('deleted_at')],
            'fruit_lines.*.gross_picked_qty'     => 'required|numeric|gt:0|max:999999999',
            'fruit_lines.*.rotten_qty'           => 'nullable|numeric|min:0|max:999999999',
            'fruit_lines.*.peel_qty'             => 'nullable|numeric|min:0|max:999999999',
            'fruit_lines.*.flesh_qty'            => 'required|numeric|gt:0|max:999999999',
            'fruit_lines.*.remarks'              => 'nullable|string|max:1000',

            'packaging_lines'                  => 'nullable|array',
            'packaging_lines.*.stock_batch_id' => ['required', 'distinct', Rule::exists('stock_batches', 'id')->where('status', 'active')->whereNull('deleted_at')],
            'packaging_lines.*.qty_used'       => 'required|numeric|gt:0|max:999999999',
        ];
    }

    public function messages(): array
    {
        return [
            'fruit_lines.required'                        => 'Add at least one Daily Fruit Batch sorting line.',
            'fruit_lines.min'                             => 'Add at least one Daily Fruit Batch sorting line.',
            'fruit_lines.*.daily_fruit_batch_id.distinct' => 'Each Daily Fruit Batch can only appear once per order.',
            'packaging_lines.*.stock_batch_id.distinct'   => 'Each packaging batch can only appear once per order.',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $v) {
            if ($v->errors()->isNotEmpty()) {
                return;
            }

            if ($id = $this->route('id')) {
                $order = ProductionOrder::find($id);
                if ($order && ! $order->isEditable()) {
                    return;
                }
            }

            foreach ($this->input('fruit_lines', []) as $i => $row) {
                $batch  = DailyFruitBatch::find($row['daily_fruit_batch_id']);
                $gross  = round((float) $row['gross_picked_qty'], 3);
                $rotten = round((float) ($row['rotten_qty'] ?? 0), 3);
                $peel   = round((float) ($row['peel_qty'] ?? 0), 3);
                $flesh  = round((float) $row['flesh_qty'], 3);

                if ($batch && $gross > round((float) $batch->qty_remaining, 3)) {
                    $v->errors()->add("fruit_lines.$i.gross_picked_qty", "Gross picked ({$gross}) exceeds batch {$batch->batch_code} remaining ({$batch->qty_remaining}).");
                }
                if ($rotten >= $gross) {
                    $v->errors()->add("fruit_lines.$i.rotten_qty", 'Rotten quantity must be less than gross picked quantity.');
                    continue;
                }
                $ripe = round($gross - $rotten, 3);
                if (round($peel + $flesh, 3) > $ripe) {
                    $v->errors()->add("fruit_lines.$i.flesh_qty", "Peel + Flesh cannot exceed Ripe quantity ({$ripe}).");
                }
            }

            foreach ($this->input('packaging_lines', []) as $i => $row) {
                $batch = StockBatch::find($row['stock_batch_id']);
                $qty   = round((float) $row['qty_used'], 3);
                if ($batch && $qty > round((float) $batch->qty_on_hand, 3)) {
                    $v->errors()->add("packaging_lines.$i.qty_used", "Qty used ({$qty}) exceeds batch {$batch->batch_no} on hand ({$batch->qty_on_hand}).");
                }
            }
        });
    }
}
