<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Runs the sorting migrations over data that existed before them. DatabaseMigrations rebuilds the test database
 * for this class, because migrating down and up again is not safe inside the usual transaction.
 */
class RawSortingBackfillTest extends TestCase
{
    use DatabaseMigrations;

    private const FILES = [
        'database/migrations/2026_12_18_000001_add_sorting_columns_to_production_batch_raw_issues.php',
        'database/migrations/2026_12_18_000002_add_raw_sorting_columns_to_production_batches.php',
        'database/migrations/2026_12_18_000003_add_waste_out_ledger_type.php',
    ];

    private function down(): void
    {
        foreach (array_reverse(self::FILES) as $file) {
            Artisan::call('migrate:rollback', ['--path' => $file, '--force' => true]);
        }
    }

    private function up(): void
    {
        foreach (self::FILES as $file) {
            Artisan::call('migrate', ['--path' => $file, '--force' => true]);
        }
    }

    public function test_existing_issues_are_backfilled_as_all_ripe_with_no_sorting_recorded(): void
    {
        $this->assertSame('mico_inventory_test', DB::connection()->getDatabaseName());
        $this->down();

        $this->assertFalse(Schema::hasColumn('production_batch_raw_issues', 'qty_ripe'));
        DB::statement('SET FOREIGN_KEY_CHECKS=0');
        DB::table('production_batches')->insert([
            'id' => 1, 'batch_no' => 'PB-OLD1', 'sales_production_order_id' => 1, 'batch_date' => '2026-12-10', 'planned_qty' => 10, 'yield_ratio' => 15,
            'raw_qty_planned' => 150, 'raw_qty_issued' => 150, 'status' => 'drying', 'created_by' => 1, 'created_at' => '2026-12-10 08:00:00', 'updated_at' => now(),
        ]);
        DB::table('production_batches')->insert([
            'id' => 2, 'batch_no' => 'PB-OLD2', 'sales_production_order_id' => 1, 'batch_date' => '2026-12-11', 'planned_qty' => 5, 'yield_ratio' => 15,
            'raw_qty_planned' => 75, 'raw_qty_issued' => 0, 'status' => 'planned', 'created_by' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        foreach ([[1, 100.0], [1, 50.5]] as [$batch, $qty]) {
            DB::table('production_batch_raw_issues')->insert([
                'production_batch_id' => $batch, 'stock_batch_id' => 1, 'qty' => $qty, 'unit_cost' => 80, 'issued_by' => 1,
                'created_at' => '2026-12-10 09:30:00', 'updated_at' => now(),
            ]);
        }
        DB::statement('SET FOREIGN_KEY_CHECKS=1');

        $this->up();
        $this->up();   // running the migrations again changes nothing

        $rows = DB::table('production_batch_raw_issues')->orderBy('id')->get();
        $this->assertCount(2, $rows);
        foreach ($rows as $row) {
            $this->assertEquals($row->qty, $row->qty_picked);
            $this->assertEquals($row->qty, $row->qty_ripe);
            $this->assertEquals(0, $row->qty_unripe_returned + $row->qty_rotten + $row->qty_damaged);
            $this->assertSame(1, (int) $row->issue_round);
            $this->assertNull($row->sorted_by_employee_id, 'no sorter = "no sorting recorded"');
            $this->assertSame('2026-12-10 09:30:00', $row->sorted_at);
            $this->assertNull($row->reversed_at);
        }

        $issued = DB::table('production_batches')->where('id', 1)->first();
        $this->assertEquals(150, $issued->raw_qty_issued);
        $this->assertEquals(150, $issued->raw_qty_picked, 'picked = ripe = issued');
        $this->assertEquals(0, $issued->raw_qty_rejected);
        $this->assertEquals(0, $issued->raw_qty_returned);
        $this->assertSame('drying', $issued->status);

        $planned = DB::table('production_batches')->where('id', 2)->first();
        $this->assertEquals(0, $planned->raw_qty_picked);
        $this->assertSame('planned', $planned->status);
    }

    public function test_the_ledger_enum_change_appends_only_what_is_missing_and_can_run_twice(): void
    {
        $this->down();
        // The migration's down() keeps the enum on purpose, so put the database back to how it was before WASTE_OUT existed.
        DB::statement("ALTER TABLE stock_transactions MODIFY transaction_type ENUM('GRN_IN','PRODUCTION_IN','PRODUCTION_OUT','SALE_OUT','ADJUSTMENT_IN','ADJUSTMENT_OUT','TRANSFER_IN','TRANSFER_OUT','GRADE_OUT','GRADE_IN') NOT NULL");
        $this->assertStringNotContainsString("'WASTE_OUT'", DB::selectOne("SHOW COLUMNS FROM stock_transactions WHERE Field = 'transaction_type'")->Type);

        $this->up();
        $this->up();

        $enum = DB::selectOne("SHOW COLUMNS FROM stock_transactions WHERE Field = 'transaction_type'")->Type;
        foreach (['GRADE_OUT', 'GRADE_IN', 'WASTE_OUT', 'PRODUCTION_OUT', 'TRANSFER_IN'] as $type) {
            $this->assertStringContainsString("'{$type}'", $enum);
        }
        $this->assertSame(1, substr_count($enum, "'WASTE_OUT'"));
    }
}
