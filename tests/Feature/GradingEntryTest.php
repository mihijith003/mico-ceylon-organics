<?php

namespace Tests\Feature;

use App\Models\BatchGrading;
use App\Models\Grade;
use App\Models\StockTransaction;
use Spatie\Activitylog\Models\Activity;

class GradingEntryTest extends GradingTestCase
{
    private function save($batch, array $kg, array $extra = [])
    {
        return $this->actingAs($this->admin)->postJson(route('production.gradings.save', $batch->id), $this->body($kg, $extra));
    }

    private function finalize($batch, array $kg, array $extra = [])
    {
        return $this->actingAs($this->admin)->postJson(route('production.gradings.finalize', $batch->id), $this->body($kg, $extra));
    }

    public function test_the_graded_quantity_cannot_exceed_the_dried_quantity(): void
    {
        $batch = $this->dryBatch($this->newPrd(), 10, 9);

        $this->save($batch, ['GRD-A' => 6, 'GRD-B' => 3.5])->assertStatus(422)->assertJsonFragment(['message' => 'The graded quantity (9.500 kg) is more than the dried quantity (9.000 kg).']);
        $this->finalize($batch, ['GRD-A' => 9.001])->assertStatus(422);
        $this->assertSame(0, BatchGrading::count());

        $this->save($batch, ['GRD-A' => 6, 'GRD-B' => 3])->assertOk();   // exactly the dried quantity is fine
        $this->assertSame(1, BatchGrading::count());
    }

    public function test_a_draft_snapshots_the_dried_qty_drops_empty_rows_and_can_be_edited(): void
    {
        $batch = $this->dryBatch($this->newPrd(), 10, 9);

        $this->save($batch, ['GRD-A' => 5, 'GRD-B' => 0, 'GRD-C' => 2])->assertOk();
        $grading = BatchGrading::firstOrFail();
        $this->assertSame('draft', $grading->status);
        $this->assertEquals(9, $grading->total_dried_qty);
        $this->assertEqualsCanonicalizing(['GRD-A', 'GRD-C'], $grading->lines->map(fn ($l) => $l->grade->code)->all());

        $this->save($batch, ['GRD-B' => 4])->assertOk();   // the second save replaces the rows
        $this->assertSame(1, BatchGrading::count());
        $this->assertSame(['GRD-B'], $grading->fresh()->lines->map(fn ($l) => $l->grade->code)->all());
    }

    public function test_a_grade_can_only_be_entered_once_and_must_be_active(): void
    {
        $batch = $this->dryBatch($this->newPrd(), 10, 9);
        $a = $this->gradeId('GRD-A');

        $this->actingAs($this->admin)->postJson(route('production.gradings.save', $batch->id), ['lines' => [['grade_id' => $a, 'qty' => 2], ['grade_id' => $a, 'qty' => 3]]])
            ->assertStatus(422)->assertJsonFragment(['message' => 'Each grade can only be entered once.']);

        Grade::where('code', 'GRD-C')->update(['status' => false]);
        $this->save($batch, ['GRD-C' => 1])->assertStatus(422);
        $this->assertSame(0, BatchGrading::count());
    }

    public function test_grading_waits_for_the_dryers_and_the_cutting(): void
    {
        $prd = $this->newPrd();
        $batch = $this->dryBatch($prd, 10, 9);
        $batch->cuttingLogs()->create(['cut_shape_id' => \App\Models\CutShape::first()->id, 'cutter_employee_id' => $this->emp->id, 'started_at' => now(), 'qty_in' => 1, 'recorded_by' => $this->admin->id]);
        $this->save($batch, ['GRD-A' => 5])->assertStatus(422)->assertJsonFragment(['message' => 'A cutting log is still open. Finish it first.']);

        $planned = $this->newPrd();
        $notDried = app(\App\Services\ProductionOrderService::class)->addBatch($planned, ['planned_qty' => 5, 'batch_date' => today()->format('Y-m-d')], $this->admin);
        $this->save($notDried, ['GRD-A' => 1])->assertStatus(422);
        $this->assertSame(0, BatchGrading::count());
    }

    public function test_a_gap_within_the_tolerance_needs_no_reason_but_a_bigger_one_does(): void
    {
        $batch = $this->dryBatch($this->newPrd(), 10, 10);

        // 1.9% missing: fine.
        $this->finalize($batch, ['GRD-A' => 9.81])->assertOk();
        $grading = BatchGrading::firstOrFail();
        $this->assertSame('finalized', $grading->status);
        $this->assertEquals(2.00, $grading->tolerance_percent);
        $this->assertNotNull($grading->finalized_at);
        $this->assertSame($this->admin->id, $grading->finalized_by);
    }

