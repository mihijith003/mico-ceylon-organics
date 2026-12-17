# Removing "Costing Orders": Step 1 audit

**Step 2 done on 2026-12-16 with option A, including the usage table. No database change.**
The audit below describes the code as it was before removal. Data figures come from the **dev** database (`mico_inventory`);
live may differ, so section 10 has read-only queries to run there.

## 1. Code belonging to Costing Orders

| Kind | Files |
|---|---|
| Routes | 9 routes `production-orders.*` and the `use` line in `routes/web.php` |
| Controller | `app/Http/Controllers/ProductionOrderController.php` |
| Models | `ProductionOrder`, `ProductionFruitConsumption`, `ProductionPackagingConsumption` |
| FormRequests | `StoreProductionOrderRequest`, `UpdateProductionOrderRequest` |
| Policies | none |
| Views | `resources/views/production_orders/` (`index`, `create`, `edit`, `show`, `_form`) |
| JS / CSS | inline in those views only |
| Tests | `tests/Feature/ProductionCostingTest.php` (see section 6) |

Not to be confused with the new module: `SalesProductionOrder`, `SalesProductionOrderController`,
`ProductionOrderService`, routes `production.orders.*` and views `production/orders/` all **stay**.

## 2. Menu entries and links

| Where | What |
|---|---|
| `layouts/production_navbar.blade.php` | "Costing Orders" tab |
| `layouts/sidebar.blade.php` | The "Production" item **links to** `production-orders.index` and lists `production-orders.*` as active |
| `daily_batches/index.blade.php` | "New Production Run" button |
| `daily_batches/show.blade.php` | "Use in Production" button and the "Sorting & Production Usage" table with run links |

The sidebar is on every Admin page: removing the route without changing it would break the whole Admin area.

## 3. Permissions, seeders, activity log
- Permissions: the `permissions` table is empty. Access is by `role:Admin` on the controller. Nothing to clean up.
- Roles and seeders: nothing is specific to costing.
- Activity log: 4 rows (`log_name = production_orders`, PRD-0001 and PRD-0002). Only the costing
  detail page reads them. There is no global activity screen.

## 4. Database

| Table | Rows (dev) | Foreign keys pointing at it |
|---|---|---|
| `production_orders` | 2 (none soft-deleted) | `production_fruit_consumptions`, `production_packaging_consumptions` |
| `production_fruit_consumptions` | 2 | none |
| `production_packaging_consumptions` | 0 | none |

- No new-module table references these three.
- Columns are as created by migrations `2026_12_12_000003`, `_000004`, `_000005` (not to be edited).
- The three tables point outwards to `customers`, `items`, `units_of_measure`, `storage_locations`,
  `stock_batches`, `daily_fruit_batches` and `users`.
- `stock_transactions.reference_type = 'PRODUCTION'` + `reference_id` points at `production_orders`
  by convention only (no foreign key).
- `database/mico_inventory_schema.sql` (an older schema dump, no data) also mentions these tables.

## 5. Stock effects of the two runs

| Run | Type | Item | Stock batch | In | Out |
|---|---|---|---|---|---|
| PRD-0001 | PRODUCTION_OUT | Mango | BAT-0001 | | 50 kg |
| PRD-0001 | PRODUCTION_OUT | Mango | BAT-0002 | | 50 kg |
| PRD-0001 | PRODUCTION_IN | Dehydrated Mango Chunks | BAT-0003 (created) | 50 pcs @ Rs. 900 | |
| PRD-0002 | PRODUCTION_OUT | Banana | BAT-0006 | | 45 kg |
| PRD-0002 | PRODUCTION_IN | Banana Chips | BAT-0008 (created) | 15 kg @ Rs. 750 | |

- Finished stock from both runs is **still on hand in full**: BAT-0003 50 pcs, BAT-0008 15 kg
  (Rs. 56,250 of stock value together).
- Daily fruit batches consumed: PRD-0001 took 100 kg from FB-0001; PRD-0002 took 45 kg from FB-0003.
- Later new-module batches have since used the rest of BAT-0006.

## 6. What the rest of the app uses

