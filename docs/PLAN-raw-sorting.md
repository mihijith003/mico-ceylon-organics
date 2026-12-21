# Mico — Raw Fruit Sorting During Issue: Plan

Fruit is sorted by ripeness as it is issued from stock to a batch: **ripe** is accepted, **unripe** stays in its original stock batch, **rotten / damaged** is written off.

**Status: approved 2026-12-21 with all recommendations in section 12. Phases A and B built; C–D not started.**

Rules (same as before): new migrations only (dated `2026_12_18_*`); never edit a migration that has already run; never run `migrate:fresh`, `migrate:reset` or `db:wipe`; no commits; ServicePro untouched.

**Grading is already built** (Phases A and B of `PLAN-grading.md`; its Phases C and D are not). So this change goes on top of it, and existing batches are treated as **"no sorting recorded"** (ripe = issued qty). Nothing needs to be reordered.

---

## 0. What the code does today

| Today | Effect on this plan |
|---|---|
| `RawIssueService::issue()` issues the **whole** `raw_qty_planned` in one step, FEFO only, one `PRODUCTION_OUT` row per stock batch, then moves the batch `planned → raw_issued`. Admin only | Replaced by multi-round sorting and issue. Staff may now issue (your brief), see section 8 |
| `production_batches.raw_qty_issued` is what cutting (`CuttingService::rawLeft`), drying, completion (`actual_yield_ratio = raw_qty_issued ÷ actual`), the production order hub and the batch list read | It keeps the meaning **ripe accepted qty**, so every one of those readers is already correct. No reader needs a new definition |
| `production_batch_raw_issues.qty` is read by the cost calculation (`GradingService::allocateRawCostByWeight`), batch cancellation and the batch page | `qty` stays and always equals `qty_ripe` (kept in step by the service and checked in tests) |
| Batch status enum: `planned, raw_issued, cutting, drying, completed, cancelled`. **No `raw_issuing`** | Added by an enum-alter migration (section 1.2) |
| `stock_transactions.transaction_type` enum has no `WASTE_OUT` | Added by migration. The enum is altered by **appending only missing values**, so it never removes `GRADE_OUT` / `GRADE_IN` (section 1.3) |
| Cancelling a batch in `raw_issued` returns the full issued qty as `ADJUSTMENT_IN` | Returns the **ripe** qty only; written-off fruit stays written off (Q7) |
| Stock without a GRN link has no supplier | The report groups it as "No supplier recorded" (opening-stock screen was never built) |
| There is no reports index, no report controller, no Chart.js | The sorting report is built in Phase D, together with whatever report plumbing exists by then (the grading plan builds the same plumbing; whichever phase runs first creates it) |

---

## 1. Database (new alter migrations)

### 1.1 ALTER `production_batch_raw_issues`
One row per **lot (stock batch) per round**. A round = all rows with the same `issue_round` for a batch.

| Column | Type | Notes |
|---|---|---|
| qty_picked | decimal(14,3) default 0 | taken out of the lot to be sorted |
| qty_ripe | decimal(14,3) default 0 | accepted. **`qty` always equals this** |
| qty_unripe_returned | decimal(14,3) default 0 | never leaves the lot |
| qty_rotten | decimal(14,3) default 0 | written off |
| qty_damaged | decimal(14,3) default 0 | written off |
| sorted_by_employee_id | FK employees, nullable | required for new rows; null on old rows = "no sorting recorded" |
| sorted_at | datetime null | server time |
| issue_round | smallint unsigned default 1 | 1, 2, 3 … within the batch |
| waste_reason | varchar(100) null | from the config list; required when rotten + damaged > 0 |
| notes | text null | |
| reversed_at | datetime null | set when an Admin reverses the round (section 4) |
| reversed_by | FK users, nullable | |
| reversal_reason | text null | |

