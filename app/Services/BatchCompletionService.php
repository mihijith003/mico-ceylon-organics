<?php

namespace App\Services;

use App\Models\BatchGrading;
use App\Models\ProductionBatch;
use App\Models\SalesProductionOrder;
use App\Models\StockBatch;
use App\Models\StockTransaction;
use App\Models\StorageLocation;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Completes a batch from its finalized grading: one finished-goods stock batch per saleable grade,
 * rejects recorded as waste only, and the order's progress updated.
 */
class BatchCompletionService
{
    public function __construct(private ProductionOrderService $orders, private GradingService $grading)
    {
    }

    /** Why the batch cannot be completed yet; null when it can. */
    public function blocker(ProductionBatch $batch): ?string
    {
        if ($reason = $this->grading->readiness($batch)) {
            return $reason;
        }

        $grading = BatchGrading::with('lines.grade')->where('production_batch_id', $batch->id)->first();
        if (! $grading || ! $grading->isFinalized()) {
            return $grading ? 'The grading is still a draft. Finalize it first.' : 'Grade this batch first.';
        }
        if ($this->saleableLines($grading)->isEmpty()) {
            return 'The grading has no sellable quantity (everything was rejected). Reopen the grading and correct it.';
        }

        return null;
    }

    private function saleableLines(BatchGrading $grading)
    {
        return $grading->lines->filter(fn ($l) => $l->grade->is_sellable && ! $l->grade->is_reject)->sortBy(fn ($l) => [$l->grade->sort_order, $l->grade->code])->values();
    }

    /** Finished quantity the batch will produce: the saleable grade quantities. */
    public function suggestedQty(ProductionBatch $batch): float
    {
        $grading = BatchGrading::with('lines.grade')->where('production_batch_id', $batch->id)->first();

        return $grading ? round((float) $this->saleableLines($grading)->sum('qty'), 3) : 0.0;
    }

    public function complete(ProductionBatch $batch, array $data, User $by): ProductionBatch
    {
        return DB::transaction(function () use ($batch, $data, $by) {
            $batch = ProductionBatch::lockForUpdate()->findOrFail($batch->id);
            $prd   = SalesProductionOrder::lockForUpdate()->with('item')->findOrFail($batch->sales_production_order_id);
            BatchGrading::lockForUpdate()->where('production_batch_id', $batch->id)->first();

            if ($reason = $this->blocker($batch)) {
                throw new RuntimeException($reason);
            }

            $location = StorageLocation::find($data['storage_location_id']);
            if (! $location || ! $location->status || $location->type !== 'finished_goods') {
                throw new RuntimeException('Choose an active finished-goods storage location.');
            }

            $grading  = BatchGrading::with('lines.grade')->where('production_batch_id', $batch->id)->firstOrFail();
            $saleable = $this->saleableLines($grading);
            $actual   = round((float) $saleable->sum('qty'), 3);
            $costs    = $this->grading->allocateRawCostByWeight($batch, $saleable);
            $item     = $prd->item;
            $expiry   = $item->shelf_life_days ? today()->addDays((int) $item->shelf_life_days) : null;

            $created = [];
            foreach ($saleable as $line) {
                $qty  = round((float) $line->qty, 3);
                $cost = $costs[$line->grade_id];

                $stock = StockBatch::create([
                    'batch_no'            => CodeGenerator::next('BAT', 4),
                    'item_id'             => $item->id,
                    'storage_location_id' => $location->id,
                    'grade_id'            => $line->grade_id,
                    'uom_id'              => $item->uom_id,
                    'expiry_date'         => $expiry,
                    'unit_cost'           => $cost,
                    'qty_on_hand'         => $qty,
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
                    'qty_in'              => $qty,
                    'qty_out'             => 0,
                    'balance_qty_after'   => $qty,
                    'unit_cost'           => $cost,
                    'notes'               => "Finished goods from {$batch->batch_no} ({$prd->prd_number}), {$line->grade->code} {$line->grade->name}",
                    'created_by'          => $by->id,
                ]);

                $line->update(['stock_batch_id' => $stock->id]);
                $created[] = "{$stock->batch_no} ({$line->grade->code})";
            }

            $batch->transitionTo('completed', [
                'actual_finished_qty' => $actual,
                'actual_yield_ratio'  => round((float) $batch->raw_qty_issued / $actual, 3),
                'completed_at'        => now(),
                'completed_by'        => $by->id,
                'notes'               => $data['notes'] ?? $batch->notes,
            ]);

            $this->orders->recalculate($prd);

            activity('production_batches')->performedOn($batch)->causedBy($by)
                ->log("Batch '{$batch->batch_no}' completed: " . number_format($actual, 3) . ' kg into ' . implode(', ', $created));

            return $batch;
        });
    }
}