| Used by | Dependency | Action when removing |
|---|---|---|
| `StockTransactionController` (stock ledger) | Builds a link with `route('production-orders.show')` for `PRODUCTION` rows | **Must change** to plain text, or the ledger table fails to load |
| `DailyFruitBatchController::show` | Loads `consumptions.productionOrder` | Remove |
| `DailyFruitBatch::consumptions()` | Returns `ProductionFruitConsumption` | Remove |
| Sidebar | See section 2 | Point "Production" at Sales Orders |
| Dashboard | Nothing | none |
| Reports | No report screens exist yet | none |
| New production module | Nothing from the costing code | none |

**Shared, must be kept:** `CodeGenerator`; `StockBatch`; `StockTransaction` and the
`PRODUCTION_IN` / `PRODUCTION_OUT` types (the new module writes them); `DailyFruitBatch` and
`DailyFruitBatchSource` (used by GRN completion and raw issue).

**Tests to adjust:**
- `ProductionCostingTest` also holds the only tests of daily fruit batch grouping and pages. Move
  those into a `DailyFruitBatchTest`; delete only the costing-run test.
- `RoleAccessTest` and `ProductionRoleAccessTest` list `/production-orders` URLs.

## 7. Code counter: PRD-

`code_counters` keys on dev: BAT, CUS, DRY, EMP, FB, GRN, ITM, LOC, PB, PO, PRD, SHP, SO, SUP, VI.

Costing runs and new Production Orders **share the single `PRD` counter** (now at 4):
PRD-0001 and PRD-0002 are costing runs, PRD-0003 and PRD-0004 are new production orders.
They **do not collide**: numbers are never issued twice, the records are in different tables, and
ledger rows differ by `reference_type`. The counter must be **left as it is**; resetting it would
reissue PRD-0001, which the ledger already uses.

## 8. "Daily Fruit Batches" tab (report only, not being removed)

- **What it is:** raw fruit grouped by item and intake date, with a supplier breakdown and weighted
  average cost per kg (`FB-` codes).
- **Depends on:** GRN completion (creates them automatically), `stock_batches`, suppliers. It also
  has a manual "Consolidate Ungrouped" action.
- **Overlap with the new module:** partial. The new raw issue picks **stock batches** by expiry, not
  daily batches; it only keeps each daily batch's remaining quantity in step. Costing was the main
  consumer of daily batches, so after removal the tab is mostly an intake and cost view.
- **Limitation:** stock adjustments and transfers do not update a daily batch's remaining quantity,
  so it can drift from real stock.

## 9. Options

| | What happens | Risk |
|---|---|---|
| **A (recommended)** | Remove code, routes, menus and links. Keep tables, rows and ledger. | Lowest. No database change; `git revert` brings the feature back. |
| B | A, plus a new migration dropping the 3 tables. Ledger rows stay. | Cost and yield detail of both runs is lost for good; ledger `PRODUCTION` rows point at nothing. |
| C | A or B, plus `ADJUSTMENT_OUT` for the finished stock and `ADJUSTMENT_IN` for the raw fruit. | Changes live stock. Right only if the runs never physically happened. |

**Why A:** it removes everything users see, with nothing to undo on the live database. Dropping three
small tables gains almost nothing and can be done later.

If the 50 pcs and 15 kg of finished goods are test data that do not physically exist, you do not need
option C's script: write them off on the existing **Stock Adjustment** screen, which records
adjustment rows properly. Returning the raw fruit is only right if that fruit is really still there.

**Plan for option A**
1. Delete the files in section 1; remove the routes.
2. Remove the tab and buttons; point the sidebar at Sales Orders; show `PRODUCTION` ledger
   references as plain text; remove the usage table from the daily batch page.
3. Move the daily batch tests; update the access tests.
4. Run `php artisan route:list` and the test suite.
5. `docs/deploy/remove-costing.sql`: under A it contains **no statements** (comments and checks only).
   Deploy notes will list the files to **delete** on the server, since unzipping does not remove files.

## 10. Read-only checks to run on live

```sql
SELECT production_number, status, process_type, finished_qty_produced FROM production_orders;
SELECT reference_number, transaction_type, item_id, stock_batch_id, qty_in, qty_out
  FROM stock_transactions WHERE reference_type = 'PRODUCTION' ORDER BY id;
SELECT prefix, last_number FROM code_counters WHERE prefix = 'PRD';
```
