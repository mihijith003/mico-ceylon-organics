<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\ProductionBatch;
use App\Models\SalesOrder;
use App\Models\SalesProductionOrder;
use App\Models\User;

class CustomerOrderAccessTest extends SalesOrderTestCase
{
    private Customer $other;
    private User $mine;
    private User $theirs;

    protected function setUp(): void
    {
        parent::setUp();

        $this->other  = Customer::create(['customer_code' => 'CUS-T2', 'name' => 'Rival Ltd', 'status' => true]);
        $this->mine   = $this->makeUser('Customer', ['customer_id' => $this->customer->id]);
        $this->theirs = $this->makeUser('Customer', ['customer_id' => $this->other->id]);
    }

    private function portalPayload(array $overrides = []): array
    {
        return array_merge([
            'required_date' => today()->addDays(7)->format('Y-m-d'),
            'lines'         => [['item_id' => $this->mango->id, 'qty_ordered' => 100]],
        ], $overrides);
    }

    public function test_customer_places_an_order_and_the_customer_comes_from_the_login(): void
    {
        $this->actingAs($this->mine)
            ->post(route('customer.orders.store'), $this->portalPayload([
                // Tampering attempts: all ignored.
                'customer_id' => $this->other->id, 'source' => 'admin', 'status' => 'approved', 'order_date' => '2000-01-01',
                'lines' => [['item_id' => $this->mango->id, 'qty_ordered' => 100, 'unit_price' => 1]],
            ]))
            ->assertSessionHasNoErrors();

        $order = SalesOrder::with('items')->firstOrFail();
        $this->assertSame($this->customer->id, $order->customer_id);
        $this->assertSame('customer_portal', $order->source);
        $this->assertSame('draft', $order->status);
        $this->assertTrue($order->order_date->isToday());
        $this->assertNull($order->items->first()->unit_price);
        $this->assertSame($this->mine->id, $order->created_by);

        $this->actingAs($this->mine)->postJson(route('customer.orders.submit', $order->id))->assertOk();
        $this->assertSame('submitted', $order->fresh()->status);
    }

    public function test_customer_sees_only_their_own_orders(): void
    {
        $mine = $this->draft();
        $theirs = $this->draft(['customer_id' => $this->other->id]);

        $rows = $this->actingAs($this->mine)->postJson(route('customer.orders.data'), ['draw' => 1])
            ->assertOk()->assertJsonPath('recordsTotal', 1)->assertJsonCount(1, 'data')->json('data');
        $this->assertStringContainsString($mine->so_number, $rows[0]['so_number']);
        $this->assertStringNotContainsString($theirs->so_number, json_encode($rows));

        // Filters and search cannot widen the result.
        $this->actingAs($this->mine)->postJson(route('customer.orders.data'), ['draw' => 1, 'customer_id' => $this->other->id, 'search' => ['value' => $theirs->so_number]])
            ->assertJsonCount(0, 'data');

        $this->actingAs($this->mine)->get(route('customer.orders.index'))->assertOk()->assertDontSee($theirs->so_number);
        $this->actingAs($this->mine)->get(route('customer.dashboard'))->assertOk()->assertDontSee($theirs->so_number);
    }

    public function test_changing_the_id_in_the_url_to_another_customers_order_gives_403(): void
    {
        $theirs = $this->draft(['customer_id' => $this->other->id, 'source' => 'customer_portal']);
        $update = $this->portalPayload();

        $this->actingAs($this->mine)->get(route('customer.orders.show', $theirs->id))->assertForbidden();
        $this->actingAs($this->mine)->get(route('customer.orders.edit', $theirs->id))->assertForbidden();
        $this->actingAs($this->mine)->put(route('customer.orders.update', $theirs->id), $update)->assertForbidden();
        $this->actingAs($this->mine)->postJson(route('customer.orders.submit', $theirs->id))->assertForbidden();
        $this->actingAs($this->mine)->postJson(route('customer.orders.cancel', $theirs->id))->assertForbidden();

        $this->assertSame('draft', $theirs->fresh()->status);
        $this->assertEquals(250, $theirs->items()->first()->qty_ordered);
    }

    public function test_customer_without_a_linked_record_sees_nothing_and_cannot_order(): void
    {
        $orphan = $this->makeUser('Customer');
        $order = $this->draft();

        $this->actingAs($orphan)->get(route('customer.dashboard'))->assertOk()->assertSee('not linked');
        $this->actingAs($orphan)->get(route('customer.orders.create'))->assertRedirect(route('customer.dashboard'))->assertSessionHas('error');
        $this->actingAs($orphan)->post(route('customer.orders.store'), $this->portalPayload())->assertRedirect(route('customer.dashboard'))->assertSessionHas('error');
        $this->assertSame(0, SalesOrder::where('created_by', $orphan->id)->count());
        $this->actingAs($orphan)->get(route('customer.orders.index'))->assertOk()->assertDontSee('Place an Order');
        $this->actingAs($orphan)->get(route('customer.orders.show', $order->id))->assertForbidden();
        $this->actingAs($orphan)->postJson(route('customer.orders.data'), ['draw' => 1])->assertJsonPath('recordsTotal', 0);
    }

    public function test_a_customer_login_must_be_linked_to_a_customer_record(): void
    {
        $data = ['name' => 'Portal User', 'email' => 'portal@example.com', 'role' => 'Customer', 'password' => 'password123', 'password_confirmation' => 'password123'];

        $this->actingAs($this->admin)->post(route('master.users.store'), $data)->assertSessionHasErrors('customer_id');
        $this->actingAs($this->admin)->post(route('master.users.store'), $data + ['customer_id' => $this->customer->id, 'supplier_id' => null])
            ->assertSessionHasNoErrors();
        $this->assertSame($this->customer->id, User::where('email', 'portal@example.com')->first()->customer_id);

        // A non-customer role never keeps a stray customer link.
        $this->actingAs($this->admin)->post(route('master.users.store'), ['email' => 'floor@example.com', 'role' => 'Production Staff', 'customer_id' => $this->customer->id] + $data);
        $this->assertNull(User::where('email', 'floor@example.com')->first()->customer_id);
    }

