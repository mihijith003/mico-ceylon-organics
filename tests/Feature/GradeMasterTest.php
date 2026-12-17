<?php

namespace Tests\Feature;

use App\Models\Grade;
use App\Models\StockBatch;
use App\Models\StorageLocation;
use Database\Seeders\GradeSeeder;
use Database\Seeders\ProductionModuleSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class GradeMasterTest extends SalesOrderTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(GradeSeeder::class);
        $this->actingAs($this->admin);
    }

    private function payloadFor(array $overrides = []): array
    {
        return array_merge(['code' => 'grd-x', 'name' => 'Grade X', 'description' => 'Test', 'sort_order' => 4, 'type' => 'sellable'], $overrides);
    }

    public function test_the_factory_grades_are_seeded_and_the_seeder_never_overwrites_edits(): void
    {
        $this->assertSame(['GRD-A', 'GRD-B', 'GRD-C', 'GRD-R'], Grade::orderBy('sort_order')->pluck('code')->all());
        $this->assertSame(['Perfect', 'Slightly damaged', 'Heavy damage'], Grade::orderBy('sort_order')->limit(3)->pluck('description')->all());
        $this->assertTrue(Grade::where('code', 'GRD-R')->first()->is_reject);
        $this->assertFalse(Grade::where('code', 'GRD-R')->first()->is_sellable);

        Grade::where('code', 'GRD-A')->update(['name' => 'Premium', 'status' => false]);
        $this->seed(GradeSeeder::class);
        $this->seed(ProductionModuleSeeder::class);

        $this->assertSame(4, Grade::count());
        $this->assertSame('Premium', Grade::where('code', 'GRD-A')->value('name'));
        $this->assertFalse((bool) Grade::where('code', 'GRD-A')->value('status'));
    }

    public function test_a_grade_can_be_added_edited_and_listed(): void
    {
        $this->postJson(route('master.grades.store'), $this->payloadFor())->assertOk();
        $grade = Grade::where('code', 'GRD-X')->firstOrFail();   // code is upper-cased
        $this->assertTrue($grade->is_sellable);
        $this->assertFalse($grade->is_reject);
        $this->assertTrue($grade->status);

        $this->getJson(route('master.grades.edit-data', $grade->id))->assertJsonPath('type', 'sellable');
        $this->putJson(route('master.grades.update', $grade->id), $this->payloadFor(['name' => 'Grade X2', 'type' => 'reject']))->assertOk();
        $grade->refresh();
        $this->assertSame('Grade X2', $grade->name);
        $this->assertTrue($grade->is_reject);
        $this->assertFalse($grade->is_sellable, 'a grade is exactly one of sellable / reject');

        $this->postJson(route('master.grades.data'), ['draw' => 1])->assertOk()->assertJsonPath('recordsTotal', 5);
        $this->get(route('master.grades.index'))->assertOk()->assertSee('The factory must confirm the real grade definitions');
    }

    public function test_code_name_type_and_order_are_validated(): void
    {
        $this->postJson(route('master.grades.store'), $this->payloadFor(['code' => 'GRD-A']))->assertStatus(422)->assertJsonValidationErrors('code');
        $this->postJson(route('master.grades.store'), $this->payloadFor(['code' => 'bad code!']))->assertStatus(422)->assertJsonValidationErrors('code');
        $this->postJson(route('master.grades.store'), $this->payloadFor(['name' => 'Grade A']))->assertStatus(422)->assertJsonValidationErrors('name');
        $this->postJson(route('master.grades.store'), $this->payloadFor(['type' => 'both']))->assertStatus(422)->assertJsonValidationErrors('type');
        $this->postJson(route('master.grades.store'), $this->payloadFor(['sort_order' => -1]))->assertStatus(422)->assertJsonValidationErrors('sort_order');
        $this->assertSame(4, Grade::count());
    }

    public function test_a_used_grade_keeps_its_code_and_type_but_its_wording_can_change(): void
    {
        $a = Grade::where('code', 'GRD-A')->firstOrFail();
        $location = StorageLocation::create(['location_code' => 'LOC-T', 'name' => 'FG', 'type' => 'finished_goods', 'status' => true]);
        StockBatch::create([
            'batch_no' => 'BAT-T1', 'item_id' => $this->mango->id, 'storage_location_id' => $location->id, 'grade_id' => $a->id,
            'uom_id' => $this->mango->uom_id, 'qty_on_hand' => 5, 'unit_cost' => 100, 'status' => 'active',
        ]);

        $base = ['code' => 'GRD-A', 'name' => 'Grade A', 'description' => 'Perfect', 'sort_order' => 1, 'type' => 'sellable'];
        $this->putJson(route('master.grades.update', $a->id), array_merge($base, ['code' => 'GRD-Z']))->assertStatus(422);
        $this->putJson(route('master.grades.update', $a->id), array_merge($base, ['type' => 'reject']))->assertStatus(422);
        $this->assertSame('GRD-A', $a->fresh()->code);
        $this->assertTrue($a->fresh()->is_sellable);

        $this->putJson(route('master.grades.update', $a->id), array_merge($base, ['name' => 'Premium', 'sort_order' => 2]))->assertOk();
        $this->assertSame('Premium', $a->fresh()->name);
    }

    public function test_a_grade_in_open_work_cannot_be_deactivated_but_an_unused_one_can_and_nothing_is_deleted(): void
    {
        $a = Grade::where('code', 'GRD-A')->firstOrFail();
        $order = $this->draft();
        $order->items()->first()->update(['required_grade_id' => $a->id]);

        $this->postJson(route('master.grades.toggle', $a->id))->assertStatus(422);
        $this->assertTrue($a->fresh()->status);

        $c = Grade::where('code', 'GRD-C')->firstOrFail();
        $this->postJson(route('master.grades.toggle', $c->id))->assertOk();
        $this->assertFalse($c->fresh()->status);
        $this->postJson(route('master.grades.toggle', $c->id))->assertOk();
        $this->assertTrue($c->fresh()->status);

        $this->assertFalse(collect(app('router')->getRoutes()->getRoutesByName())->has('master.grades.destroy'));
    }

    public function test_the_grade_schema_is_in_place(): void
    {
        $this->assertTrue(Schema::hasColumn('stock_batches', 'grade_id'));
        $this->assertTrue(Schema::hasColumn('sales_order_items', 'required_grade_id'));
        $this->assertTrue(Schema::hasTable('batch_gradings'));
        $this->assertTrue(Schema::hasTable('batch_grading_lines'));

        $enum = DB::selectOne("SHOW COLUMNS FROM stock_transactions WHERE Field = 'transaction_type'")->Type;
        $this->assertStringContainsString("'GRADE_OUT'", $enum);
        $this->assertStringContainsString("'GRADE_IN'", $enum);
        $this->assertStringContainsString("'PRODUCTION_IN'", $enum);

        // One grading per batch, one line per grade within it.
        $indexes = fn ($table) => collect(DB::select("SHOW INDEX FROM {$table} WHERE Non_unique = 0"))->pluck('Column_name')->all();
        $this->assertContains('production_batch_id', $indexes('batch_gradings'));
        $this->assertContains('grade_id', $indexes('batch_grading_lines'));
    }
}