    public function test_a_gap_above_the_tolerance_requires_a_written_reason(): void
    {
        $batch = $this->dryBatch($this->newPrd(), 10, 10);

        $this->save($batch, ['GRD-A' => 9.7])->assertOk();                               // a draft never needs the reason
        $this->finalize($batch, ['GRD-A' => 9.7])->assertStatus(422)->assertJsonFragment(['message' => '0.300 kg (3%) of the dried fruit is not accounted for, which is more than the 2% allowed. Write the reason first.']);
        $this->assertSame('draft', BatchGrading::first()->status);

        $this->finalize($batch, ['GRD-A' => 9.7], ['unaccounted_reason' => '   '])->assertStatus(422);
        $this->finalize($batch, ['GRD-A' => 9.7], ['unaccounted_reason' => 'Dust left on the trays'])->assertOk();
        $this->assertSame('Dust left on the trays', BatchGrading::first()->unaccounted_reason);
    }

    public function test_the_tolerance_comes_from_configuration(): void
    {
        config(['production.grading_tolerance_percent' => 5]);
        $loose = $this->dryBatch($this->newPrd(), 10, 10);
        $this->finalize($loose, ['GRD-A' => 9.6])->assertOk();                          // 4% is fine at 5%
        $this->assertEquals(5.00, BatchGrading::first()->tolerance_percent);

        config(['production.grading_tolerance_percent' => 0.5]);
        $strict = $this->dryBatch($this->newPrd(), 10, 10);
        $this->finalize($strict, ['GRD-A' => 9.9])->assertStatus(422);                  // 1% is too much at 0.5%
    }

    public function test_finalizing_needs_a_grade_row_and_a_person(): void
    {
        $batch = $this->dryBatch($this->newPrd(), 10, 9);
        $this->actingAs($this->admin)->postJson(route('production.gradings.finalize', $batch->id), ['lines' => []])->assertStatus(422)->assertJsonValidationErrors(['lines', 'graded_by_employee_id']);
        $this->actingAs($this->admin)->postJson(route('production.gradings.finalize', $batch->id), ['lines' => [['grade_id' => $this->gradeId('GRD-A'), 'qty' => 0]], 'graded_by_employee_id' => $this->emp->id])->assertStatus(422);
        $this->emp->update(['status' => false]);
        $this->finalize($batch, ['GRD-A' => 9])->assertStatus(422);
        $this->assertSame(0, BatchGrading::where('status', 'finalized')->count());
    }

    public function test_a_finalized_grading_is_locked_and_blocks_further_drying_loads(): void
    {
        $batch = $this->dryBatch($this->newPrd(), 10, 9);
        $this->finalize($batch, ['GRD-A' => 9])->assertOk();

        $this->save($batch, ['GRD-A' => 4])->assertStatus(422)->assertJsonFragment(['message' => 'This grading is finalized. An admin must reopen it before it can be changed.']);
        $this->finalize($batch, ['GRD-A' => 4])->assertStatus(422);
        $this->assertEquals(9, BatchGrading::first()->lines->sum('qty'));

        $dryer = \App\Models\Dryer::create(['dryer_code' => 'DRY-X1', 'name' => 'X']);
        $this->actingAs($this->admin)->postJson(route('production.drying.load', $batch->id), ['dryer_id' => $dryer->id, 'loaded_qty' => 1, 'loaded_by_employee_id' => $this->emp->id])
            ->assertStatus(422);
    }

