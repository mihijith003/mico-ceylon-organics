<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreProductionOrderRequest;
use App\Http\Requests\UpdateProductionOrderRequest;
use App\Models\Customer;
use App\Models\DailyFruitBatch;
use App\Models\Item;
use App\Models\ProductionOrder;
use App\Models\StockBatch;
use App\Models\StockTransaction;
use App\Models\StorageLocation;
use App\Services\CodeGenerator;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Spatie\Activitylog\Models\Activity;

class ProductionOrderController extends Controller
{
    public function __construct()
    {
        $this->middleware(['auth', 'role:Admin']);
    }

    public function index()
    {
        $completed = ProductionOrder::where('status', 'completed')->where('total_gross_fruit_qty', '>', 0);
        $avgYield  = (float) $completed->selectRaw('COALESCE(AVG((total_flesh_qty / total_gross_fruit_qty) * 100), 0) as y')->value('y');

        $stats = [
            'total'           => ProductionOrder::count(),
            'dehydrated'      => ProductionOrder::where('process_type', 'dehydrated')->count(),
            'bottled'         => ProductionOrder::where('process_type', 'bottled')->count(),
            'avg_flesh_yield' => round($avgYield, 1),
        ];

        return view('production_orders.index', compact('stats'));
    }

    public function getData(Request $request)
    {
        $query = ProductionOrder::with(['finishedItem', 'finishedUom']);
        $totalData = ProductionOrder::count();

        if ($request->filled('search.value')) {
            $search = $request->input('search.value');
            $query->where(function ($q) use ($search) {
                $q->where('production_number', 'LIKE', "%{$search}%")
                  ->orWhere('order_reference', 'LIKE', "%{$search}%")
                  ->orWhereHas('finishedItem', fn($i) => $i->where('name', 'LIKE', "%{$search}%"));
            });
        }
        if ($request->filled('process_type')) {
            $query->where('process_type', $request->process_type);
        }
        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        $totalFiltered = $query->count();
        $start  = (int) $request->input('start', 0);
        $length = (int) $request->input('length', 10);
        $orders = $query->latest('id')->offset($start)->limit($length)->get();

        $data = [];
        $i = $start + 1;
        foreach ($orders as $o) {
            $actions = '<div class="btn-group btn-group-sm">'
                . '<a href="' . route('production-orders.show', $o->id) . '" class="btn btn-outline-info btn-sm" title="View"><i class="fas fa-eye"></i></a>';
            if ($o->isEditable()) {
                $actions .= '<a href="' . route('production-orders.edit', $o->id) . '" class="btn btn-outline-primary btn-sm" title="Edit"><i class="fas fa-edit"></i></a>'
                    . '<button class="btn btn-outline-success btn-sm btn-complete-prd" data-id="' . $o->id . '" data-number="' . e($o->production_number) . '" title="Complete"><i class="fas fa-check"></i></button>'
                    . '<button class="btn btn-outline-danger btn-sm btn-cancel-prd" data-id="' . $o->id . '" data-number="' . e($o->production_number) . '" title="Cancel"><i class="fas fa-times"></i></button>';
            }
            $actions .= '</div>';

            $data[] = [
                'id'                    => $i++,
                'production_number'     => '<span class="badge badge-light border font-weight-bold">' . e($o->production_number) . '</span>',
                'production_date'       => $o->production_date->format('Y-m-d'),
                'order_reference'       => e($o->order_reference ?? '—'),
                'process_type'          => $o->process_badge,
                'finished_item'         => e($o->finishedItem->name ?? '—') . ' <small class="text-muted">(' . number_format((float)$o->finished_qty_produced, 2) . ' ' . e($o->finishedUom->code ?? '') . ')</small>',
                'total_gross_fruit_qty' => number_format((float) $o->total_gross_fruit_qty, 3),
                'total_rotten_qty'      => number_format((float) $o->total_rotten_qty, 3),
                'total_flesh_qty'       => number_format((float) $o->total_flesh_qty, 3),
                'total_peel_qty'        => number_format((float) $o->total_peel_qty, 3),
                'total_production_cost' => 'Rs. ' . number_format((float) $o->total_production_cost, 2),
                'finished_unit_cost'    => 'Rs. ' . number_format((float) $o->finished_unit_cost, 4),
                'status'                => $o->status_badge,
                'actions'               => $actions,
            ];
        }

        return response()->json([
            'draw'            => (int) $request->input('draw'),
            'recordsTotal'    => $totalData,
            'recordsFiltered' => $totalFiltered,
            'data'            => $data,
        ]);
    }