Index (production_batch_id, issue_round).
**Constraint:** `qty_picked = qty_ripe + qty_unripe_returned + qty_rotten + qty_damaged`, as a MySQL `CHECK` (8.0.16+, the server is 8.4) and again in the service.
**Backfill** (inside the migration, only rows not yet backfilled): `qty_picked = qty_ripe = qty`, others 0, `issue_round = 1`, `sorted_at = created_at`, `sorted_by_employee_id` left null.

### 1.2 ALTER `production_batches`
| Column | Type | Notes |
|---|---|---|
| raw_qty_picked | decimal(14,3) default 0 | total picked in all active rounds |
| raw_qty_rejected | decimal(14,3) default 0 | total rotten + damaged |
| raw_qty_returned | decimal(14,3) default 0 | total unripe left in stock |
| raw_override_reason | text null | Admin allowed ripe above the requirement |
| raw_short_reason | text null | Admin closed the issue short |

`raw_qty_issued` is unchanged in name and now means **ripe accepted** (running total).
`status` enum becomes `planned, raw_issuing, raw_issued, cutting, drying, completed, cancelled` (`ALTER … MODIFY`, existing values keep their meaning).
**Backfill:** `raw_qty_picked = raw_qty_issued`, the others 0.

### 1.3 ALTER `stock_transactions`
`transaction_type` gets `WASTE_OUT`. Done by reading the current column definition and appending the value only if missing. The migration and the deploy SQL are both safe to run in either order relative to the grading SQL, and to run twice.

### 1.4 Config
`config/production.php` gets `waste_reasons` (Q1): `Rotten on arrival`, `Spoiled in storage`, `Damaged in transport`, `Pest damage`, `Other` (needs a note).

### 1.5 Relationships
```
ProductionBatch 1─* RawIssue (lot × round) *─1 StockBatch (original lot, never replaced)
RawIssue *─0..1 Employee (sorter)
StockBatch *─0..1 GRN → PO → Supplier   (supplier for the report)
```

---

## 2. Flow

### 2.1 A round
1. **Open Issue Raw** on a batch that is `planned` or `raw_issuing`. The screen lists the available lots of the batch's raw fruit: not exhausted, not expired, **earliest expiry first** (the FEFO suggestion is pre-selected in that order). The user may pick other lots; any lot that is not the FEFO choice shows a warning "not the oldest stock" (Q3).
2. Per chosen lot, the user enters **picked, ripe, unripe, rotten, damaged** and, when there is waste, a reason. The screen checks live that `picked = ripe + unripe + rotten + damaged`, and shows the lot balance. One lot can appear once per round. The sorter (active employee) is chosen; time is the server's.
3. **Confirm** runs in one `DB::transaction`: lock the batch and production order, lock every chosen lot (`lockForUpdate`, in id order), then check:
   - each lot is active, unexpired and has at least `picked` on hand (otherwise nothing is written);
   - `picked = ripe + unripe + rotten + damaged` (3 dp);
   - total ripe does not exceed the **remaining** requirement, unless an **Admin** gives an override reason (Staff are blocked).
