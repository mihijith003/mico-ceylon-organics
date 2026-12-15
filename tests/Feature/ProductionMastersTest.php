<?php

namespace Tests\Feature;

use App\Models\CutShape;
use App\Models\Dryer;
use App\Models\Employee;
use App\Models\Item;
use App\Models\Uom;
use App\Models\User;
use Database\Seeders\ProductionModuleSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ProductionMastersTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('mico_inventory_test', DB::connection()->getDatabaseName());
        $this->seed([RolePermissionSeeder::class, ProductionModuleSeeder::class]);

        $this->admin = User::factory()->create();
        $this->admin->assignRole('Admin');
        $this->actingAs($this->admin);
    }

    public function test_seeder_creates_ten_dryers_and_four_shapes_and_can_be_repeated(): void
    {
        $this->seed(ProductionModuleSeeder::class);

        $this->assertSame(10, Dryer::count());
        $this->assertSame('DRY-01', Dryer::orderBy('dryer_code')->first()->dryer_code);
        $this->assertSame(['Chunk', 'Cube', 'Slice', 'Strip'], CutShape::orderBy('code')->pluck('name')->all());

        // New records continue after the seeded codes.
        $this->postJson(route('master.dryers.store'), ['name' => 'Extra'])->assertOk();
        $this->postJson(route('master.cut-shapes.store'), ['name' => 'Dice'])->assertOk();
        $this->assertDatabaseHas('dryers', ['dryer_code' => 'DRY-11', 'name' => 'Extra', 'status' => 'available']);
        $this->assertDatabaseHas('cut_shapes', ['code' => 'SHP-0005', 'name' => 'Dice']);
    }

    public function test_employee_can_be_added_edited_listed_and_deactivated(): void
    {
        $this->postJson(route('master.employees.store'), ['name' => 'Nimal', 'designation' => 'cutter'])->assertOk();
        $employee = Employee::firstOrFail();
        $this->assertSame('EMP-0001', $employee->employee_code);

        $this->getJson(route('master.employees.edit-data', $employee->id))->assertJsonPath('name', 'Nimal');
        $this->putJson(route('master.employees.update', $employee->id), ['name' => 'Nimal P', 'designation' => 'peeler'])->assertOk();

        $this->postJson(route('master.employees.data'), ['draw' => 1])
            ->assertOk()->assertJsonPath('recordsTotal', 1)->assertJsonPath('data.0.name', 'Nimal P');

        $this->postJson(route('master.employees.toggle', $employee->id))->assertOk();
        $this->assertFalse($employee->fresh()->status);
    }

    public function test_one_user_account_cannot_be_linked_to_two_employees(): void
    {
        $data = ['name' => 'A', 'designation' => 'other', 'user_id' => $this->admin->id];

        $this->postJson(route('master.employees.store'), $data)->assertOk();
        $this->postJson(route('master.employees.store'), $data)->assertStatus(422)->assertJsonValidationErrors('user_id');
    }

    public function test_dryer_temperature_range_must_be_in_order_and_state_cannot_be_forced_to_in_use(): void
    {
        $dryer = Dryer::where('dryer_code', 'DRY-01')->firstOrFail();

        $this->putJson(route('master.dryers.update', $dryer->id), ['name' => 'D1', 'min_temp_c' => 70, 'max_temp_c' => 50])
            ->assertStatus(422)->assertJsonValidationErrors('max_temp_c');
        $this->putJson(route('master.dryers.update', $dryer->id), ['name' => 'D1', 'status' => 'in_use'])
            ->assertStatus(422)->assertJsonValidationErrors('status');
        $this->putJson(route('master.dryers.update', $dryer->id), ['name' => 'D1', 'max_temp_c' => 70, 'status' => 'maintenance'])
            ->assertOk();

        $this->postJson(route('master.dryers.data'), ['draw' => 1, 'length' => 25])->assertOk()->assertJsonPath('recordsTotal', 10);
    }

    public function test_finished_product_needs_a_source_fruit_and_yield(): void
    {
        $kg = Uom::create(['code' => 'KG', 'name' => 'Kilogram', 'status' => true]);
        $fruit = Item::create(['item_code' => 'ITM-T1', 'name' => 'Mango', 'item_type' => 'raw_fruit', 'uom_id' => $kg->id]);
        $product = ['name' => 'Dried Mango', 'item_type' => 'finished_product', 'uom_id' => $kg->id];

        $this->post(route('master.items.store'), $product)->assertSessionHasErrors(['source_item_id', 'yield_ratio']);

        $this->post(route('master.items.store'), $product + ['source_item_id' => $fruit->id, 'yield_ratio' => 15])
            ->assertSessionHasNoErrors();
        $item = Item::where('name', 'Dried Mango')->firstOrFail();
        $this->assertTrue($item->isProducible());

        // The source fruit is now protected.
        $this->postJson(route('master.items.toggle', $fruit->id))->assertStatus(422);
        $this->put(route('master.items.update', $fruit->id), ['name' => 'Mango', 'item_type' => 'packaging', 'uom_id' => $kg->id])
            ->assertSessionHasErrors('item_type');

        // Changing the type clears both production fields.
        $this->put(route('master.items.update', $item->id), ['name' => 'Dried Mango', 'item_type' => 'packaging', 'uom_id' => $kg->id])
            ->assertSessionHasNoErrors();
        $this->assertNull($item->fresh()->source_item_id);
        $this->assertNull($item->fresh()->yield_ratio);

        $this->get(route('master.items.create'))->assertOk()->assertSee('Source Fruit');
        $this->get(route('master.items.edit', $item->id))->assertOk();
        $this->get(route('master.items.show', $item->id))->assertOk();
    }

    public function test_production_staff_role_can_be_assigned_to_a_user(): void
    {
        $this->post(route('master.users.store'), [
            'name' => 'Floor', 'email' => 'floor@example.com', 'role' => 'Production Staff',
            'password' => 'password123', 'password_confirmation' => 'password123',
        ])->assertSessionHasNoErrors();

        $this->assertTrue(User::where('email', 'floor@example.com')->firstOrFail()->hasRole('Production Staff'));
    }

    public function test_users_page_lists_filters_and_protects_the_signed_in_admin(): void
    {
        $staff = User::factory()->create(['name' => 'Floor Worker']);
        $staff->assignRole('Production Staff');

        $this->get(route('master.users.index'))->assertOk()->assertSee('usersTable');

        $this->postJson(route('master.users.data'), ['draw' => 1, 'length' => 25])
            ->assertOk()->assertJsonPath('recordsTotal', 2);
        $this->postJson(route('master.users.data'), ['draw' => 1, 'role' => 'Production Staff'])
            ->assertJsonPath('recordsFiltered', 1)->assertJsonPath('data.0.name', 'Floor Worker');
        $this->postJson(route('master.users.data'), ['draw' => 1, 'status' => '0'])->assertJsonPath('recordsFiltered', 0);
        $this->postJson(route('master.users.data'), ['draw' => 1, 'search' => ['value' => 'floor']])->assertJsonPath('recordsFiltered', 1);

        $this->postJson(route('master.users.toggle', $this->admin->id))->assertStatus(422);
        $this->postJson(route('master.users.toggle', $staff->id))->assertOk();
        $this->assertFalse($staff->fresh()->is_active);
    }
}
