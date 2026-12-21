<?php

namespace App\Services;

use App\Models\BatchGrading;
use App\Models\BatchGradingLine;
use App\Models\ProductionBatch;
use App\Models\SalesOrder;
use App\Models\SalesOrderItem;
use App\Models\SalesProductionOrder;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/** Production orders (one per approved sales-order line) and their batches. Every change runs in a transaction on locked rows. */
class ProductionOrderService
{
    public const OPEN_BATCH = ['planned', 'raw_issuing', 'raw_issued', 'cutting', 'drying'];
    private const EPS = 0.0005;

    public function create(SalesOrderItem $line, array $data, User $by): SalesProductionOrder
    {
        return DB::transaction(function () use ($line, $data, $by) {
            $order = SalesOrder::lockForUpdate()->findOrFail($line->sales_order_id);
            $line  = SalesOrderItem::lockForUpdate()->with('item')->findOrFail($line->id);

            if (! in_array($order->status, ['approved', 'in_production'], true)) {
                throw new RuntimeException("{$order->so_number} is {$order->status}; production orders can only be made for approved orders.");
            }
            $item = $line->item;
            if (! $item || ! $item->status || ! $item->isProducible()) {
                throw new RuntimeException('This product is inactive or has no source fruit / yield set up, so it cannot be produced.');
            }
            if (SalesProductionOrder::where('sales_order_item_id', $line->id)->where('status', '!=', 'cancelled')->exists()) {
                throw new RuntimeException('This order line already has a production order.');
            }

            $target = round((float) $line->qty_ordered, 3);
            $ratio  = (float) $item->yield_ratio;

            $prd = SalesProductionOrder::create([
                'prd_number'          => CodeGenerator::next('PRD'),
                'sales_order_id'      => $order->id,
                'sales_order_item_id' => $line->id,
                'item_id'             => $item->id,
                'raw_item_id'         => $item->source_item_id,
                'qty_target'          => $target,
                'yield_ratio'         => $ratio,
                'raw_qty_required'    => round($target * $ratio, 3),
                'qty_completed'       => 0,
                'status'              => 'planned',
                'target_date'         => $data['target_date'] ?? null,
                'notes'               => $data['notes'] ?? null,
                'created_by'          => $by->id,
            ]);

            if ($order->status === 'approved') {
                $order->transitionTo('in_production');
            }

            return $prd;
        });
    }

    /** kg already committed: actual qty of completed batches plus planned qty of open ones. */
    public function committed(SalesProductionOrder $prd): float
    {
        $done = $this->completedQty($prd);
        $open = (float) $prd->batches()->whereIn('status', self::OPEN_BATCH)->sum('planned_qty');

        return round($done + $open, 3);
    }

    /** Kg of completed batches that count towards this order: see qualifyingQty(). */
    public function completedQty(SalesProductionOrder $prd): float
    {
        $requiredGradeId = SalesOrderItem::whereKey($prd->sales_order_item_id)->value('required_grade_id');

        return round($prd->batches()->where('status', 'completed')->get()
            ->sum(fn (ProductionBatch $b) => $this->qualifyingQty($b, $requiredGradeId ? (int) $requiredGradeId : null)), 3);
    }

    /**
     * What one completed batch contributes to an order line.
     * - line requires a grade: only that grade's kg;
     * - otherwise: all sellable kg, whatever the grade (several grades and several batches simply add up);
     * - a batch completed before grading existed (no grading record) counts its whole output for a line with no
     *   required grade, and nothing for a line that requires a grade.
     */
    public function qualifyingQty(ProductionBatch $batch, ?int $requiredGradeId = null): float
    {
        if (! BatchGrading::where('production_batch_id', $batch->id)->exists()) {
            return $requiredGradeId ? 0.0 : round((float) $batch->actual_finished_qty, 3);
        }

        $query = BatchGradingLine::query()
            ->join('batch_gradings', 'batch_gradings.id', '=', 'batch_grading_lines.batch_grading_id')
            ->join('grades', 'grades.id', '=', 'batch_grading_lines.grade_id')
            ->where('batch_gradings.production_batch_id', $batch->id)
            ->where('batch_gradings.status', 'finalized')
            ->where('grades.is_sellable', true);

        if ($requiredGradeId) {
            $query->where('batch_grading_lines.grade_id', $requiredGradeId);
        }

        return round((float) $query->sum('batch_grading_lines.qty'), 3);
    }

