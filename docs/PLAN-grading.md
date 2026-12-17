# Mico — Post-Drying Grading Plan

Drying → **Grading** → Complete. After drying, the fruit is sorted by condition, each portion is graded, and finished stock is then held **per grade**.

**Status: approved 2026-12-17 with the answers in section 14. Phases A and B built; C–D not started.**

Rules (same as before): new migrations only; never edit a migration that has already run; never run `migrate:fresh`, `migrate:reset` or `db:wipe`; no commits; ServicePro untouched. Reuses `CodeGenerator`, `master_navbar`, `production_navbar`, FormRequests, activitylog (`LogsModelActivity`), role middleware, server-side DataTables, SweetAlert2, modals for masters, full pages for documents.

> **The factory must confirm the real grade definitions.** Grades A, B and C use the wording given by the factory (Perfect / Slightly Damaged / Heavy Damage); how each is judged in practice (size of pieces, colour, moisture) is still to be confirmed, and every grade stays editable. This warning is shown on the Grades master screen and on the grading screen, and repeated in the deploy notes.

---

## 0. What the code does today (affects this plan)

| Finding | Effect |
|---|---|
| `BatchCompletionService::complete()` takes a typed `actual_finished_qty`, creates **one** `stock_batches` row and **one** `PRODUCTION_IN` row, and sets `production_batches.finished_stock_batch_id` | Replaced by a per-grade version. The typed quantity goes away: the actual is the sum of saleable grade quantities |
| `stock_transactions.transaction_type` is a MySQL **enum** with 8 values; `GRADE_OUT` / `GRADE_IN` are **not** there | A migration must alter the enum (raw `ALTER TABLE … MODIFY`) |
| `StockController::transfer()` merges into an existing destination batch when item, location, cost, GRN line and expiry match | **Must also match `grade_id` and copy it**, otherwise a transfer would silently merge two grades |
| `ProductionOrderService::recalculate()` sets `qty_completed` and `qty_produced` from `sum(actual_finished_qty)` of completed batches | Gets a "qualifying quantity" rule (section 4.5) |
| `ProductionOrderService::committed()` (batch cap) also sums `actual_finished_qty` | Uses the same qualifying quantity |
| `production_batches.status` is an enum: planned, raw_issued, cutting, drying, completed, cancelled | **No new batch status.** The Grading step is derived from the grading record (section 5). No enum change |
| There is no settings table or app config file | Tolerance lives in a new `config/production.php` (Q4) |
| **Reports were never built** (old Phase F): no report controller, no `production.reports.*` routes, no Chart.js anywhere, and no "Sales Order Fulfilment report" | The brief asks to "add the grade split to the Sales Order Fulfilment report". That report does not exist, so Phase D **creates** it (with the grade split) together with a Reports index page. The other old Phase F items (temperature report, cutting report, most dashboard cards) stay unbuilt unless you ask |
| `finished_stock_batch_id` can hold only one stock batch | Left as is for old batches. New graded batches leave it **null**; the link to their stock batches is `batch_grading_lines.stock_batch_id` |
| The PDF stock summary (`StockController::printSummary`) filters by item, category, location, status | Gets the grade filter too |

---

## 1. Decisions

- **One grading row per production batch, ever.** It moves draft → finalized, and Admin can reopen it to draft with a reason. History is in the activity log. This makes "one final grading per batch" a plain unique key.
- **A grade is either sellable or reject.** Exactly one of `is_sellable` / `is_reject` must be true (validated). Sellable grades become stock; reject is waste and never becomes stock (Q1).
- **Grade codes are typed by the user** (`GRD-A` style, unique), not generated, so no new code counter.
- **Seeds never overwrite.** Seeded grades are inserted only if the code is missing, so the factory's edits survive a re-seed or a re-run of the deploy SQL.
- **Existing data is not rewritten.** Completed batches and stock created before grading keep `grade_id = null` (section 7).
- Quantities are `decimal(14,3)`, matching the production module.

---

## 2. Database

All new migrations are dated `2026_12_17_*`. No existing migration is edited. `id`, `created_at`, `updated_at` on every new table. "SD" = soft delete. FKs restrict on delete unless noted.

