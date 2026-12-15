<?php

namespace App\Services;

use App\Models\DailyFruitBatch;
use App\Models\DailyFruitBatchSource;
use App\Models\ProductionBatch;
use App\Models\SalesProductionOrder;
use App\Models\StockBatch;
use App\Models\StockTransaction;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/** Issues raw fruit to a production batch first-expiry-first-out, and puts it back if the batch is cancelled. */
class RawIssueService
{
    private const EPS = 0.0005;

    /** Usable stock for a raw item: not exhausted, not expired, earliest expiry first, undated last. */
    private function eligible(int $rawItemId): Builder
    {
        return StockBatch::where('item_id', $rawItemId)
            ->where('status', 'active')
            ->where('qty_on_hand', '>', 0)
            ->where(fn ($q) => $q->whereNull('expiry_date')->orWhereDate('expiry_date', '>=', today()))
            ->orderByRaw('expiry_date IS NULL')
            ->orderBy('expiry_date')
            ->orderBy('id');
    }

    /** What an issue would take right now. Nothing is written. */
    public function preview(ProductionBatch $batch): array
    {
        $prd      = $batch->productionOrder;
        $required = (float) $batch->raw_qty_planned;
        $left     = $required;
        $plan     = [];
        $available = 0.0;

        foreach ($this->eligible($prd->raw_item_id)->with('storageLocation')->get() as $stock) {
            $available += (float) $stock->qty_on_hand;
            if ($left > self::EPS) {
                $take   = round(min($left, (float) $stock->qty_on_hand), 3);
                $left   = round($left - $take, 3);
                $plan[] = ['stock_batch' => $stock, 'qty' => $take];
            }
        }

        return [
            'required'  => $required,
            'available' => round($available, 3),
            'shortfall' => round(max(0, $required - $available), 3),
            'plan'      => $plan,
        ];
    }

    public function issue(ProductionBatch $batch, User $by): ProductionBatch
    {
        return DB::transaction(function () use ($batch, $by) {
            $batch = ProductionBatch::lockForUpdate()->findOrFail($batch->id);
            $prd   = SalesProductionOrder::lockForUpdate()->findOrFail($batch->sales_production_order_id);

            if ($batch->status !== 'planned' || $batch->rawIssues()->exists()) {
                throw new RuntimeException("{$batch->batch_no} already has raw fruit issued or is no longer planned.");
            }
            if (! in_array($prd->status, ['planned', 'in_progress'], true)) {
                throw new RuntimeException("{$prd->prd_number} is {$prd->status}; raw fruit cannot be issued.");
            }

            $required = (float) $batch->raw_qty_planned;
            $stocks   = $this->eligible($prd->raw_item_id)->lockForUpdate()->get();
            $available = round((float) $stocks->sum('qty_on_hand'), 3);

            if ($available + self::EPS < $required) {
                throw new RuntimeException(sprintf(
                    'Not enough raw fruit. Required %s kg, available %s kg, short by %s kg. Nothing was issued.',
                    number_format($required, 3), number_format($available, 3), number_format($required - $available, 3)
                ));
            }

            $left = $required;
            foreach ($stocks as $stock) {
                if ($left <= self::EPS) {
                    break;
                }
                $take = round(min($left, (float) $stock->qty_on_hand), 3);
                $left = round($left - $take, 3);

                $stock->qty_on_hand = round((float) $stock->qty_on_hand - $take, 3);
                if ($stock->qty_on_hand <= self::EPS) {
                    $stock->qty_on_hand = 0;
                    $stock->status = 'exhausted';
                }
                $stock->save();

                $batch->rawIssues()->create([
                    'stock_batch_id' => $stock->id, 'qty' => $take, 'unit_cost' => $stock->unit_cost, 'issued_by' => $by->id,
                ]);
                $this->ledger($batch, $stock, 'PRODUCTION_OUT', 0, $take, "Raw issue to {$prd->prd_number}", $by);
                $this->syncDailyBatches($stock->id, -$take);
            }

            $batch->transitionTo('raw_issued', ['raw_qty_issued' => $required]);
            if ($prd->status === 'planned') {
                $prd->transitionTo('in_progress');
            }

            activity('production_batches')->performedOn($batch)->causedBy($by)
                ->log("Raw fruit issued to '{$batch->batch_no}': " . number_format($required, 3) . ' kg');

            return $batch;
        });
    }

    /** Cancel a batch that has not reached cutting; any raw fruit issued goes back to the same stock batches. */
    public function cancel(ProductionBatch $batch, string $reason, User $by): void
    {
        DB::transaction(function () use ($batch, $reason, $by) {
            $batch = ProductionBatch::lockForUpdate()->findOrFail($batch->id);

            if (! in_array($batch->status, ['planned', 'raw_issued'], true)) {
                throw new RuntimeException("{$batch->batch_no} is {$batch->status}; only a batch that has not started cutting can be cancelled.");
            }

            if ($batch->status === 'raw_issued') {
                foreach ($batch->rawIssues()->get() as $issue) {
                    $stock = StockBatch::lockForUpdate()->findOrFail($issue->stock_batch_id);
                    $stock->qty_on_hand = round((float) $stock->qty_on_hand + (float) $issue->qty, 3);
                    $stock->status = 'active';
                    $stock->save();

                    $this->ledger($batch, $stock, 'ADJUSTMENT_IN', (float) $issue->qty, 0, "Returned: {$batch->batch_no} cancelled", $by);
                    $this->syncDailyBatches($stock->id, (float) $issue->qty);
                }
            }

            $batch->transitionTo('cancelled', ['cancel_reason' => $reason]);
            activity('production_batches')->performedOn($batch)->causedBy($by)->log("Batch '{$batch->batch_no}' cancelled: {$reason}");
        });
    }

    private function ledger(ProductionBatch $batch, StockBatch $stock, string $type, float $in, float $out, string $notes, User $by): void
    {
        StockTransaction::create([
            'item_id'             => $stock->item_id,
            'stock_batch_id'      => $stock->id,
            'storage_location_id' => $stock->storage_location_id,
            'transaction_type'    => $type,
            'reference_type'      => 'PRODUCTION_BATCH',
            'reference_id'        => $batch->id,
            'reference_number'    => $batch->batch_no,
            'qty_in'              => $in,
            'qty_out'             => $out,
            'balance_qty_after'   => $stock->qty_on_hand,
            'unit_cost'           => $stock->unit_cost,
            'notes'               => $notes,
            'created_by'          => $by->id,
        ]);
    }

    /** Keep the daily fruit batch that grouped this stock batch in step with what is left. */
    private function syncDailyBatches(int $stockBatchId, float $change): void
    {
        $ids = DailyFruitBatchSource::where('stock_batch_id', $stockBatchId)->pluck('daily_fruit_batch_id')->unique();

        foreach (DailyFruitBatch::whereIn('id', $ids)->lockForUpdate()->get() as $daily) {
            $left = max(0, round((float) $daily->qty_remaining + $change, 3));
            $daily->update([
                'qty_remaining' => $left,
                'status'        => $left <= self::EPS ? 'exhausted' : ($left + self::EPS < (float) $daily->total_received_qty ? 'in_processing' : 'open'),
            ]);
        }
    }
}
