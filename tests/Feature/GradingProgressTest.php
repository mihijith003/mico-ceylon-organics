<?php

namespace Tests\Feature;

use App\Services\ProductionOrderService;

class GradingProgressTest extends GradingTestCase
{
    /** Dry, grade (everything accounted for, so no reason is needed) and complete one more batch of the order. */
    private function done($prd, array $kg, ?float $planned = null)
    {
        $dried = array_sum($kg);
        $batch = $this->dryBatch($prd, $planned ?? $dried, $dried);
        $this->finalized($batch, $kg);
        $this->complete($batch)->assertOk();

        return $batch->fresh();
    }

    public function test_a_line_without_a_required_grade_counts_every_saleable_grade_from_every_batch(): void
    {
        $prd = $this->newPrd(20);
        $line = $prd->salesOrderItem;

        $this->done($prd, ['GRD-A' => 6, 'GRD-B' => 3, 'GRD-R' => 1]);              // 9 saleable
        $this->assertEquals(9, $prd->fresh()->qty_completed);
        $this->assertEquals(9, $line->fresh()->qty_produced);
        $this->assertSame('in_progress', $prd->fresh()->status);

        $this->done($prd, ['GRD-A' => 4, 'GRD-C' => 6]);                            // a second batch of the same order, 10 more
        $this->assertEquals(19, $prd->fresh()->qty_completed);
        $this->assertEquals(19, $line->fresh()->qty_produced);

        $this->done($prd, ['GRD-B' => 1]);
        $this->assertEquals(20, $line->fresh()->qty_produced);
        $this->assertSame('completed', $prd->fresh()->status, 'mixed grades from three batches filled the order');
        $this->assertSame('completed', $prd->fresh()->salesOrder->status);
    }

    public function test_a_line_with_a_required_grade_counts_only_that_grade(): void
    {
        $prd = $this->newPrd(10, 'GRD-A');
        $line = $prd->salesOrderItem;

        $this->done($prd, ['GRD-A' => 4, 'GRD-B' => 5, 'GRD-C' => 1]);              // 10 kg saleable but only 4 kg of A
        $this->assertEquals(4, $prd->fresh()->qty_completed);
        $this->assertEquals(4, $line->fresh()->qty_produced);
        $this->assertSame('in_progress', $prd->fresh()->status, 'total kg reached the target but not enough Grade A');

        $this->done($prd, ['GRD-A' => 6]);
        $this->assertEquals(10, $line->fresh()->qty_produced);
        $this->assertSame('completed', $prd->fresh()->status);
    }

    public function test_the_other_grades_are_still_stocked_even_when_the_line_wants_one_grade(): void
    {
        $prd = $this->newPrd(10, 'GRD-A');
        $batch = $this->done($prd, ['GRD-A' => 4, 'GRD-B' => 5]);

        $this->assertEquals(9, $batch->actual_finished_qty);
        $this->assertEquals(9, \App\Models\StockBatch::where('item_id', $this->mango->id)->sum('qty_on_hand'));
    }

    public function test_one_order_can_ask_for_a_combination_with_one_line_per_grade(): void
    {
        $order = $this->draft();
        $order->items()->update(['qty_ordered' => 6, 'required_grade_id' => $this->gradeId('GRD-A')]);
        $order->items()->create(['item_id' => $this->mango->id, 'uom_id' => $this->mango->uom_id, 'qty_ordered' => 4, 'required_grade_id' => $this->gradeId('GRD-B')]);
        $order->update(['status' => 'approved']);
        [$lineA, $lineB] = $order->items()->orderBy('id')->get();

        $svc = app(ProductionOrderService::class);
        $prdA = $svc->create($lineA, [], $this->admin);
        $prdB = $svc->create($lineB, [], $this->admin);
        $prdA->update(['status' => 'in_progress']);
        $prdB->update(['status' => 'in_progress']);

        $this->done($prdA, ['GRD-A' => 6, 'GRD-C' => 2]);
        $this->done($prdB, ['GRD-A' => 1, 'GRD-B' => 4]);

        $this->assertEquals(6, $lineA->fresh()->qty_produced);
        $this->assertEquals(4, $lineB->fresh()->qty_produced);
        $this->assertSame('completed', $order->fresh()->status);
    }

    public function test_batches_completed_before_grading_existed_still_count_for_lines_without_a_required_grade(): void
    {
        $prd = $this->newPrd(10);
        $legacy = app(ProductionOrderService::class)->addBatch($prd, ['planned_qty' => 5, 'batch_date' => today()->format('Y-m-d')], $this->admin);
        $legacy->update(['status' => 'completed', 'actual_finished_qty' => 5]);

        $svc = app(ProductionOrderService::class);
        $this->assertEquals(5, $svc->qualifyingQty($legacy->fresh(), null));
        $this->assertEquals(0, $svc->qualifyingQty($legacy->fresh(), $this->gradeId('GRD-A')), 'an ungraded batch cannot satisfy a required grade');
        $this->assertEquals(5, $svc->committed($prd->fresh()));

        $svc->recalculate($prd);
        $this->assertEquals(5, $prd->fresh()->qty_completed);
        $this->assertEquals(5, $prd->salesOrderItem->fresh()->qty_produced);
    }

    public function test_the_batch_cap_uses_the_qualifying_quantity(): void
    {
        $prd = $this->newPrd(10, 'GRD-A');
        $this->done($prd, ['GRD-A' => 4, 'GRD-B' => 5]);

        $svc = app(ProductionOrderService::class);
        $this->assertEquals(4, $svc->committed($prd->fresh()), 'only the Grade A kg count against the target');
        $this->assertNull($svc->addBatch($prd->fresh(), ['planned_qty' => 6, 'batch_date' => today()->format('Y-m-d')], $this->admin)->override_reason);
    }
}