    public function create()
    {
        return view('production_orders.create', $this->formData());
    }

    public function store(StoreProductionOrderRequest $request)
    {
        try {
            $order = DB::transaction(function () use ($request) {
                $finishedItem = Item::findOrFail($request->finished_item_id);
                $calc = $this->calculate($request);

                $order = ProductionOrder::create(array_merge([
                    'production_number'          => CodeGenerator::next('PRD', 4),
                    'order_reference'            => $request->order_reference,
                    'customer_id'                => $request->customer_id,
                    'process_type'               => $request->process_type,
                    'production_date'            => $request->production_date,
                    'finished_item_id'           => $finishedItem->id,
                    'finished_uom_id'            => $finishedItem->uom_id,
                    'target_storage_location_id' => $request->target_storage_location_id,
                    'finished_qty_produced'      => round((float) $request->finished_qty_produced, 3),
                    'status'                     => 'draft',
                    'notes'                      => $request->notes,
                    'created_by'                 => auth()->id(),
                ], $calc['header']));

                foreach ($calc['fruit_lines'] as $line) {
                    $order->fruitConsumptions()->create($line);
                }
                foreach ($calc['packaging_lines'] as $line) {
                    $order->packagingConsumptions()->create($line);
                }

                if ($request->input('action') === 'complete') {
                    $this->completeOrder($order->id);
                }

                return $order;
            });
        } catch (RuntimeException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        $order->refresh();
        $msg = $order->status === 'completed'
            ? "Production order {$order->production_number} completed and finished stock added."
            : "Production order {$order->production_number} saved as draft.";

        return redirect()->route('production-orders.show', $order->id)->with('success', $msg);
    }

    public function show($id)
    {
        $order = ProductionOrder::with([
            'customer', 'finishedItem', 'finishedUom', 'targetStorageLocation',
            'finishedStockBatch', 'creator',
            'fruitConsumptions.dailyFruitBatch.item', 'fruitConsumptions.dailyFruitBatch.uom',
            'packagingConsumptions.item', 'packagingConsumptions.stockBatch', 'packagingConsumptions.uom',
        ])->findOrFail($id);

        $activities = Activity::with('causer')
            ->where('subject_type', ProductionOrder::class)
            ->where('subject_id', $order->id)
            ->latest('id')->limit(15)->get();

        return view('production_orders.show', compact('order', 'activities'));
    }

    public function edit($id)
    {
        $order = ProductionOrder::with(['fruitConsumptions', 'packagingConsumptions'])->findOrFail($id);

        if (! $order->isEditable()) {
            return redirect()->route('production-orders.show', $order->id)
                ->with('error', "Only draft production orders can be edited. {$order->production_number} is {$order->status}.");
        }

        return view('production_orders.edit', array_merge($this->formData(), ['order' => $order]));
    }

    public function update(UpdateProductionOrderRequest $request, $id)
    {
        try {
            $order = DB::transaction(function () use ($request, $id) {
                $order = ProductionOrder::lockForUpdate()->findOrFail($id);

                if (! $order->isEditable()) {
                    throw new RuntimeException("Only draft production orders can be edited. {$order->production_number} is {$order->status}.");
                }

                $finishedItem = Item::findOrFail($request->finished_item_id);
                $calc = $this->calculate($request);

                $order->update(array_merge([
                    'order_reference'            => $request->order_reference,
                    'customer_id'                => $request->customer_id,
                    'process_type'               => $request->process_type,
                    'production_date'            => $request->production_date,
                    'finished_item_id'           => $finishedItem->id,
                    'finished_uom_id'            => $finishedItem->uom_id,
                    'target_storage_location_id' => $request->target_storage_location_id,
                    'finished_qty_produced'      => round((float) $request->finished_qty_produced, 3),
                    'notes'                      => $request->notes,
                ], $calc['header']));

                $order->fruitConsumptions()->delete();
                $order->packagingConsumptions()->delete();
                foreach ($calc['fruit_lines'] as $line) {
                    $order->fruitConsumptions()->create($line);
                }
                foreach ($calc['packaging_lines'] as $line) {
                    $order->packagingConsumptions()->create($line);
                }

                if ($request->input('action') === 'complete') {
                    $this->completeOrder($order->id);
                }

                return $order;
            });
        } catch (RuntimeException $e) {
            $order = ProductionOrder::findOrFail($id);
            return $order->isEditable()
                ? back()->withInput()->with('error', $e->getMessage())
                : redirect()->route('production-orders.show', $order->id)->with('error', $e->getMessage());
        }

        $order->refresh();
        $msg = $order->status === 'completed'
            ? "Production order {$order->production_number} completed and finished stock added."
            : "Production order {$order->production_number} updated.";

        return redirect()->route('production-orders.show', $order->id)->with('success', $msg);
    }

    public function complete(Request $request, $id)
    {
        $error = null;
        try {
            DB::transaction(fn() => $this->completeOrder($id));
        } catch (RuntimeException $e) {
            $error = $e->getMessage();
        }

        if ($request->expectsJson()) {
            return response()->json(['success' => $error === null, 'message' => $error ?? 'Production order completed and stock updated.'], $error ? 422 : 200);
        }

        return redirect()->route('production-orders.show', $id)->with($error ? 'error' : 'success', $error ?? 'Production order completed and stock updated.');
    }

    public function cancel(Request $request, $id)
    {
        $error = null;
        DB::transaction(function () use ($id, &$error) {
            $order = ProductionOrder::lockForUpdate()->findOrFail($id);
            if (! $order->canBeCancelled()) {
                $error = "Only draft production orders can be cancelled. {$order->production_number} is {$order->status}.";
                return;
            }
            $order->update(['status' => 'cancelled']);
        });

        if ($request->expectsJson()) {
            return response()->json(['success' => $error === null, 'message' => $error ?? 'Production order cancelled.'], $error ? 422 : 200);
        }

        return redirect()->route('production-orders.show', $id)->with($error ? 'error' : 'success', $error ?? 'Production order cancelled.');
    }

    // ── helpers ─────────────────────────────────────────────────────────────

    private function formData(): array
    {
        return [
            'openBatches' => DailyFruitBatch::with(['item', 'uom'])
                ->where('qty_remaining', '>', 0)
                ->orderBy('intake_date')
                ->get(),
            'finishedItems' => Item::with('uom')
                ->where('item_type', 'finished_product')
                ->where('status', true)
                ->orderBy('name')
                ->get(),
            'packagingBatches' => StockBatch::with(['item.uom', 'storageLocation'])
                ->where('status', 'active')
                ->where('qty_on_hand', '>', 0)
                ->whereHas('item', fn($q) => $q->where('item_type', 'packaging')->where('status', true))
                ->orderBy('id')
                ->get(),
            'customers' => Customer::where('status', true)->orderBy('name')->get(['id', 'name']),
            'locations' => StorageLocation::where('status', true)->orderBy('name')->get(['id', 'name']),
        ];
    }

    private function calculate(Request $request): array
    {
        $fruitLines = [];
        $totGross = $totRotten = $totRipe = $totPeel = $totFlesh = $totSeed = $totRawCost = 0.0;

        foreach ($request->input('fruit_lines', []) as $row) {
            $batch  = DailyFruitBatch::findOrFail($row['daily_fruit_batch_id']);
            $gross  = round((float) $row['gross_picked_qty'], 3);
            $rotten = round((float) ($row['rotten_qty'] ?? 0), 3);
            $ripe   = round($gross - $rotten, 3);
            $peel   = round((float) ($row['peel_qty'] ?? 0), 3);
            $flesh  = round((float) $row['flesh_qty'], 3);
            $seed   = round($ripe - $peel - $flesh, 3);

            $unitCost     = (float) $batch->weighted_unit_cost;
            $rawCost      = round($gross * $unitCost, 2);
            $effFleshCost = $flesh > 0 ? round($rawCost / $flesh, 4) : 0;

            $totGross   += $gross;
            $totRotten  += $rotten;
            $totRipe    += $ripe;
            $totPeel    += $peel;
            $totFlesh   += $flesh;
            $totSeed    += $seed;
            $totRawCost += $rawCost;

            $fruitLines[] = [
                'daily_fruit_batch_id'        => $batch->id,
                'gross_picked_qty'            => $gross,
                'rotten_qty'                  => $rotten,
                'ripe_qty'                    => $ripe,
                'peel_qty'                    => $peel,
                'flesh_qty'                   => $flesh,
                'seed_waste_qty'              => $seed,
                'batch_unit_cost'             => $unitCost,
                'consumed_raw_cost'           => $rawCost,
                'effective_flesh_cost_per_kg' => $effFleshCost,
                'remarks'                     => $row['remarks'] ?? null,
            ];
        }

        $pkgLines = [];
        $totPkgCost = 0.0;
        foreach ($request->input('packaging_lines', []) as $row) {
            $sb       = StockBatch::findOrFail($row['stock_batch_id']);
            $qtyUsed  = round((float) $row['qty_used'], 3);
            $unitCost = (float) $sb->unit_cost;
            $lineCost = round($qtyUsed * $unitCost, 2);
            $totPkgCost += $lineCost;

            $pkgLines[] = [
                'item_id'        => $sb->item_id,
                'stock_batch_id' => $sb->id,
                'uom_id'         => $sb->uom_id,
                'qty_used'       => $qtyUsed,
                'unit_cost'      => $unitCost,
                'total_cost'     => $lineCost,
            ];
        }

        $labor   = round((float) ($request->input('labor_cost') ?? 0), 2);
        $utility = round((float) ($request->input('utility_energy_cost') ?? 0), 2);
        $other   = round((float) ($request->input('other_overhead_cost') ?? 0), 2);
        $totRawCost = round($totRawCost, 2);
        $totPkgCost = round($totPkgCost, 2);
        $totCost    = round($totRawCost + $totPkgCost + $labor + $utility + $other, 2);

        $totFlesh    = round($totFlesh, 3);
        $finishedQty = round((float) $request->input('finished_qty_produced'), 3);

        return [
            'fruit_lines'     => $fruitLines,
            'packaging_lines' => $pkgLines,
            'header' => [
                'total_gross_fruit_qty'     => round($totGross, 3),
                'total_rotten_qty'          => round($totRotten, 3),
                'total_ripe_qty'            => round($totRipe, 3),
                'total_peel_qty'            => round($totPeel, 3),
                'total_flesh_qty'           => $totFlesh,
                'total_seed_waste_qty'      => round($totSeed, 3),
                'raw_fruit_cost'            => $totRawCost,
                'packaging_cost'            => $totPkgCost,
                'labor_cost'                => $labor,
                'utility_energy_cost'       => $utility,
                'other_overhead_cost'       => $other,
                'total_production_cost'     => $totCost,
                'effective_flesh_unit_cost' => $totFlesh > 0 ? round($totRawCost / $totFlesh, 4) : 0,
                'finished_unit_cost'        => $finishedQty > 0 ? round($totCost / $finishedQty, 4) : 0,
            ],
        ];
    }

    /**
     * Atomic completion. MUST be called inside a DB transaction.
     */
    private function completeOrder($id): ProductionOrder
    {
        $order = ProductionOrder::lockForUpdate()->findOrFail($id);

        if (! $order->canBeCompleted()) {
            throw new RuntimeException($order->isEditable()
                ? 'A production order needs at least one fruit consumption line before completion.'
                : "Production order {$order->production_number} is already {$order->status}.");
        }

        $fruitConsumptions = $order->fruitConsumptions()->get();
        $rawFruitCost = 0.0;
        $totalFlesh   = 0.0;

        foreach ($fruitConsumptions as $fc) {
            $fb    = DailyFruitBatch::lockForUpdate()->findOrFail($fc->daily_fruit_batch_id);
            $gross = round((float) $fc->gross_picked_qty, 3);

            if ($gross <= 0 || (float) $fc->rotten_qty < 0 || (float) $fc->peel_qty < 0 || (float) $fc->flesh_qty <= 0) {
                throw new RuntimeException('Invalid sorting/yield quantities.');
            }
            if ((float) $fc->rotten_qty >= $gross) {
                throw new RuntimeException("Rotten quantity must be less than gross picked for {$fb->batch_code}.");
            }
            $ripe = round($gross - (float) $fc->rotten_qty, 3);
            if (round((float) $fc->peel_qty + (float) $fc->flesh_qty, 3) > $ripe) {
                throw new RuntimeException("Peel + Flesh exceeds Ripe quantity for {$fb->batch_code}.");
            }
            if ($gross > round((float) $fb->qty_remaining, 3)) {
                throw new RuntimeException("Insufficient remaining fruit in {$fb->batch_code} (remaining: {$fb->qty_remaining}).");
            }

            $newRemaining = round((float) $fb->qty_remaining - $gross, 3);
            $fb->update([
                'qty_remaining' => $newRemaining,
                'status'        => $newRemaining <= 0 ? 'exhausted' : 'in_processing',
            ]);

            // Deduct FIFO across underlying StockBatch rows in DailyFruitBatchSource.
            $toDeduct = $gross;
            $firstBatchId = null;
            $sources = $fb->sources()->orderBy('id')->get();
            foreach ($sources as $src) {
                if ($toDeduct <= 0) {
                    break;
                }
                $sb = StockBatch::lockForUpdate()->find($src->stock_batch_id);
                if (! $sb || (float) $sb->qty_on_hand <= 0) {
                    continue;
                }
                $take = min($toDeduct, round((float) $sb->qty_on_hand, 3));
                $sbNew = round((float) $sb->qty_on_hand - $take, 3);
                $sb->update([
                    'qty_on_hand' => $sbNew,
                    'status'      => $sbNew <= 0 ? 'exhausted' : 'active',
                ]);
                if ($firstBatchId === null) {
                    $firstBatchId = $sb->id;
                }

                StockTransaction::create([
                    'item_id'             => $sb->item_id,
                    'stock_batch_id'      => $sb->id,
                    'storage_location_id' => $sb->storage_location_id,
                    'transaction_type'    => 'PRODUCTION_OUT',
                    'reference_type'      => 'PRODUCTION',
                    'reference_id'        => $order->id,
                    'reference_number'    => $order->production_number,
                    'qty_in'              => 0,
                    'qty_out'             => $take,
                    'balance_qty_after'   => $sb->qty_on_hand,
                    'unit_cost'           => $sb->unit_cost,
                    'notes'               => "Picked from {$fb->batch_code} (Rotten: {$fc->rotten_qty}, Peel: {$fc->peel_qty}, Flesh: {$fc->flesh_qty})",
                    'created_by'          => auth()->id(),
                ]);

                $toDeduct = round($toDeduct - $take, 3);
            }

            if ($toDeduct > 0) {
                throw new RuntimeException("Underlying raw stock batches for {$fb->batch_code} do not have enough quantity on hand.");
            }

            $seedWaste    = round($ripe - (float) $fc->peel_qty - (float) $fc->flesh_qty, 3);
            $unitCost     = (float) $fb->weighted_unit_cost;
            $lineRawCost  = round($gross * $unitCost, 2);
            $effFleshCost = round($lineRawCost / (float) $fc->flesh_qty, 4);

            $fc->update([
                'stock_batch_id'              => $firstBatchId,
                'ripe_qty'                    => $ripe,
                'seed_waste_qty'              => $seedWaste,
                'batch_unit_cost'             => $unitCost,
                'consumed_raw_cost'           => $lineRawCost,
                'effective_flesh_cost_per_kg' => $effFleshCost,
            ]);

            $rawFruitCost += $lineRawCost;
            $totalFlesh   += (float) $fc->flesh_qty;
        }

        // Deduct packaging consumptions.
        $packagingCost = 0.0;
        foreach ($order->packagingConsumptions()->get() as $pc) {
            $sb = StockBatch::lockForUpdate()->findOrFail($pc->stock_batch_id);
            $qtyUsed = round((float) $pc->qty_used, 3);
            if ($qtyUsed > round((float) $sb->qty_on_hand, 3)) {
                throw new RuntimeException("Insufficient packaging batch {$sb->batch_no} on hand ({$sb->qty_on_hand}).");
            }

            $sbNew = round((float) $sb->qty_on_hand - $qtyUsed, 3);
            $sb->update([
                'qty_on_hand' => $sbNew,
                'status'      => $sbNew <= 0 ? 'exhausted' : 'active',
            ]);

            StockTransaction::create([
                'item_id'             => $sb->item_id,
                'stock_batch_id'      => $sb->id,
                'storage_location_id' => $sb->storage_location_id,
                'transaction_type'    => 'PRODUCTION_OUT',
                'reference_type'      => 'PRODUCTION',
                'reference_id'        => $order->id,
                'reference_number'    => $order->production_number,
                'qty_in'              => 0,
                'qty_out'             => $qtyUsed,
                'balance_qty_after'   => $sb->qty_on_hand,
                'unit_cost'           => $sb->unit_cost,
                'notes'               => "Packaging for {$order->production_number}",
                'created_by'          => auth()->id(),
            ]);

            $packagingCost += round($qtyUsed * (float) $sb->unit_cost, 2);
        }

        $rawFruitCost  = round($rawFruitCost, 2);
        $packagingCost = round($packagingCost, 2);
        $totalProdCost = round(
            $rawFruitCost + $packagingCost + (float) $order->labor_cost + (float) $order->utility_energy_cost + (float) $order->other_overhead_cost,
            2
        );
        $effFleshUnit = $totalFlesh > 0 ? round($rawFruitCost / $totalFlesh, 4) : 0;
        $finishedQty  = round((float) $order->finished_qty_produced, 3);
        $finishedUnit = $finishedQty > 0 ? round($totalProdCost / $finishedQty, 4) : 0;

        // Create finished-goods StockBatch + PRODUCTION_IN ledger entry.
        $finishedBatch = StockBatch::create([
            'batch_no'            => CodeGenerator::next('BAT', 4),
            'item_id'             => $order->finished_item_id,
            'storage_location_id' => $order->target_storage_location_id,
            'uom_id'              => $order->finished_uom_id,
            'unit_cost'           => $finishedUnit,
            'qty_on_hand'         => $finishedQty,
            'status'              => 'active',
        ]);

        StockTransaction::create([
            'item_id'             => $order->finished_item_id,
            'stock_batch_id'      => $finishedBatch->id,
            'storage_location_id' => $order->target_storage_location_id,
            'transaction_type'    => 'PRODUCTION_IN',
            'reference_type'      => 'PRODUCTION',
            'reference_id'        => $order->id,
            'reference_number'    => $order->production_number,
            'qty_in'              => $finishedQty,
            'qty_out'             => 0,
            'balance_qty_after'   => $finishedQty,
            'unit_cost'           => $finishedUnit,
            'notes'               => ucfirst($order->process_type) . " output from {$order->production_number}",
            'created_by'          => auth()->id(),
        ]);

        $order->update([
            'finished_stock_batch_id'   => $finishedBatch->id,
            'raw_fruit_cost'            => $rawFruitCost,
            'packaging_cost'            => $packagingCost,
            'total_production_cost'     => $totalProdCost,
            'effective_flesh_unit_cost' => $effFleshUnit,
            'finished_unit_cost'        => $finishedUnit,
            'status'                    => 'completed',
        ]);

        return $order;
    }
}