4. For each lot: `qty_on_hand −= ripe + rotten + damaged`; **ripe** → `PRODUCTION_OUT` row; **rotten + damaged** → `WASTE_OUT` row (one row, with the reason in `notes` and the lot's unit cost). **Unripe stays in the lot untouched: same row, same expiry, same cost, same batch number, and no ledger row.** The `raw_issues` row records the whole picture. The daily fruit batch that grouped the lot is kept in step for what actually left stock.
5. Batch totals (`raw_qty_issued`, `raw_qty_picked`, `raw_qty_rejected`, `raw_qty_returned`) are **recalculated** from the active (non-reversed) rows, never incremented.
6. The production order moves `planned → in_progress` on the first round. The batch moves `planned → raw_issuing` on the first round.

### 2.2 Finishing the issue
Rounds repeat until total ripe accepted reaches the requirement (`raw_qty_planned` = planned × ratio, now applied to **ripe** fruit only).
- When ripe ≥ requirement (within 0.0005) the batch moves to **`raw_issued`** automatically.
- **Admin can close short** with a reason when at least some ripe was accepted: the batch moves to `raw_issued` with the smaller ripe quantity (`raw_short_reason` saved). The planned quantity is not changed; yields are computed on what was actually accepted.
- Progress is shown on the batch page: **required / ripe accepted / remaining**, plus unripe returned and rejected so far.

### 2.3 Cutting
`qty_in` total may not exceed **ripe accepted** (`raw_qty_issued`). `CuttingService::rawLeft()` already reads that column, so the rule is satisfied by definition. Cutting can start only from `raw_issued`, as today, so it cannot start while rounds are still open.

### 2.4 Correcting a round (Admin, with a reason)
Only before any cutting log exists on the batch. The whole round is reversed:
- opposite ledger rows are written: ripe and written-off fruit go back into the lot with `ADJUSTMENT_IN` ("Reversal of round n"). **No old ledger row or `raw_issues` row is edited or deleted**; the round's rows are marked `reversed_at / reversed_by / reversal_reason` and ignored by all totals;
- batch totals are recalculated; the batch goes back to `raw_issuing` (or `planned` if no active round is left);
- the user then enters the corrected round as a new round.

### 2.5 Cancelling a batch
Allowed in `planned`, `raw_issuing`, `raw_issued` (before cutting). The **ripe** qty of each active round goes back to its original lot as `ADJUSTMENT_IN` (as today). Unripe never left; written-off fruit stays written off (Q7).

### 2.6 Status transitions (batch)
| From | To | When |
|---|---|---|
| planned | raw_issuing | first round confirmed (target not yet met) |
| planned, raw_issuing | raw_issued | ripe reaches the requirement, or Admin closes short |
| raw_issued | raw_issuing | Admin reverses a round and ripe falls below the requirement |
| raw_issuing | planned | Admin reverses the last active round |
| planned, raw_issuing, raw_issued | cancelled | with a reason; no cutting yet |
| raw_issued | cutting | first cutting log (as today) |

All later transitions are unchanged. Statuses used in lists, stats, open-batch checks and the "cannot cancel the production order once raw has been issued" check include `raw_issuing`. Customers still see "Scheduled" for `raw_issuing`.

---

## 3. Cost chain and yields

### 3.1 Cost (one method)
New `BatchCostService::batchCost(ProductionBatch): array` is the **only** place that defines the policy:
```
ripe_cost         = Σ (qty_ripe × unit_cost)                 over active rows
sorting_loss_cost = Σ ((qty_rotten + qty_damaged) × unit_cost)  over active rows
total_cost        = ripe_cost + sorting_loss_cost
```
Unripe returned costs the batch nothing. Reversed rounds are excluded. To change the policy later (for example, charge the loss to a waste account instead), only this method changes.
`GradingService::allocateRawCostByWeight()` takes `total_cost` from it and splits it across the saleable grade quantities by weight exactly as now, so **the loss is absorbed by the saleable stock**. Where cost is shown (Admin only), the **sorting loss is its own line**:

> Ripe fruit cost Rs. A + Sorting loss Rs. B = Total batch cost Rs. C → ÷ saleable kg = Rs. per kg

### 3.2 Yields
| Yield | Formula | Stored |
|---|---|---|
| **Ripe-to-finished** | ripe accepted ÷ saleable finished qty | `actual_yield_ratio` (existing column, same formula as today because `raw_qty_issued` is now ripe). **The 15:1 standard is compared against this one**, shown as "standard 15 : 1, actual x : 1" |
| **Overall** | all picked ÷ saleable finished qty | computed from `raw_qty_picked` when shown (no column) |

For old batches picked = ripe, so both yields are equal.

---

## 4. Interaction with grading

Grading tables and rules are **not changed**: grades, draft/finalize/reopen, tolerance, per-grade stock batches, `qualifyingQty` and order progress stay as they are. The only link is the cost that grading splits and the yield shown on completion.

| Grading item | Touched? | Change |
|---|---|---|
| `app/Services/GradingService.php` | **yes** | `allocateRawCostByWeight()` takes the batch total from `BatchCostService` (ripe cost **plus** sorting loss) instead of summing `qty × unit_cost`. Signature and return value unchanged |
| `app/Services/BatchCompletionService.php` | **yes** | writes the overall yield into the activity log; `actual_yield_ratio` is already ripe-to-finished. No change to completion rules |
| `resources/views/production/batches/_completion.blade.php` | **yes** | the cost line becomes the three-line chain above (Admin only) and shows both yields against the standard |
| `app/Http/Controllers/ProductionBatchController.php` | **yes** | passes the cost breakdown to the views |
| `resources/views/production/batches/_grading.blade.php` | no | |
| `app/Services/ProductionOrderService.php` | **yes (small)** | add `raw_issuing` to the open-batch status list |
| `tests/Feature/GradingTestCase.php` | **yes** | its hand-made raw issue row also sets the new sorting columns, so the fixtures match the new data model |
| `tests/Feature/GradingCompletionTest.php` | **yes** | the cost tests gain a case with sorting loss (unit cost rises); existing cases keep their numbers because they have no loss |
| `database/migrations/2026_12_17_*`, grading tables, `GradeSeeder`, grading routes/controllers/views, `docs/PLAN-grading.md` rules | no | `PLAN-grading.md` gets a one-line pointer to this document |
| Grading's pending Phase D (reports, dashboard, `grading.sql`) | affected later | its deploy SQL appends ledger enum values the same safe way, and the order of the two deploy SQL files then does not matter |

Effect on numbers: **a batch with no waste costs exactly what it does today.** With waste, the cost per kg of every saleable grade rises by `sorting loss ÷ saleable kg`, the same for all grades (weight-based, as decided for grading).

---

## 5. Existing data

| Data | Handling |
|---|---|
| Batches already issued (`raw_issued`, `cutting`, `drying`, `completed`) | Backfilled: `qty_picked = qty_ripe = qty`, no waste, round 1. Shown as **"No sorting recorded"** (sorter empty). Costs and yields unchanged |
| Batches still `planned` | Use the new multi-round flow |
| Existing ledger rows | Untouched |
| Stock of unripe / waste before this | None existed |

---

## 6. Screens

- **Issue Raw** (batch page, Staff and Admin): a modal/panel per round as in 2.1, FEFO suggestion, non-FEFO warning, live check of `picked = sum`, a progress bar *required / ripe accepted / remaining* with unripe returned and rejected so far. Replaces the single "Issue Raw Fruit" button.
- **Rounds summary** (read-only) on the batch page: round, lot, picked, ripe, unripe, rotten, damaged, reason, sorter, time; reversed rounds shown struck through with the reason. Admin sees unit cost and a **Reverse round** button (reason prompt) until cutting starts.
- **Sorting results** on the batch page, the batch list and the production order page: ripe %, unripe returned, rotten + damaged (kg and %).
- **Stock screens:** `WASTE_OUT` appears in the ledger with its reason and cost and in the movement-type filter. A lot's page shows its current balance and its full history (GRN in, each round's ripe out / waste out, returns).
- **Report "Raw Fruit Sorting & Waste"** (Admin, Phase D) by supplier, fruit, stock batch and date range: picked, ripe %, unripe %, rotten/damaged %, value written off; **supplier rejection-rate summary** (rotten + damaged ÷ picked). Print, CSV, Chart.js.
- **Dashboard:** "Raw fruit written off this week" (kg and Rs.), real data only.