### 2.1 `grades` (master, SD)
| Column | Type | Notes |
|---|---|---|
| code | varchar(20) unique | `GRD-A` style, typed by the user, upper-cased |
| name | varchar(100) | |
| description | text null | |
| sort_order | smallint unsigned default 0 | lower = better. The lowest-sorted active sellable grade is the "top grade" used for A-grade % (Q8) |
| is_sellable | tinyint(1) default 1 | |
| is_reject | tinyint(1) default 0 | true = waste, never stock |
| status | tinyint(1) default 1 | deactivate instead of delete |

Index: (status, sort_order). Rule: exactly one of `is_sellable` / `is_reject`.
Seed (the factory's grades; names and descriptions stay editable): `GRD-A` Grade A, **Perfect** · `GRD-B` Grade B, **Slightly Damaged** · `GRD-C` Grade C, **Heavy Damage** (all sellable, sort order 1–3) and `GRD-R` Reject (waste: `is_reject = 1`, `is_sellable = 0`, sort order 9). There is no Fines grade. Reject is kept because rejected fruit must be recorded as waste instead of becoming an unexplained gap; it can be deactivated if the factory does not want it.

### 2.2 `batch_gradings`
| Column | Type | Notes |
|---|---|---|
| production_batch_id | FK production_batches, **unique** | one grading per batch |
| graded_at | datetime | defaults to now, editable |
| graded_by_employee_id | FK employees, nullable (required at finalize) | the person who sorted |
| total_dried_qty | decimal(14,3) | snapshot of the dried quantity; refreshed on each draft save and on finalize |
| unaccounted_reason | text null | required when the gap exceeds the tolerance |
| tolerance_percent | decimal(5,2) null | tolerance in force when finalized (snapshot) |
| notes | text null | |
| status | enum(draft, finalized) default draft | |
| finalized_by | FK users null | |
| finalized_at | datetime null | |
| reopened_by | FK users null | latest reopen only; full history in the activity log |
| reopened_at | datetime null | |
| reopen_reason | text null | |
| recorded_by | FK users | |

Indexes: unique `production_batch_id`; (status, graded_at); `graded_by_employee_id`.

### 2.3 `batch_grading_lines`
| Column | Type | Notes |
|---|---|---|
| batch_grading_id | FK batch_gradings, cascade | |
| grade_id | FK grades | |
| qty | decimal(14,3) | more than 0; a grade with no quantity has no row |
| remarks | text null | |
| stock_batch_id | FK stock_batches null | filled at completion (sellable grades only); the lineage link |

**Unique (batch_grading_id, grade_id).** Indexes: `grade_id`, `stock_batch_id`.

### 2.4 ALTER `stock_batches`
`grade_id` bigint unsigned **nullable** FK → grades. Index (item_id, grade_id). Null = created before grading existed, or raw/other stock.

### 2.5 ALTER `sales_order_items`
`required_grade_id` bigint unsigned **nullable** FK → grades. Index. Null = any sellable grade. Only a sellable, active grade can be chosen.

### 2.6 ALTER `stock_transactions`
`transaction_type` enum gets `GRADE_OUT`, `GRADE_IN`. Done with `DB::statement('ALTER TABLE … MODIFY …')` listing all 10 values. Guarded so it is safe to run when the values already exist. The `down()` is a no-op, since shrinking the enum could destroy rows.

### 2.7 Config (no table)
`config/production.php`:
```php
'grading_tolerance_percent' => (float) env('GRADING_TOLERANCE_PERCENT', 2),
```
Changing it means editing `.env` and clearing the config cache.

### 2.8 Relationships
```
ProductionBatch 1─0..1 BatchGrading 1─* BatchGradingLine *─1 Grade
BatchGradingLine 0..1─1 StockBatch (one per sellable grade, after completion)
StockBatch *─0..1 Grade        SalesOrderItem *─0..1 Grade (required grade)
BatchGrading *─1 Employee (graded by)
```

---

## 3. Grading rules

All in `GradingService`; every write is a `DB::transaction` with `lockForUpdate` on the batch (and the grading).

### 3.1 Who and when
- Grading can be opened only when the batch is `drying`, no dryer run is running, no cutting log is open, and at least one drying run is completed (the same checks as completion today).
- **Dried quantity available** = Σ `dried_qty_out` of the batch's completed drying runs.
- While a grading is **finalized** or the batch is completed, a new dryer load is blocked ("grading already finalized, reopen it first"). While it is a draft, loading is allowed and the snapshot refreshes on the next save.

### 3.2 Save draft (Admin, Production Staff)
- Per grade a quantity ≥ 0 (3 dp). Rows with 0 are not stored. Only active grades are offered.
- **Sum of grade quantities may not exceed the dried quantity** (tolerance 0.0005 for rounding). Rejected, nothing saved.
- The screen shows: dried quantity, running total, unaccounted difference, and % per grade (of the dried quantity).
- A draft can be saved and edited freely.

### 3.3 Finalize (Admin, Production Staff)
- Needs at least one line and a graded-by employee.
- `unaccounted = dried − sum`; `pct = unaccounted ÷ dried × 100`. If `pct` is **above the tolerance** (default 2%), `unaccounted_reason` is required. Within tolerance, the reason is optional.
- Stores `tolerance_percent` used. After this the lines are read-only.

### 3.4 Reopen (Admin only)
- Only while the batch is not completed, with a reason. Sets the grading back to `draft`, stores `reopened_*` and writes an activity-log entry with old and new quantities. Once the batch is completed the grading can no longer be reopened; use Stock re-grade (section 6).

### 3.5 Statuses
| Grading | To | When |
|---|---|---|
| (none) | draft | first save |
| draft | finalized | finalize, tolerance rule passed |
| finalized | draft | Admin reopen with reason, batch not completed |

The batch stepper is derived (section 5); `production_batches.status` is unchanged by grading.

---

## 4. Completion (changed)

### 4.1 Blockers (all of the old ones, plus)
- A **finalized** grading must exist: *"Grade this batch first."*
- At least one sellable grade with qty > 0. **A grading that is entirely reject cannot be completed** (decided). The Admin must reopen and correct it; a batch cannot be cancelled once cutting has started.

### 4.2 What it does (Admin only, as today; one transaction)
1. Lock batch, production order, grading and its lines.
2. **Actual finished quantity = Σ quantities of sellable grades.** Rejects are listed as waste on the batch and create no stock.
3. Cost: `GradingService::allocateRawCostByWeight()` (4.3).
4. For **each sellable line**: create a `stock_batches` row (`BAT-` code, `item_id` = finished product, `grade_id` set, the chosen finished-goods location, expiry derived exactly as today from `shelf_life_days`, `unit_cost` from 4.3, `qty_on_hand` = the grade quantity) and write one `PRODUCTION_IN` ledger row (`reference_type = PRODUCTION_BATCH`, `reference_id` = batch id, notes name the grade). Save the new id in `batch_grading_lines.stock_batch_id`.
5. Batch: `actual_finished_qty` = sellable total, `actual_yield_ratio` = raw issued ÷ actual, status `completed`, `finished_stock_batch_id` left null.
6. `ProductionOrderService::recalculate()` updates `qty_completed` and `qty_produced` (4.5).
7. Activity log entry.

### 4.3 Cost split (one swappable method)
`GradingService::allocateRawCostByWeight(ProductionBatch $batch, Collection $sellableLines): array` returns `[grade_id => unit_cost]`.
`raw cost = Σ(issue qty × unit cost)`; every sellable grade gets `raw cost ÷ sellable qty`, the same cost per kg. Rejects carry no cost (their share is absorbed by the sellable grades; this is a loss). A value-weighted method can replace this one method later without touching the rest.

### 4.4 Completion form
Loses the "Actual finished qty" field (read-only total shown). Keeps the finished-goods location and notes. One location for all grades (Q3).

### 4.5 Sales order progress and the batch cap
One helper, `ProductionOrderService::qualifyingQty(ProductionBatch, SalesOrderItem)`:
- line has `required_grade_id` → quantity of **that grade** in the batch's finalized grading;
- otherwise → all **sellable** grade quantities (= `actual_finished_qty`);
- a batch completed **before grading existed** (no grading row) counts its whole `actual_finished_qty` for a line with no required grade, and 0 for a line that requires a grade.

**One sales order can be filled from several production batches (several dryer loads) and several grades.** A line with no required grade collects every sellable grade from every completed batch of its production order, so a mix of A, B and C counts. To order an exact combination (for example 100 kg A and 50 kg B), enter two lines for the same product, each with its own required grade; each line has its own production order and its own progress. Grading is per production batch, so a batch dried in several dryer runs is graded once, as one pool.

`qty_produced` and `SalesProductionOrder.qty_completed` use it, so a production order for "Grade A only" finishes only when enough Grade A exists. The batch cap in `committed()` uses the same quantity (Q7). Both are still recalculated from completed batches, never incremented.

---

## 5. Screens

- **Batch show page:** stepper Issue Raw → Cutting → Drying → **Grading** → Complete. Derived:
  Grading = *done* when a grading is finalized, *now* when the batch can be graded (or a draft exists), *todo* before. Complete = *now* once finalized.
  The Grading card: dried quantity (from the runs), a row per active grade (qty input, remarks, % of dried), running total, unaccounted difference (turns red above tolerance and shows the reason box), employee, date/time, notes, **Save draft** and **Finalize** (SweetAlert2 confirm). After finalizing: a read-only summary with a "Reopen" button for Admin (reason prompt). Completed batches show the grading summary and the stock batch created for each grade (Admin sees cost). Production Staff never see costs. The "confirm real grade definitions" notice appears here.
- **Master Files → Grades** (Admin): modal CRUD, deactivate/activate instead of delete. Grades are never deleted. A grade cannot be **deactivated** while a draft grading or an unfinished sales order uses it; once it has been **used at all** (grading line, stock batch or order line) its code and type are locked and only name, description and order can change. (Refined from the first draft, which would have made it impossible ever to retire a grade that had history.) Placeholder notice at the top.
- **production_navbar:** new tab **Grading** (Staff) between Drying and Temperature Log, and **Reports** (Admin). **master_navbar:** new tab Grades.
- **Grading list** (`/production/gradings`): server-side DataTable of all gradings. Filters: date range (graded_at), fruit (the batch's raw fruit), grade (gradings containing that grade). Columns: batch, product, fruit, date, dried kg, graded kg, reject %, status. Row opens the batch.
- **Stock screens:** a Grade column and Grade filter on the batch list and the item batch table; filter on the summary and PDF. Legacy rows show "Ungraded". A **Re-grade** button (Admin) on a finished-goods batch with stock.
- **Sales Order form** (Admin, draft only): optional "Required grade" per line (sellable active grades). Show page shows it.
- **Customer portal:** the order line shows "Grade: X" only when `required_grade_id` is set. No costs. Customers cannot set it.
- **Dashboard:** one card, "Grade A share this week" (real data only; "No graded batches this week" when empty).

---

## 6. Re-grading (Admin, with reason)

`StockRegradeService::regrade(StockBatch $source, Grade $to, float $qty, string $reason, User $by)`, one transaction:
1. Lock the source stock batch.
2. Checks: source item is a finished product; source has at least `$qty` on hand; `$to` is active and sellable; `$to` differs from the source grade.
3. Source `qty_on_hand` reduced (status `exhausted` at 0); ledger **`GRADE_OUT`** on the source (`reference_type = REGRADE`).
4. Destination: lock and reuse an active batch with the same item, location, grade, cost and expiry; else create a new `BAT-` batch with `grade_id = $to`. Ledger **`GRADE_IN`** on it.
5. The cost per kg moves with the stock (Q5). Reason goes to the ledger notes and the activity log.
6. Never edits or deletes a past ledger row (the model already forbids it).

`StockController::transfer()` is changed to match and copy `grade_id`. `adjust()` works on a given batch, so grade carries over unchanged.

---

## 7. Existing data

| Data | Handling |
|---|---|
| Batches already `completed` | Untouched. No grading row. Their stock keeps `grade_id = null`, shown as "Ungraded" |
| Batches currently `drying` (not completed) when this goes live | Must be graded before they can be completed. The old complete form is replaced |
| Existing finished stock (`grade_id` null) | Stays valid and sellable. Admin may re-grade it into a grade (Q6) |
| Existing sales order lines | `required_grade_id` null = any sellable grade, so behaviour is unchanged. Old completed batches still count towards their progress |
| Existing raw / GRN stock | `grade_id` stays null; grade does not apply to raw items |
| Reports | Grading, quality and grade-split figures use graded batches only, and state how many completed batches are excluded as "before grading" |

---

## 8. Routes

Admin = `role:Admin`. Staff = `role:Admin|Production Staff`. Customer / Supplier have no access (every group has role middleware).

| Verb | URI | Name | Role |
|---|---|---|---|
| GET | /master/grades | master.grades.index | Admin |
| POST | /master/grades/data | master.grades.data | Admin |
| POST | /master/grades | master.grades.store | Admin |
| GET | /master/grades/{id}/edit-data | master.grades.edit-data | Admin |
| PUT | /master/grades/{id} | master.grades.update | Admin |
| POST | /master/grades/{id}/toggle | master.grades.toggle | Admin |
| GET | /production/gradings | production.gradings.index | Staff |
| POST | /production/gradings/data | production.gradings.data | Staff |
| POST | /production/batches/{batch}/grading | production.gradings.save | Staff |
| POST | /production/batches/{batch}/grading/finalize | production.gradings.finalize (saves and finalizes in one step) | Staff |
| POST | /production/gradings/{grading}/reopen | production.gradings.reopen | Admin |
| POST | /production/batches/{batch}/complete | production.batches.complete (existing, new request) | Admin |
| POST | /stock/regrade | stock.regrade | Admin |
| GET | /production/reports | production.reports.index | Admin |
| GET | /production/reports/grading (+ /print, /csv) | production.reports.grading[.print/.csv] | Admin |
| GET | /production/reports/quality (+ /print, /csv) | production.reports.quality[.print/.csv] | Admin |
| GET | /production/reports/fulfilment (+ /print, /csv) | production.reports.fulfilment[.print/.csv] | Admin |

No delete routes. CSV uses `streamDownload` + `fputcsv` with cells starting `= + - @` escaped. Charts: Chart.js from CDN; no new composer packages.

---

## 9. Permissions

| Area | Admin | Production Staff | Customer | Supplier |
|---|---|---|---|---|
| Grades master | full | none | none | none |
| Create, edit, finalize a grading | yes | yes | no | no |
| Grading list | yes | yes | no | no |
| Reopen a grading | yes | no | no | no |
| Complete a batch | yes | no | no | no |
| Costs (grade unit cost) | yes | no | no | no |
| Re-grade stock | yes | no | no | no |
| Required grade on SO line | yes | no | view only on own order | no |
| Reports, dashboard card | yes | no | no | no |

---

## 10. Reports (Phase D)

1. **Grading Report:** filters batch / fruit / date range. kg and % by grade per batch, totals per grade, **total reject %** = reject kg ÷ graded kg. Print, CSV, stacked-bar chart by batch.
2. **Quality analysis:** **top-grade %** (Grade A %) compared by **dryer**, **cut shape** and **cutter**. Batches have one grading but may use several dryers, shapes or cutters, so each batch's top-grade kg is shared out **in proportion** to the dried kg per dryer (`drying_runs.dried_qty_out`), cut kg per shape and per cutter (`cutting_logs.qty_out`). It is an estimate, flagged on the page, with the number of batches behind each bar. Groups with no graded data show "No data", never zero.
3. **Sales Order Fulfilment** (new): per order line, ordered vs produced vs outstanding, plus kg per grade produced for that line and the required grade if any. Print and CSV.

"Top grade" = the active sellable grade with the lowest `sort_order` (Q8).

---

## 11. Tests (`tests/Feature/`, run on `mico_inventory_test`)

- `GradingEntryTest`: sum above dried qty rejected and nothing saved; equal sum accepted; zero rows not stored; unique grade per grading.
- `GradingToleranceTest`: 1.9% gap finalizes without reason; 2.1% needs a reason; the tolerance reads from config; finalized grading cannot be edited; reopen needs Admin and a reason, and is blocked once completed.
- `GradingCompletionTest`: completion blocked without a finalized grading; one stock batch per sellable grade with `grade_id`; one `PRODUCTION_IN` per grade; **rejects add no stock**; `actual_finished_qty` = sellable sum; **cost split** (same cost per kg for all sellable grades, reject carries none); expiry as before; lineage on the lines.
- `GradingProgressTest`: SO progress with `required_grade_id` (only that grade counts) and without (all sellable); production order completes on qualifying qty; batch cap uses it; old ungraded completed batch behaviour.
- `RegradeTest`: `GRADE_OUT` / `GRADE_IN` pair, balances right, cost carried, cannot exceed on-hand, not to reject or inactive grade, Admin only, past ledger rows untouched, transfer does not merge different grades.
- `GradeMasterTest`: CRUD, one-of sellable/reject rule, deactivate blocked while referenced.
- `GradingAccessTest`: Customer and Supplier get 403 on every new route; Production Staff can grade but cannot reopen, complete, re-grade, open masters or reports.
- `GradingReportsTest`: report totals, empty states, CSV escaping.
- Existing tests that complete a batch (the production flow tests) are updated to grade first.

Nothing is committed. Full suite run after each phase.

---

## 12. Phases (each ends with test steps and a stop)

| Phase | Content |
|---|---|
| A | Migrations (grades, batch_gradings, batch_grading_lines, `grade_id` on stock_batches, `required_grade_id` on sales_order_items, ledger enum), models, GradeSeeder, Grades master (modal CRUD), navbar tab, access tests |
| B | Grading service and screen on the batch page, stepper change, completion rewrite (per-grade stock, cost split, progress rule), config tolerance, Grading list, tests |
| C | Stock grade column/filter (+ PDF filter), transfer fix, re-grade, Sales Order "Required grade", customer portal display, tests |
| D | Reports index, Grading, Quality, Fulfilment reports (print + CSV + Chart.js), dashboard card, `docs/deploy/grading.sql`, deploy notes update |

### Deployment (Phase D)
`docs/deploy/grading.sql`: the 3 ALTERs, the ledger enum change, the 2 new tables, grade seed rows (`INSERT … WHERE NOT EXISTS`, never overwriting edits) and `migrations` rows so a later `php artisan migrate` does not re-run them. It will state whether it is safe to run twice. Steps: back up → upload code → run SQL → set `GRADING_TOLERANCE_PERCENT` if not 2 → `optimize:clear` → `permission:cache-reset` → factory confirms grade definitions.
Rollout note: **batches still in drying on the server must be graded before they can be completed.**

---

## 13. Assumptions
- Grading is per batch, not per drying run. One grading per batch.
- Grades belong to the finished product; raw fruit has no grade.
- Rejects are recorded on the grading only (qty and %), not as stock or as an adjustment.
- Customers never choose a grade; only Admin sets a required grade, while the order is a draft.
- Percentages on the grading screen are of the dried quantity.
- No notifications.
- Out of scope: dispatch/invoicing by grade, grade-based pricing, packaging, per-grade barcode labels.

---

## 14. Decisions (answers received 2026-12-17)

1. Every grade is exactly one of sellable or reject. No third kind. **Yes.**
2. All fruit rejected: completion is **blocked** (not allowed with zero stock).
3. One finished-goods location for all grades of a batch. **Yes.**
4. Tolerance in `config/production.php` with `.env` override, no settings table. **Yes.**
5. Re-graded stock moves at its existing cost per kg. **Yes.**
6. Old ungraded stock can be re-graded into a grade. **Yes.**
7. A line that requires a grade counts only that grade for progress and the batch cap. **Yes.**
8. Grades are **A Perfect, B Slightly Damaged, C Heavy Damage.** "Top grade" stays the active sellable grade with the lowest sort order, which is Grade A.
9. Quality analysis shares each batch's result in proportion across the dryers, shapes and cutters it used. **Yes.**
10. Build the Fulfilment report fresh in Phase D. **Yes.**
11. Dashboard "Grade A share this week" = Grade A kg ÷ all graded kg including rejects, Monday–Sunday. **Yes.**
12. Grade codes are typed by the user; the three grades were supplied by the factory (seeded as `GRD-A`, `GRD-B`, `GRD-C`).
13. A sales order can combine several dryer batches and several grades: see section 4.5.

---

## 15. Phase B as built (differences and notes)
- Finalize **saves and finalizes in one request** (route above), so the figures on screen are exactly what is locked.
- `GradingService`: `save`, `finalize`, `reopen`, `driedQty`, `readiness`, `blocker`, `figures`, `allocateRawCostByWeight`. `BatchCompletionService` now builds one stock batch per saleable grade. `ProductionOrderService::qualifyingQty()` is the single place that decides what a batch contributes to an order line; `committed()` and `recalculate()` both use it.
- A new dryer load is refused while the grading is finalized (reopen first).
- The completion form only asks for the finished-goods location.
- **Not done yet (Phase C):** the customer portal's batch view still shows a completed batch's total saleable quantity; for a line that requires a grade it must show only that grade.