    public function test_customer_cannot_change_an_order_the_admin_entered_for_them_or_one_that_is_past_approval(): void
    {
        $adminEntered = $this->draft();
        $this->actingAs($this->mine)->get(route('customer.orders.show', $adminEntered->id))->assertOk();
        $this->actingAs($this->mine)->get(route('customer.orders.edit', $adminEntered->id))->assertForbidden();
        $this->actingAs($this->mine)->postJson(route('customer.orders.cancel', $adminEntered->id))->assertForbidden();

        $approved = $this->draft(['source' => 'customer_portal', 'status' => 'approved']);
        $this->actingAs($this->mine)->postJson(route('customer.orders.cancel', $approved->id))->assertStatus(422);
        $this->actingAs($this->mine)->put(route('customer.orders.update', $approved->id), $this->portalPayload())->assertSessionHas('error');
        $this->assertSame('approved', $approved->fresh()->status);

        $submitted = $this->draft(['source' => 'customer_portal', 'status' => 'submitted']);
        $this->actingAs($this->mine)->postJson(route('customer.orders.cancel', $submitted->id))->assertOk();
        $this->assertSame('cancelled', $submitted->fresh()->status);
    }

    public function test_customer_cannot_approve_or_use_any_admin_url(): void
    {
        $order = $this->draft(['source' => 'customer_portal', 'status' => 'submitted']);

        $this->actingAs($this->mine)->postJson(route('sales-orders.approve', $order->id))->assertForbidden();
        $this->actingAs($this->mine)->postJson(route('sales-orders.reject', $order->id), ['reason' => 'x y z'])->assertForbidden();
        $this->actingAs($this->mine)->get(route('sales-orders.index'))->assertForbidden();
        $this->actingAs($this->mine)->get(route('sales-orders.show', $order->id))->assertForbidden();
        $this->assertSame('submitted', $order->fresh()->status);
    }

    public function test_supplier_and_production_staff_cannot_reach_orders_or_the_portal(): void
    {
        $order = $this->draft();

        foreach (['Supplier', 'Production Staff'] as $role) {
            $user = $this->makeUser($role);
            foreach ([route('sales-orders.index'), route('sales-orders.create'), route('sales-orders.show', $order->id),
                      route('customer.dashboard'), route('customer.orders.index'), route('customer.orders.show', $order->id)] as $url) {
                $this->actingAs($user)->get($url)->assertForbidden();
            }
            $this->actingAs($user)->postJson(route('sales-orders.approve', $order->id))->assertForbidden();
            $this->actingAs($user)->postJson(route('customer.orders.data'))->assertForbidden();
        }

        foreach ([route('sales-orders.index'), route('customer.orders.index')] as $url) {
            auth()->logout();
            $this->get($url)->assertRedirect('/login');
        }
    }

    public function test_admin_cannot_use_the_customer_portal_urls(): void
    {
        $this->actingAs($this->admin)->get(route('customer.orders.index'))->assertForbidden();
    }

    public function test_customer_progress_shows_batch_dates_and_quantities_only(): void
    {
        $order = $this->draft(['status' => 'in_production']);
        $line = $order->items()->first();
        $line->update(['qty_produced' => 100, 'unit_price' => 1234.5]);

        $prd = SalesProductionOrder::create([
            'prd_number' => 'PRD-T1', 'sales_order_id' => $order->id, 'sales_order_item_id' => $line->id,
            'item_id' => $this->mango->id, 'raw_item_id' => $this->mango->source_item_id,
            'qty_target' => 250, 'yield_ratio' => 15, 'raw_qty_required' => 3750, 'status' => 'in_progress', 'created_by' => $this->admin->id,
        ]);
        $batch = fn (array $a) => ProductionBatch::create($a + [
            'sales_production_order_id' => $prd->id, 'planned_qty' => 100, 'yield_ratio' => 15,
            'raw_qty_planned' => 1487, 'created_by' => $this->admin->id,
        ]);
        $batch(['batch_no' => 'PB-SECRET1', 'batch_date' => '2026-12-10', 'status' => 'completed', 'actual_finished_qty' => 98, 'raw_qty_issued' => 1487, 'raw_qty_picked' => 1487]);
        $batch(['batch_no' => 'PB-SECRET2', 'batch_date' => '2026-12-12', 'status' => 'drying']);
        $batch(['batch_no' => 'PB-SECRET3', 'batch_date' => '2026-12-14', 'status' => 'cancelled']);

        $html = $this->actingAs($this->mine)->get(route('customer.orders.show', $order->id))->assertOk()->getContent();

        $this->assertStringContainsString('2026-12-10', $html);
        $this->assertStringContainsString('98.000', $html);
        $this->assertStringContainsString('In progress', $html);
        $this->assertStringNotContainsString('2026-12-14', $html);     // cancelled batch hidden
        $this->assertStringNotContainsString('PB-SECRET', $html);      // internal batch numbers
        $this->assertStringNotContainsString('1234', $html);           // prices
        $this->assertStringNotContainsString('1487', $html);           // raw quantities
        $this->assertStringNotContainsStringIgnoringCase('temperature', $html);
        $this->assertStringNotContainsStringIgnoringCase('dryer', $html);
    }
}