---

## 7. Routes

`Staff = role:Admin|Production Staff`, `Admin = role:Admin`. Customer and Supplier have no access (middleware on every group).

| Verb | URI | Name | Role |
|---|---|---|---|
| GET | /production/batches/{batch}/raw-lots | production.batches.raw-lots | Staff (JSON: lots, FEFO order, balances) |
| POST | /production/batches/{batch}/issue-raw | production.batches.issue-raw (existing name, now a round) | Staff |
| POST | /production/batches/{batch}/issue-raw/close-short | production.batches.raw.close-short | Admin |
| POST | /production/batches/{batch}/issue-raw/{round}/reverse | production.batches.raw.reverse | Admin |
| POST | /production/batches/{batch}/cancel | production.batches.cancel (existing) | Admin |
| GET | /production/reports/sorting (+ /print, /csv) | production.reports.sorting[.print/.csv] | Admin |

---

## 8. Permissions

| Action | Admin | Production Staff | Customer | Supplier |
|---|---|---|---|---|
| Sort and issue a round | yes | **yes (new)** | no | no |
| Ripe above the requirement (override reason) | yes | no | no | no |
| Close the issue short | yes | no | no | no |
| Reverse a round | yes | no | no | no |
| Cancel a batch | yes | no | no | no |
| See costs, loss value, supplier report | yes | no | no | no |

