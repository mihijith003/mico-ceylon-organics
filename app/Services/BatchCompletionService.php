<?php

namespace App\Services;

use App\Models\ProductionBatch;
use App\Models\SalesProductionOrder;
use App\Models\StockBatch;
use App\Models\StockTransaction;
use App\Models\StorageLocation;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/** Completes a batch: records the real output, creates the finished stock batch and updates the order's progress. */
class BatchCompletionService
{
    public function __construct(private ProductionOrderService $orders)
    {
    }

    /** Why the batch cannot be completed yet; null when it can. */
    public function blocker(ProductionBatch $batch): ?string
    {
        if ($batch->status !== 'drying') {
            return "{$batch->batch_no} is {$batch->status}; only a batch that is drying can be completed.";
        }
        if ($batch->dryingRuns()->where('status', 'running')->exists()) {
            return 'A dryer is still running for this batch. Unload it first.';
        }
        if ($batch->cuttingLogs()->whereNull('ended_at')->exists()) {
            return 'A cutting log is still open. Finish it first.';
        }
        if (! $batch->dryingRuns()->where('status', 'completed')->exists()) {
            return 'No drying run has been completed for this batch.';
        }

        return null;
    }

    public function suggestedQty(ProductionBatch $batch): float
    {
        return round((float) $batch->dryingRuns()->where('status', 'completed')->sum('dried_qty_out'), 3);
    }

    public function complete(ProductionBatch $batch, array $data, User $by): ProductionBatch
    {
        return DB::transaction(function () use ($batch, $data, $by) {
            $batch = ProductionBatch::lockForUpdate()->findOrFail($batch->id);
            $prd = SalesProductionOrder::lockForUpdate()->with('item')->findOrFail($batch->sales_production_order_id);

            if ($reason = $this->blocker($batch)) {
                throw new RuntimeException($reason);
            }

            $location = StorageLocation::find($data['storage_location_id']);
            if (! $location || ! $location->status || $location->type !== 'finished_goods') {
                throw new RuntimeException('Choose an active finished-goods storage location.');
            }

            $actual = round((float) $data['actual_finished_qty'], 3);
            if ($actual <= 0) {
                throw new RuntimeException('The actual finished quantity must be more than zero.');
            }

            $rawCost = round((float) $batch->rawIssues()->get()->sum(fn ($i) => (float) $i->qty * (float) $i->unit_cost), 2);
            $unitCost = round($rawCost / $actual, 4);
            $item = $prd->item;

            $stock = StockBatch::create([
                'batch_no'            => CodeGenerator::next('BAT', 4),
                'item_id'             => $item->id,
                'storage_location_id' => $location->id,
                'uom_id'              => $item->uom_id,
                'expiry_date'         => $item->shelf_life_days ? today()->addDays((int) $item->shelf_life_days) : null,
                'unit_cost'           => $unitCost,
                'qty_on_hand'         => $actual,
                'status'              => 'active',
            ]);

            StockTransaction::create([
                'item_id'             => $item->id,
                'stock_batch_id'      => $stock->id,
                'storage_location_id' => $location->id,
                'transaction_type'    => 'PRODUCTION_IN',
                'reference_type'      => 'PRODUCTION_BATCH',
                'reference_id'        => $batch->id,
                'reference_number'    => $batch->batch_no,
                'qty_in'              => $actual,
                'qty_out'             => 0,
                'balance_qty_after'   => $actual,
                'unit_cost'           => $unitCost,
                'notes'               => "Finished goods from {$batch->batch_no} ({$prd->prd_number})",
                'created_by'          => $by->id,
            ]);

            $batch->transitionTo('completed', [
                'actual_finished_qty' => $actual,
                'actual_yield_ratio'  => round((float) $batch->raw_qty_issued / $actual, 3),
                'finished_stock_batch_id' => $stock->id,
                'completed_at'        => now(),
                'completed_by'        => $by->id,
                'notes'               => $data['notes'] ?? $batch->notes,
            ]);

            $this->orders->recalculate($prd);

            activity('production_batches')->performedOn($batch)->causedBy($by)
                ->log("Batch '{$batch->batch_no}' completed: " . number_format($actual, 3) . " kg into {$stock->batch_no}");

            return $batch;
        });
    }
}