    public function addBatch(SalesProductionOrder $prd, array $data, User $by): ProductionBatch
    {
        return DB::transaction(function () use ($prd, $data, $by) {
            $prd = SalesProductionOrder::lockForUpdate()->findOrFail($prd->id);

            if (! in_array($prd->status, ['planned', 'in_progress'], true)) {
                throw new RuntimeException("{$prd->prd_number} is {$prd->status}; batches can no longer be added.");
            }

            $qty       = round((float) $data['planned_qty'], 3);
            $remaining = round((float) $prd->qty_target - $this->committed($prd), 3);
            $override  = trim((string) ($data['override_reason'] ?? ''));

            if ($qty > $remaining + self::EPS && $override === '') {
                throw new BatchCapExceeded(max(0, $remaining), $qty);
            }

            return $prd->batches()->create([
                'batch_no'        => CodeGenerator::next('PB'),
                'batch_date'      => $data['batch_date'],
                'planned_qty'     => $qty,
                'yield_ratio'     => $prd->yield_ratio,
                'raw_qty_planned' => round($qty * (float) $prd->yield_ratio, 3),
                'raw_qty_issued'  => 0,
                'status'          => 'planned',
                'override_reason' => $qty > $remaining + self::EPS ? $override : null,
                'notes'           => $data['notes'] ?? null,
                'created_by'      => $by->id,
            ]);
        });
    }

    /** Finish a production order short of its target. */
    public function closeShort(SalesProductionOrder $prd, string $reason, User $by): void
    {
        DB::transaction(function () use ($prd, $reason, $by) {
            $prd = SalesProductionOrder::lockForUpdate()->findOrFail($prd->id);

            if ($prd->status !== 'in_progress') {
                throw new RuntimeException('Only a production order that is in progress can be closed.');
            }
            if ($prd->batches()->whereIn('status', self::OPEN_BATCH)->exists()) {
                throw new RuntimeException('Finish or cancel the open batches first.');
            }

            $prd->transitionTo('completed', ['close_reason' => $reason, 'closed_by' => $by->id, 'closed_at' => now()]);
            $this->completeSalesOrderIfDone($prd->sales_order_id);
        });
    }

    public function cancel(SalesProductionOrder $prd, string $reason): void
    {
        DB::transaction(function () use ($prd, $reason) {
            $prd = SalesProductionOrder::lockForUpdate()->findOrFail($prd->id);

            if (! $prd->canTransitionTo('cancelled')) {
                throw new RuntimeException("{$prd->prd_number} is {$prd->status} and cannot be cancelled.");
            }
            if ($prd->batches()->whereIn('status', ['raw_issuing', 'raw_issued', 'cutting', 'drying', 'completed'])->exists()) {
                throw new RuntimeException('Raw fruit has already been issued for this order. Cancel those batches first, or close the order short.');
            }

            foreach ($prd->batches()->where('status', 'planned')->get() as $batch) {
                $batch->transitionTo('cancelled', ['cancel_reason' => 'Production order cancelled']);
            }
            $prd->transitionTo('cancelled', ['cancel_reason' => $reason]);

            $order = SalesOrder::lockForUpdate()->findOrFail($prd->sales_order_id);
            $stillActive = SalesProductionOrder::where('sales_order_id', $order->id)->where('status', '!=', 'cancelled')->exists();
            if (! $stillActive && $order->status === 'in_production') {
                $order->transitionTo('approved');
            }
        });
    }

    /** Re-add up completed batches to the order and the sales line, and finish whatever has reached its target. Call inside a transaction. */
    public function recalculate(SalesProductionOrder $prd): void
    {
        $prd = SalesProductionOrder::lockForUpdate()->findOrFail($prd->id);
        $prd->qty_completed = $this->completedQty($prd);
        $prd->save();

        $line = SalesOrderItem::lockForUpdate()->findOrFail($prd->sales_order_item_id);
        $line->qty_produced = round((float) SalesProductionOrder::where('sales_order_item_id', $line->id)
            ->where('status', '!=', 'cancelled')->sum('qty_completed'), 3);
        $line->save();

        if ($prd->status === 'in_progress' && (float) $prd->qty_completed + self::EPS >= (float) $prd->qty_target) {
            $prd->transitionTo('completed');
        }
        if ($prd->status === 'completed') {
            $this->completeSalesOrderIfDone($prd->sales_order_id);
        }
    }

    private function completeSalesOrderIfDone(int $salesOrderId): void
    {
        $order = SalesOrder::lockForUpdate()->findOrFail($salesOrderId);
        if ($order->status !== 'in_production') {
            return;
        }

        $allDone = $order->items()->get()->every(fn ($line) => SalesProductionOrder::where('sales_order_item_id', $line->id)->where('status', 'completed')->exists());
        if ($allDone) {
            $order->transitionTo('completed');
        }
    }
}