This changes the earlier rule that raw issue is Admin only; it follows your brief ("Admin and Production Staff can sort and issue").

---

## 9. Tests (`tests/Feature/`)

- `RawSortingRoundTest`: unripe stays in the original stock batch with unchanged balance, expiry, cost and batch number, and has no ledger row; ripe → `PRODUCTION_OUT` and rotten/damaged → `WASTE_OUT` deduct exactly; `picked = sum` enforced (also by the DB `CHECK`); a waste reason is required when there is waste; duplicate lot in a round is refused; non-FEFO lot allowed with a warning; expired lot refused.
- `RawSortingProgressTest`: several rounds reach the target and the batch moves `planned → raw_issuing → raw_issued`; ripe above the remaining requirement is blocked for Staff and for Admin without a reason, allowed with one; Admin closes short; production order starts on the first round; cancelling returns only the ripe qty.
- `RawSortingConcurrencyTest`: cannot pick more than a lot's balance, including two rounds that together exceed it (the second is refused and writes nothing).
- `RawSortingCuttingTest`: the cutting cap uses ripe accepted qty, not picked.
- `RawSortingCostTest`: cost chain (ripe + sorting loss = total), loss as a separate line, grading split rises by loss ÷ saleable kg, both yields, a no-waste batch is unchanged.
- `RawSortingCorrectionTest`: reversal writes opposite ledger rows, leaves old rows intact, is Admin only, needs a reason, is blocked once cutting starts, totals and status recalculate.
- `RawSortingBackfillTest`: old rows read as ripe = picked = qty and show "No sorting recorded".
- `RawSortingReportTest` (Phase D): totals by supplier, fruit, lot and date, value written off, empty states, CSV escaping.
- `RawSortingAccessTest`: 403 for Customer and Supplier on every new route; Staff can issue but not override, close short, reverse or cancel.
- Existing tests that issue raw fruit (`ProductionOrderTest`, `CuttingLogTest`, `DryingTest`, `CustomerOrderAccessTest`, the grading tests) are updated so their fixtures carry the new columns; their assertions about cutting, drying and costs keep the same numbers.

Nothing is committed. Full suite after each phase.

---

## 10. Phases (each ends with test steps and a stop)

| Phase | Content |
|---|---|
| A | Migrations (raw_issues columns + backfill + `CHECK`, batch columns + backfill + `raw_issuing`, `WASTE_OUT`), config, models, status labels and transition map, `raw_issuing` added to the existing status lists, backfill tests |
| B | Multi-round Issue Raw: lots endpoint, round service (ripe / unripe / waste, `WASTE_OUT`, daily-batch sync), override, close short, cancel change, Issue Raw UI and rounds summary, sorting results on batch page / list / order page, tests |
| C | Cutting cap tests, `BatchCostService` and the grading cost link, both yields, sorting-loss line on completion, round reversal, stock screens (`WASTE_OUT`, lot history), tests |
| D | Report, dashboard card, `docs/deploy/raw-sorting.sql` (idempotent, appends the ledger enum value safely, adds the migration rows, says whether it can run twice), deploy notes |

