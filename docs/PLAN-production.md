# Mico — Production Module Plan

Sales Orders → Production Orders → Batches → Cutting → Drying → Temperature Monitoring

**Status: approved 2026-12-15 with all recommendations in section 9. Phases A–E built; F not started.**

**Change 2026-12-16:** the old Costing Orders feature was removed (see `REMOVAL-costing.md`); this replaces the earlier decision to keep it.

Decisions: keep the costing module · no Opening Stock screen · Production Staff as in section 5 · `Asia/Colombo` · batch cap counts completed batches by actual quantity · production limited to KG products (source fruit and yield required on every finished product).

---

## 0. What the codebase already has (differs from the brief)

| Brief assumes | Actual | Effect on this plan |
|---|---|---|
| PO / GRN not built, stock tables may be missing | PO, GRN, `stock_batches`, `stock_transactions` are built and tested. The ledger enum already has `PRODUCTION_IN` / `PRODUCTION_OUT` | No stock migrations. Opening Stock screen is probably unnecessary (Q2) |
| No production module | A "Production" sidebar module exists: **Production & Costing** (`production_orders` table, `PRD-` numbers, `/production-orders`) and **Daily Fruit Batches** | The new table cannot be called `production_orders` (Q1) |
| `production_navbar` to be created | Exists with 2 tabs | Extend it |
| Select2 is a convention | Not loaded anywhere | Add from CDN |
| — | `database/mico_inventory_schema.sql` is schema-only (32 tables, 32 migration rows, no data) | Deploy SQL must insert roles and counters idempotently |

Existing problems found that affect this module:

1. `is_active` is not checked at login, so a deactivated user can still sign in. Fix in Phase A.
2. `layouts/app.blade.php` shows the full Admin sidebar to every role. Fix in Phase A (sidebar filtered by role, brand link goes to the role's home).
3. `RedirectIfAuthenticated` sends every logged-in user to `/dashboard` (403 for non-Admins). Fix in Phase A.
4. `UserController` requests hard-code `in:Admin,Supplier,Customer`. Add the new role.
5. `APP_TIMEZONE` is `UTC` (hard-coded in `config/app.php`), so "recorded at" and "produced today" would be 5½ hours off in Sri Lanka (Q4).

---

## 1. Design decisions (recommended, see questions)

- **The existing costing module stays untouched.** New order tables are `sales_production_orders`; the screens are labelled "Production Orders". The old screens are relabelled "Costing Orders" in the navbar.
- **`PRD-` counter is shared** with the old module: numbers stay unique across both, each list will have gaps.
- **Ledger rows** from the new module use `reference_type = 'PRODUCTION_BATCH'`, never `'PRODUCTION'` (which the old module uses with its own ids).
- **Both modules consume the same raw stock.** When the new raw issue takes from a stock batch that belongs to a Daily Fruit Batch, it also reduces that daily batch's `qty_remaining` and updates its status, in the same transaction.
- Existing columns stay `decimal(12,3)`; new quantity columns are `decimal(14,3)`.
- Access is role-based only, as today (the `permissions` table is unused).

---

## 2. Database

All new migrations are dated `2026_12_15_*`. No existing migration is edited.
All tables have `id bigint unsigned PK`, `created_at`, `updated_at`. "SD" = `deleted_at` soft delete. All FKs restrict on delete unless noted.

### 2.1 ALTER `items`
| Column | Type | Notes |
|---|---|---|
| source_item_id | bigint FK → items, nullable | raw fruit a finished product is made from |
| yield_ratio | decimal(8,3) nullable default 15.000 | kg raw per 1 kg finished |

Nullable in the database (existing rows). Required by FormRequest when `item_type = finished_product`; a product without them cannot get a Production Order. Index: `source_item_id`.

### 2.2 `employees` (SD)
| Column | Type |
|---|---|
| employee_code | varchar(20) unique (EMP-0001) |
| name | varchar(150) |
| designation | enum(peeler, cutter, machine_operator, supervisor, other) |
| phone | varchar(30) null |
| status | tinyint(1) default 1 |
| user_id | FK users null, unique, null on delete |

Index: (status, designation).

### 2.3 `cut_shapes` (SD)
code varchar(20) unique (SHP-0001) · name varchar(100) · description text null · status tinyint(1) default 1.
Seed: Chunk, Cube, Slice, Strip.

### 2.4 `dryers` (SD)
| Column | Type |
|---|---|
| dryer_code | varchar(20) unique (DRY-01…DRY-10) |
| name | varchar(100) |
| capacity_kg | decimal(14,3) null |
| min_temp_c, max_temp_c | decimal(5,1) null |
| status | enum(available, in_use, maintenance) default available |
| is_active | tinyint(1) default 1 |

Index: (is_active, status). Seed all 10. `in_use` is set only by load/unload.

### 2.5 `sales_orders` (SD)
| Column | Type |
|---|---|
| so_number | varchar(20) unique |
| customer_id | FK customers |
| order_date | date |
| required_date | date null |
| source | enum(admin, customer_portal) |
| status | enum(draft, submitted, approved, rejected, in_production, completed, cancelled) default draft |
| submitted_at, approved_at | datetime null |
| approved_by | FK users null |
| rejected_reason | text null (also records who rejected via activity log) |
| notes | text null |
| created_by | FK users |

Indexes: (customer_id, status), (status, required_date), order_date.

### 2.6 `sales_order_items`
sales_order_id FK (cascade) · item_id FK items (finished only) · uom_id FK units_of_measure · qty_ordered decimal(14,3) · unit_price decimal(12,4) null · qty_produced decimal(14,3) default 0 · remarks text null.
Indexes: sales_order_id, item_id.

### 2.7 `sales_production_orders`
| Column | Type |
|---|---|
| prd_number | varchar(20) unique |
| sales_order_id | FK sales_orders |
| sales_order_item_id | FK sales_order_items |
| item_id | FK items (finished) |
| raw_item_id | FK items (raw) |
| qty_target | decimal(14,3) |
| yield_ratio | decimal(8,3) snapshot |
| raw_qty_required | decimal(14,3) = qty_target × yield_ratio |
| qty_completed | decimal(14,3) default 0 |
| status | enum(planned, in_progress, completed, cancelled) default planned |
| target_date | date null |
| notes | text null |
| close_reason | text null (set when closed short) |
| closed_by | FK users null |
| closed_at | datetime null |
| cancel_reason | text null |
| created_by | FK users |

Indexes: (status, target_date), sales_order_id, sales_order_item_id.
One non-cancelled order per SO line, enforced under a row lock on the SO line.

### 2.8 `production_batches`
| Column | Type |
|---|---|
| batch_no | varchar(20) unique (PB-0001) |
| sales_production_order_id | FK |
| batch_date | date |
| planned_qty | decimal(14,3) |
| yield_ratio | decimal(8,3) snapshot |
| raw_qty_planned | decimal(14,3) |
| raw_qty_issued | decimal(14,3) default 0 |
| actual_finished_qty | decimal(14,3) null |
| actual_yield_ratio | decimal(8,3) null = raw_qty_issued ÷ actual_finished_qty |
| status | enum(planned, raw_issued, cutting, drying, completed, cancelled) default planned |
| finished_stock_batch_id | FK stock_batches null |
| override_reason | text null (batch exceeded the order target) |
| cancel_reason | text null |
| completed_at | datetime null |
| completed_by | FK users null |
| notes | text null |
| created_by | FK users |

Indexes: (sales_production_order_id, status), batch_date, (status, completed_at).

### 2.9 `production_batch_raw_issues`
production_batch_id FK · stock_batch_id FK · qty decimal(14,3) · unit_cost decimal(12,4) · issued_by FK users.
Indexes: production_batch_id, stock_batch_id.
Trace: finished stock batch → production batch → raw issue → raw stock batch → GRN → PO → supplier.

### 2.10 `cutting_logs`
| Column | Type |
|---|---|
| production_batch_id | FK |
| cut_shape_id | FK |
| cutter_employee_id | FK employees |
| peeler_employee_id | FK employees null |
| started_at | datetime |
| ended_at | datetime null |
| qty_in | decimal(14,3) |
| qty_out, waste_qty | decimal(14,3) null until finished |
| notes | text null |
| recorded_by | FK users |
| time_correction_reason | text null |
| corrected_by | FK users null |
| corrected_at | datetime null |

Indexes: production_batch_id, (cutter_employee_id, started_at), (cut_shape_id, started_at).

### 2.11 `drying_runs`
| Column | Type |
|---|---|
| production_batch_id | FK |
| dryer_id | FK |
| loaded_qty | decimal(14,3) |
| loaded_by_employee_id | FK employees |
| loaded_at | datetime |
| min_temp_c, max_temp_c | decimal(5,1) null, snapshot at load |
| unloaded_at | datetime null |
| unloaded_by_employee_id | FK employees null |
| dried_qty_out | decimal(14,3) null |
| status | enum(running, completed, aborted) default running |
| notes | text null |
| recorded_by | FK users |

Indexes: (dryer_id, status), (production_batch_id, status).

### 2.12 `dryer_temperature_logs`
drying_run_id FK · dryer_id FK · recorded_at datetime · temperature_c decimal(5,1) · recorded_by_employee_id FK employees · recorded_by FK users · is_out_of_range tinyint(1) default 0 · notes text null.
Indexes: (dryer_id, recorded_at), (drying_run_id, recorded_at), is_out_of_range.
Append-only: no edit or delete. A mistake is corrected by a new reading with a note.

### 2.13 `code_counters`
Add rows: SO, PB, EMP, DRY (at 10), SHP (at 4). `PRD` and `BAT` already exist.

### 2.14 Relationships
```
Customer 1─* SalesOrder 1─* SalesOrderItem 1─* SalesProductionOrder 1─* ProductionBatch
Item (finished) *─1 Item (raw)                  via source_item_id
ProductionBatch 1─* RawIssue *─1 StockBatch
ProductionBatch 1─* CuttingLog  *─1 CutShape, Employee (cutter, peeler)
ProductionBatch 1─* DryingRun   *─1 Dryer
DryingRun       1─* DryerTemperatureLog
ProductionBatch 0..1─1 StockBatch (finished goods)
Employee 0..1─1 User
```

---

## 3. Business rules

### 3.1 Raw issue
- Quantity = `raw_qty_planned` = planned_qty × yield_ratio. Issued once, in full.
- Inside one transaction: lock the batch, then lock eligible raw `stock_batches` (same raw item, active, qty > 0, **not expired**), ordered by expiry date (no expiry last), then id.
- Writes `production_batch_raw_issues` and one `PRODUCTION_OUT` ledger row per stock batch touched.
- Not enough stock: nothing is written; the message shows required, available and shortfall.

### 3.2 Batch cap
`sum(actual of completed batches) + sum(planned of open batches) + new planned ≤ qty_target`, otherwise an override reason is required (Q5).

### 3.3 Cutting
- Start: cutter, optional peeler, shape, qty_in; server sets `started_at`.
- Finish: qty_out, waste; server sets `ended_at`. `qty_out + waste_qty ≤ qty_in`.
- Sum of qty_in ≤ raw issued.
- Only Admin can correct times, with a reason; old and new values go to the activity log.

### 3.4 Drying
- Dryer must be active and available. The dryer row is locked, then checked for an open run.
- `loaded_qty ≤ sum(finished cutting qty_out) − sum(loaded_qty of non-aborted runs)`.
- Above dryer capacity: warning with confirm, not a block.
- Abort: requires a note; the loaded quantity becomes available to load again.
- Cutting and drying can overlap: the batch status shows the furthest stage reached, and cutting can still be added while `drying`.

### 3.5 Temperature
- `recorded_at` = server time; only for a dryer with a running run.
- Out of range: compared with the run's min/max snapshot; a missing limit is not checked.
- Overdue: more than 60 minutes since the last reading (or since loading, if none).
- Missed checks (report): expected = whole hours the run lasted; any gap over 65 minutes is listed, including load→first and last→unload.

### 3.6 Completion
- Requires: no running dryer, no unfinished cutting log, at least one completed drying run.
- Actual qty defaults to total dried out; storage location must be `finished_goods`.
- Raw cost = Σ(issue qty × unit cost). Finished `unit_cost` = raw cost ÷ actual qty.
- Creates the finished stock batch (`BAT-`, expiry = completion date + `shelf_life_days` if set) and a `PRODUCTION_IN` ledger row.
- `qty_completed` and `qty_produced` are recalculated from completed batches, not incremented.

### 3.7 Status transitions
Held as a constant map on each model; any other move is rejected.

**Sales order**
| From | To | By / when |
|---|---|---|
| draft | submitted, cancelled | Admin or owner |
| submitted | approved, rejected | Admin (reject needs a reason) |
| submitted | cancelled | Admin or owner |
| approved | in_production | first Production Order created |
| approved | cancelled | Admin |
| in_production | completed | every line's Production Order is completed |
| in_production | approved | all its Production Orders cancelled |

`rejected`, `completed`, `cancelled` are final. Lines are editable only in `draft`.

**Production order**
| From | To | When |
|---|---|---|
| planned | in_progress | first raw issue |
| in_progress | completed | qty_completed ≥ target, or Admin closes short with a reason (no open batches) |
| planned, in_progress | cancelled | no batch is issued or completed |

**Production batch**
| From | To | When |
|---|---|---|
| planned | raw_issued | raw issue |
| raw_issued | cutting | first cutting log |
| cutting | drying | first dryer load |
| drying | completed | completion |
| planned | cancelled | with reason |
| raw_issued | cancelled | with reason; stock returned to the same batches as `ADJUSTMENT_IN` |

No cancel after cutting starts. Completed batches cannot be re-opened.

**Drying run:** running → completed | aborted.

---

## 4. Routes

Admin = `role:Admin`. Staff = `role:Admin|Production Staff`. Customer = `role:Customer`. Supplier: none.
`data` routes are DataTables server-side POST.

### 4.1 Master files (Admin)
For each of `employees`, `cut-shapes`, `dryers`:
| Verb | URI | Name |
|---|---|---|
| GET | /master/{m} | master.{m}.index |
| POST | /master/{m}/data | master.{m}.data |
| POST | /master/{m} | master.{m}.store |
| GET | /master/{m}/{id}/edit-data | master.{m}.edit-data |
| PUT | /master/{m}/{id} | master.{m}.update |
| POST | /master/{m}/{id}/toggle | master.{m}.toggle |

Deactivation is blocked while the record is in use by an open record (running dryer run, unfinished cutting log, batch not completed). No delete routes.
Items: existing routes; form gains Source Fruit and Yield Ratio.

### 4.2 Sales orders (Admin)
| Verb | URI | Name |
|---|---|---|
| GET | /sales-orders | sales-orders.index |
| POST | /sales-orders/data | sales-orders.data |
| GET | /sales-orders/create | sales-orders.create |
| POST | /sales-orders | sales-orders.store |
| GET | /sales-orders/{salesOrder} | sales-orders.show |
| GET | /sales-orders/{salesOrder}/edit | sales-orders.edit |
| PUT | /sales-orders/{salesOrder} | sales-orders.update |
| POST | /sales-orders/{salesOrder}/submit | sales-orders.submit |
| POST | /sales-orders/{salesOrder}/approve | sales-orders.approve |
| POST | /sales-orders/{salesOrder}/reject | sales-orders.reject |
| POST | /sales-orders/{salesOrder}/cancel | sales-orders.cancel |

### 4.3 Customer portal (Customer)
| Verb | URI | Name |
|---|---|---|
| GET | /customer/dashboard | customer.dashboard |
| GET | /customer/orders | customer.orders.index |
| POST | /customer/orders/data | customer.orders.data |
| GET | /customer/orders/create | customer.orders.create |
| POST | /customer/orders | customer.orders.store |
| GET | /customer/orders/{salesOrder} | customer.orders.show |
| GET | /customer/orders/{salesOrder}/edit | customer.orders.edit |
| PUT | /customer/orders/{salesOrder} | customer.orders.update |
| POST | /customer/orders/{salesOrder}/submit | customer.orders.submit |
| POST | /customer/orders/{salesOrder}/cancel | customer.orders.cancel |

`SalesOrderPolicy` returns 403 for another customer's order. The customer id always comes from the logged-in user, never from the request. Customers do not see or enter prices, costs or temperatures.

### 4.4 Production orders and batches
| Verb | URI | Name | Role |
|---|---|---|---|
| GET | /production/orders | production.orders.index | Admin |
| POST | /production/orders/data | production.orders.data | Admin |
| POST | /production/orders | production.orders.store | Admin |
| GET | /production/orders/{order} | production.orders.show | Admin |
| POST | /production/orders/{order}/close | production.orders.close | Admin |
| POST | /production/orders/{order}/cancel | production.orders.cancel | Admin |
| POST | /production/orders/{order}/batches | production.orders.batches.store | Admin |
| GET | /production/batches | production.batches.index | Staff |
| POST | /production/batches/data | production.batches.data | Staff |
| GET | /production/batches/{batch} | production.batches.show | Staff |
| POST | /production/batches/{batch}/issue-raw | production.batches.issue-raw | Admin |
| POST | /production/batches/{batch}/complete | production.batches.complete | Admin |
| POST | /production/batches/{batch}/cancel | production.batches.cancel | Admin |

### 4.5 Cutting, drying, temperature
| Verb | URI | Name | Role |
|---|---|---|---|
| GET | /production/cutting | production.cutting.index | Staff |
| POST | /production/cutting/data | production.cutting.data | Staff |
| POST | /production/batches/{batch}/cutting | production.cutting.start | Staff |
| POST | /production/cutting/{log}/finish | production.cutting.finish | Staff |
| PUT | /production/cutting/{log}/times | production.cutting.correct | Admin |
| GET | /production/drying | production.drying.index | Staff |
| POST | /production/drying/data | production.drying.data | Staff |
| POST | /production/batches/{batch}/drying | production.drying.load | Staff |
| POST | /production/drying/{run}/unload | production.drying.unload | Staff |
| POST | /production/drying/{run}/abort | production.drying.abort | Admin |
| GET | /production/temperature | production.temperature.index | Staff |
| POST | /production/temperature | production.temperature.store | Staff |

### 4.6 Reports (Admin)
| Verb | URI | Name |
|---|---|---|
| GET | /production/reports | production.reports.index |
| GET | /production/reports/temperature (+ /print, /csv) | production.reports.temperature[.print/.csv] |
| GET | /production/reports/fulfilment (+ /print, /csv) | production.reports.fulfilment[.print/.csv] |
| GET | /production/reports/cutting (+ /print, /csv) | production.reports.cutting[.print/.csv] |

CSV uses `streamDownload` + `fputcsv`, with cells starting `= + - @` escaped. Charts use Chart.js from CDN. No new composer packages.

Existing `/production-orders/*` and `/daily-batches/*` routes are unchanged.

---

## 5. Permissions

| Area | Admin | Production Staff (proposed) | Customer | Supplier |
|---|---|---|---|---|
| Masters, items, users, stock, purchasing, costing | full | none | none | none |
| Sales orders | full | none | own only (portal) | none |
| Production orders | full | none | progress of own order | none |
| Batches | full | view, no costs | dates, quantities, status | none |
| Raw issue, complete, cancel | yes | no | no | none |
| Cutting start/finish | yes | yes | no | none |
| Correct cutting times | yes | no | no | none |
| Dryer load/unload | yes | yes | no | none |
| Abort drying run | yes | no | no | none |
| Temperature entry | yes | yes | no | none |
| Reports, dashboard | yes | no | no | none |

Staff land on the Temperature Log after login. If their user is linked to an employee, that employee is preselected in forms.

---

## 6. Screens

- **Sidebar:** the existing "Production" entry covers the whole module. Items are filtered by role.
- **production_navbar:** Sales Orders · Production Orders · Batches · Cutting · Drying · Temperature Log · Reports · Costing Orders · Daily Fruit Batches.
- Sales order list (KPI cards, filters), create/edit (line table), show (actions, ordered-vs-produced bar).
- Production order show: summary, batches table, Add Batch modal, close/cancel.
- Batch show: stepper Issue Raw → Cutting → Drying → Complete.
- Temperature Log: a card per running dryer (last reading, minutes since, OVERDUE badge), record modal, auto-refresh every 60 s.
- Dashboard additions: orders awaiting approval, active production orders, dryers in use / active dryers, overdue checks (red), kg produced today.
- KPI cards and dashboard count the new module only.

---

## 7. Folder tree (new and changed)

```
app/
  Http/Controllers/   EmployeeController, CutShapeController, DryerController,
                      SalesOrderController, CustomerOrderController,
                      SalesProductionOrderController, ProductionBatchController,
                      CuttingLogController, DryingRunController,
                      TemperatureLogController, ProductionReportController
                      (changed: ItemController, UserController, DashboardController,
                       CustomerPortalController, AuthenticatedSessionController)
  Http/Requests/      Store/Update for each master and sales order; StoreBatchRequest,
                      CuttingStart/Finish/CorrectRequest, DryingLoad/UnloadRequest,
                      StoreTemperatureRequest, CompleteBatchRequest
                      (changed: Store/UpdateItem, Store/UpdateUser, Auth/LoginRequest)
  Models/             Employee, CutShape, Dryer, SalesOrder, SalesOrderItem,
                      SalesProductionOrder, ProductionBatch, ProductionBatchRawIssue,
                      CuttingLog, DryingRun, DryerTemperatureLog  (all LogsActivity)
                      Concerns/HasStatusTransitions
  Policies/           SalesOrderPolicy
  Services/           SalesOrderService, RawIssueService, DryingService,
                      BatchCompletionService, TemperatureMonitor
database/
  migrations/2026_12_15_*   (alter items + 11 tables + counters)
  seeders/                  ProductionModuleSeeder (dryers, shapes), RolePermissionSeeder (+ role)
resources/views/      employees/, cut_shapes/, dryers/, sales_orders/, customer_portal/,
                      production/{orders,batches,cutting,drying,temperature,reports}/
                      (changed: layouts/{app,sidebar,master_navbar,production_navbar},
                       items/{create,edit,show}, users/{create,edit}, dashboard)
routes/web.php
tests/Feature/        BatchCapTest, RawIssueFefoTest, DryerBookingTest,
                      CustomerOrderAccessTest, ProductionRoleAccessTest, TemperatureLogicTest
docs/deploy/production-module.sql
```

---

## 8. Phases

| Phase | Content |
|---|---|
| A | Migrations, seeders, models, three masters, item fields, role, layout/login fixes, raw stock check (and Opening Stock only if Q2 says yes) |
| B | Sales orders, policy, customer portal |
| C | Production orders, batches, raw issue (FEFO) |
| D | Cutting logs |
| E | Drying and temperature logging |
| F | Reports, dashboard, deploy SQL |

Each phase ends with test steps and a stop. Tests run against `mico_inventory_test`. Nothing is committed.

### Deployment (produced in Phase F)
`docs/deploy/production-module.sql` (MySQL 8.4, UTF-8): the `items` ALTER, the new tables, idempotent seed rows (dryers, shapes, `Production Staff` role, code counters) and `migrations` rows so a later `php artisan migrate` does not re-run them.
Steps: back up the database → upload code → run the SQL → add `APP_TIMEZONE` to `.env` (if Q4 = yes) → `php artisan config:clear`, `view:clear`, `route:clear`, `permission:cache-reset` → create staff users → set each product's source fruit and yield → set dryer limits.

---

## 9. Questions

1. **Existing Production & Costing module:** keep it beside the new flow (recommended), hide it from the menu, or replace it? Replacing needs a decision about its live data.
2. **Opening Stock screen:** PO → GRN already creates raw stock with supplier, cost, expiry and location. Skip the temporary screen (recommended)? If you still want it, `stock_batches` also needs a `supplier_id` column.
3. **Production Staff role:** is the column in section 5 right? In particular, should staff be able to issue raw fruit or complete a batch?
4. **Time zone:** switch to `Asia/Colombo` (recommended)? Timestamps already saved will then read 5½ hours earlier than they happened.
5. **Batch cap:** count completed batches by actual quantity (recommended, so a short batch can be made up without an override) or strictly by planned quantity?
6. **Product units:** the dev item "Dehydrated Mango Chunks" is in PCS. A 15:1 kg ratio needs kg. Should production be limited to finished products in KG (recommended), and are any bottled products among them that should not require a source fruit?

## 10. Assumptions
- One Production Order per SO line, target = quantity ordered. One product has one source fruit.
- Required source fruit and yield apply to every finished product (see Q6).
- Customers can save a draft, submit and cancel before approval. A rejected order is not reopened.
- Over-production is allowed; the actual quantity is recorded as is.
- Expired raw stock is never issued.
- Dryer minimum, maximum and capacity stay empty until the factory gives values.
- No notifications (email/SMS); overdue checks show on screen only.
- Out of scope: dispatch, delivery, invoicing, packaging.
