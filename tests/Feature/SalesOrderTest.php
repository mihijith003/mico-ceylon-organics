<?php

namespace Tests\Feature;

use App\Models\SalesOrder;

class SalesOrderTest extends SalesOrderTestCase
{
    public function test_admin_creates_a_draft_order_with_server_side_numbering_and_units(): void
    {
        $this->actingAs($this->admin)->post(route('sales-orders.store'), $this->payload())->assertSessionHasNoErrors();

        $order = SalesOrder::with('items')->firstOrFail();
        $this->assertSame('SO-0001', $order->so_number);
        $this->assertSame('draft', $order->status);
        $this->assertSame('admin', $order->source);
        $this->assertSame($this->mango->uom_id, $order->items->first()->uom_id);
        $this->assertEquals(250, $order->items->first()->qty_ordered);

        $this->actingAs($this->admin)->post(route('sales-orders.store'), $this->payload(['action' => 'submit']));
        $this->assertSame('SO-0002', SalesOrder::latest('id')->first()->so_number);
        $this->assertSame('submitted', SalesOrder::latest('id')->first()->status);
    }

    public function test_only_producible_products_can_be_ordered_once_per_order(): void
    {
        $line = fn ($item) => ['item_id' => $item->id, 'qty_ordered' => 10];

        foreach ([$this->pieces, $this->noSource] as $item) {
            $this->actingAs($this->admin)->post(route('sales-orders.store'), $this->payload(['lines' => [$line($item)]]))
                ->assertSessionHasErrors('lines.0.item_id');
        }

        $this->actingAs($this->admin)->post(route('sales-orders.store'), $this->payload(['lines' => [$line($this->mango), $line($this->mango)]]))
            ->assertSessionHasErrors('lines.1.item_id');
        $this->actingAs($this->admin)->post(route('sales-orders.store'), $this->payload(['lines' => [['item_id' => $this->mango->id, 'qty_ordered' => 0]]]))
            ->assertSessionHasErrors('lines.0.qty_ordered');
        $this->actingAs($this->admin)->post(route('sales-orders.store'), $this->payload(['lines' => []]))
            ->assertSessionHasErrors('lines');

        $this->assertSame(0, SalesOrder::count());
    }

    public function test_orders_can_be_edited_only_while_draft(): void
    {
        $order = $this->draft();
        $update = $this->payload(['lines' => [['item_id' => $this->banana->id, 'qty_ordered' => 40]], 'notes' => 'changed']);

        $this->actingAs($this->admin)->put(route('sales-orders.update', $order->id), $update)->assertSessionHasNoErrors();
        $this->assertSame([$this->banana->id], $order->fresh()->items->pluck('item_id')->all());

        $this->actingAs($this->admin)->postJson(route('sales-orders.submit', $order->id))->assertOk();
        $this->actingAs($this->admin)->put(route('sales-orders.update', $order->id), $update)
            ->assertRedirect(route('sales-orders.show', $order->id))->assertSessionHas('error');
        $this->actingAs($this->admin)->get(route('sales-orders.edit', $order->id))->assertRedirect(route('sales-orders.show', $order->id));
    }

    public function test_approval_flow_follows_the_transition_map(): void
    {
        $order = $this->draft();

        // A draft cannot be approved or rejected; an empty order cannot be submitted.
        $this->actingAs($this->admin)->postJson(route('sales-orders.approve', $order->id))->assertStatus(422);
        $empty = $this->draft();
        $empty->items()->delete();
        $this->actingAs($this->admin)->postJson(route('sales-orders.submit', $empty->id))->assertStatus(422);

        $this->actingAs($this->admin)->postJson(route('sales-orders.submit', $order->id))->assertOk();
        $this->actingAs($this->admin)->postJson(route('sales-orders.approve', $order->id))->assertOk();

        $order->refresh();
        $this->assertSame('approved', $order->status);
        $this->assertSame($this->admin->id, $order->approved_by);
        $this->assertNotNull($order->approved_at);

        // Approved orders cannot be rejected, re-submitted or edited.
        $this->actingAs($this->admin)->postJson(route('sales-orders.reject', $order->id), ['reason' => 'too late'])->assertStatus(422);
        $this->actingAs($this->admin)->postJson(route('sales-orders.submit', $order->id))->assertStatus(422);
        $this->actingAs($this->admin)->postJson(route('sales-orders.cancel', $order->id))->assertOk();

        // Cancelled is final.
        $this->actingAs($this->admin)->postJson(route('sales-orders.approve', $order->id))->assertStatus(422);
        $this->assertSame('cancelled', $order->fresh()->status);
    }

    public function test_rejection_needs_a_reason_and_records_it(): void
    {
        $order = $this->draft();
        $this->actingAs($this->admin)->postJson(route('sales-orders.submit', $order->id))->assertOk();

        $this->actingAs($this->admin)->postJson(route('sales-orders.reject', $order->id), [])->assertStatus(422)->assertJsonValidationErrors('reason');
        $this->assertSame('submitted', $order->fresh()->status);

        $this->actingAs($this->admin)->postJson(route('sales-orders.reject', $order->id), ['reason' => 'Out of season'])->assertOk();
        $this->assertSame('rejected', $order->fresh()->status);
        $this->assertSame('Out of season', $order->fresh()->rejected_reason);
    }

    public function test_activity_is_logged_and_admin_pages_render(): void
    {
        $order = $this->draft();
        $this->actingAs($this->admin)->postJson(route('sales-orders.submit', $order->id))->assertOk();

        $this->assertDatabaseHas('activity_log', ['subject_type' => SalesOrder::class, 'subject_id' => $order->id, 'event' => 'updated']);

        $this->actingAs($this->admin)->get(route('sales-orders.index'))->assertOk();
        $this->actingAs($this->admin)->get(route('sales-orders.create'))->assertOk();
        $this->actingAs($this->admin)->get(route('sales-orders.show', $order->id))->assertOk()->assertSee('Awaiting Approval');

        $this->actingAs($this->admin)->postJson(route('sales-orders.data'), ['draw' => 1, 'status' => 'submitted'])
            ->assertOk()->assertJsonPath('recordsFiltered', 1)->assertJsonPath('data.0.quantity', '250.000');
        $this->actingAs($this->admin)->postJson(route('sales-orders.data'), ['draw' => 1, 'status' => 'approved'])
            ->assertJsonPath('recordsFiltered', 0);
    }

    public function test_progress_bar_reflects_quantities_produced(): void
    {
        $order = $this->draft();
        $order->items()->update(['qty_produced' => 100]);

        $this->assertSame(40, $order->fresh()->load('items')->progress()['percent']);
        $this->actingAs($this->admin)->get(route('sales-orders.show', $order->id))->assertSee('40%');
    }
}