Phase B already writes `WASTE_OUT` rows, because stock cannot be deducted correctly without them; Phase C adds how they are displayed.

### Deployment (Phase D)
`docs/deploy/raw-sorting.sql`: the two ALTERs, the `CHECK`, the backfill, the enum changes, and `migrations` rows. Before running: **back up**, and make sure no batch is being issued at that moment. After: `optimize:clear`, `config:clear`. Together with `grading.sql` the two files can run in either order.

---

## 11. Assumptions
- Sorting is recorded per lot and round, not per piece. An unripe lot left in stock can be picked again in a later round, so its unripe quantity can be counted again in the report; the report states this.
- The sorter must be an active employee; the time is the server's.
- A lot can be used once per round; several rounds may use the same lot.
- Written-off fruit is valued at the lot's unit cost at the moment of the round.
- Unripe fruit keeps its lot's expiry date; it is not re-dated.
- Out of scope: returning written-off fruit to a supplier, supplier credit notes, ripeness grades beyond ripe/unripe.

---

## 12. Questions (recommendation first)

1. **Waste reasons.** A fixed list in `config/production.php` (Rotten on arrival, Spoiled in storage, Damaged in transport, Pest damage, Other + note) chosen once per lot that has waste, or a Waste Reasons master screen? Recommended: config list (no new table); say so if you want the screen.
2. **Staff permissions.** Staff may sort and issue (as you wrote). Override, close short, reverse and cancel stay Admin only. Confirm?
3. **Not the oldest stock.** Warn and allow (recommended), or also require a reason when the chosen lot is not the FEFO one?
4. **Expired lots.** Never issuable, as today (recommended)?
5. **Sorting time.** The server's time (recommended), or editable by the user?
6. **Closing short.** Allowed with any ripe quantity above zero (recommended), and the planned quantity is left as it is?
7. **Cancelling after waste.** The ripe qty goes back to stock; fruit already written off stays written off, as a loss (recommended)?
8. **Old batches** show "No sorting recorded" and use ripe = issued qty, as you specified. OK to leave them like that rather than entering history?

---

## 13. Phase A as built (notes)
- Migrations `2026_12_18_000001` to `000003`, applied to the dev database. The backfill ran on the 9 existing raw-issue rows and 4 batches: picked = ripe = issued, no sorter (reads as "no sorting recorded"), round 1.
- The `raw_issues` composite index is named `idx_raw_issues_batch_round` (the generated name was too long for MySQL).
- The current one-step issue still works until Phase B replaces it; it now writes `qty_picked` / `qty_ripe` and the batch's `raw_qty_picked` so its rows are consistent with the new columns.
- `raw_issuing` is already in the open-batch lists, the batch list stats, the order page, the stepper (step 1) and the cancel button. Customers see "Scheduled".
- Test fixtures that insert raw issues by hand (`DryingTest`, `GradingTestCase`, `CuttingLogTest`, `CustomerOrderAccessTest`) now set the new columns.

## 14. Phase B as built (notes)

- `RawIssueService` is round-based: `lots()`, `progress()`, `issueRound()`, `closeShort()`, `cancel()`. The old one-step `issue()`/`preview()` are gone.
- A round writes one `production_batch_raw_issues` row per lot (`qty` = ripe), a PRODUCTION_OUT for ripe and a WASTE_OUT for rotten + damaged. Unripe fruit never touches the ledger or the lot.
- Status: planned → raw_issuing → raw_issued (when ripe reaches the requirement, or Admin closes short). Production order moves to in_progress on the first round.
- Staff may issue rounds; override (ripe above remaining, with reason), close short and cancel stay Admin. Unit cost is shown to Admin only.
- Routes: `POST production/batches/{batch}/issue-raw`, `GET .../raw-lots`, `POST .../issue-raw/close-short`.
- No migration in Phase B. Tests: 14 new in `ProductionOrderTest`; full suite 207 passing.