    public function test_only_an_admin_can_reopen_with_a_reason_and_only_before_completion(): void
    {
        $batch = $this->dryBatch($this->newPrd(), 10, 9);
        $this->finalize($batch, ['GRD-A' => 9])->assertOk();
        $grading = BatchGrading::firstOrFail();
        $url = route('production.gradings.reopen', $grading->id);

        $this->actingAs($this->makeUser('Production Staff'))->postJson($url, ['reason' => 'Wrong figures'])->assertForbidden();
        $this->actingAs($this->admin)->postJson($url, [])->assertStatus(422);
        $this->assertSame('finalized', $grading->fresh()->status);

        $this->actingAs($this->admin)->postJson($url, ['reason' => 'Wrong figures'])->assertOk();
        $grading->refresh();
        $this->assertSame('draft', $grading->status);
        $this->assertSame('Wrong figures', $grading->reopen_reason);
        $this->assertSame($this->admin->id, $grading->reopened_by);
        $this->assertNull($grading->finalized_at);
        $this->assertTrue(Activity::where('log_name', 'batch_gradings')->where('description', 'like', '%reopened%Wrong figures%')->exists());

        $this->save($batch, ['GRD-A' => 6, 'GRD-B' => 3])->assertOk();     // editable again
        $this->finalize($batch, ['GRD-A' => 6, 'GRD-B' => 3])->assertOk();
        $this->complete($batch)->assertOk();
        $this->actingAs($this->admin)->postJson($url, ['reason' => 'Too late'])->assertStatus(422);
        $this->assertSame('finalized', $grading->fresh()->status);
    }

    public function test_the_grading_card_the_list_and_its_filters_render(): void
    {
        $batch = $this->dryBatch($this->newPrd(), 10, 9);
        $this->actingAs($this->admin)->get(route('production.batches.show', $batch->id))->assertOk()
            ->assertSee('4. Grading')->assertSee('Save Draft')->assertSee('Finalize Grading')->assertSee('GRD-A')->assertSee('Perfect')
            ->assertSee('The factory still has to confirm');

        $this->finalize($batch, ['GRD-A' => 5, 'GRD-R' => 4])->assertOk();
        $this->get(route('production.batches.show', $batch->id))->assertOk()->assertSee('Finalized')->assertSee('Reopen')->assertSee('Reject / waste');

        $this->get(route('production.gradings.index'))->assertOk()->assertSee('Grading');
        $row = fn (array $f = []) => $this->postJson(route('production.gradings.data'), $f + ['draw' => 1, 'start' => 0, 'length' => 10]);
        $row()->assertOk()->assertJsonPath('recordsTotal', 1)->assertJsonPath('data.0.reject', '44.4%')->assertJsonPath('data.0.graded', '9.000');
        $row(['grade_id' => $this->gradeId('GRD-A')])->assertJsonPath('recordsFiltered', 1);
        $row(['grade_id' => $this->gradeId('GRD-C')])->assertJsonPath('recordsFiltered', 0);
        $row(['raw_item_id' => $this->mango->sourceItem->id])->assertJsonPath('recordsFiltered', 1);
        $row(['raw_item_id' => $this->banana->sourceItem->id])->assertJsonPath('recordsFiltered', 0);
        $row(['from' => today()->addDay()->format('Y-m-d')])->assertJsonPath('recordsFiltered', 0);
        $row(['status' => 'draft'])->assertJsonPath('recordsFiltered', 0);

        $this->assertSame(0, StockTransaction::where('transaction_type', 'PRODUCTION_IN')->count(), 'grading alone creates no stock');
    }

    public function test_staff_can_grade_but_customers_and_suppliers_reach_nothing(): void
    {
        $batch = $this->dryBatch($this->newPrd(), 10, 9);
        $staff = $this->makeUser('Production Staff');

        $this->actingAs($staff)->get(route('production.gradings.index'))->assertOk();
        $this->actingAs($staff)->postJson(route('production.gradings.data'))->assertOk();
        $this->actingAs($staff)->postJson(route('production.gradings.save', $batch->id), $this->body(['GRD-A' => 5]))->assertOk();
        $this->actingAs($staff)->postJson(route('production.gradings.finalize', $batch->id), $this->body(['GRD-A' => 9]))->assertOk();
        $this->actingAs($staff)->get(route('production.batches.show', $batch->id))->assertOk()->assertDontSee('Rs.');

        $grading = BatchGrading::firstOrFail();
        foreach ([$this->makeUser('Supplier'), $this->makeUser('Customer', ['customer_id' => $this->customer->id])] as $user) {
            $this->actingAs($user);
            $this->get(route('production.gradings.index'))->assertForbidden();
            $this->postJson(route('production.gradings.data'))->assertForbidden();
            $this->postJson(route('production.gradings.save', $batch->id), $this->body(['GRD-A' => 1]))->assertForbidden();
            $this->postJson(route('production.gradings.finalize', $batch->id), $this->body(['GRD-A' => 1]))->assertForbidden();
            $this->postJson(route('production.gradings.reopen', $grading->id), ['reason' => 'x'])->assertForbidden();
        }
        $this->assertSame('finalized', $grading->fresh()->status);
    }
}
