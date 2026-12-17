<?php

namespace App\Http\Controllers;

use Barryvdh\DomPDF\Facade\Pdf;
use App\Http\Requests\StoreStockAdjustmentRequest;
use App\Http\Requests\StoreStockTransferRequest;
use App\Models\Item;
use App\Models\ItemCategory;
use App\Models\StockBatch;
use App\Models\StockTransaction;
use App\Models\StorageLocation;
use App\Services\CodeGenerator;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class StockController extends Controller
{
    public function __construct()
    {
        $this->middleware(['auth', 'role:Admin']);
    }

    public function index()
    {
        $activeSkus = StockBatch::where('status', 'active')
            ->where('qty_on_hand', '>', 0)
            ->distinct('item_id')
            ->count('item_id');

        $totalValuation = (float) StockBatch::where('status', 'active')
            ->selectRaw('COALESCE(SUM(qty_on_hand * unit_cost), 0) as val')
            ->value('val');

        $lowStockCount = DB::table('items')
            ->leftJoin('stock_batches', function ($join) {
                $join->on('stock_batches.item_id', '=', 'items.id')
                     ->where('stock_batches.status', '=', 'active')
                     ->whereNull('stock_batches.deleted_at');
            })
            ->where('items.status', 1)
            ->whereNull('items.deleted_at')
            ->where('items.reorder_level', '>', 0)
            ->select('items.id')
            ->groupBy('items.id', 'items.reorder_level')
            ->havingRaw('COALESCE(SUM(stock_batches.qty_on_hand), 0) <= items.reorder_level')
            ->get()
            ->count();

        $expiringSoon = StockBatch::where('status', 'active')
            ->where('qty_on_hand', '>', 0)
            ->whereNotNull('expiry_date')
            ->whereDate('expiry_date', '<=', now()->addDays(30))
            ->count();

        $stats = [
            'active_skus'     => $activeSkus,
            'total_valuation' => $totalValuation,
            'low_stock'       => $lowStockCount,
            'expiring_soon'   => $expiringSoon,
        ];

        $categories = ItemCategory::where('status', true)->orderBy('name')->get(['id', 'name']);
        $locations  = StorageLocation::where('status', true)->orderBy('name')->get(['id', 'name']);

        return view('stock.index', compact('stats', 'categories', 'locations'));
    }

    public function getData(Request $request)
    {
        $locationId = $request->input('storage_location_id');

        $baseQuery = Item::query()
            ->with(['category', 'uom'])
            ->leftJoin('stock_batches', function ($join) use ($locationId) {
                $join->on('stock_batches.item_id', '=', 'items.id')
                     ->where('stock_batches.status', '=', 'active')
                     ->whereNull('stock_batches.deleted_at');
                if (! empty($locationId)) {
                    $join->where('stock_batches.storage_location_id', '=', (int) $locationId);
                }
            })
            ->where('items.status', true)
            ->select([
                'items.id',
                'items.item_code',
                'items.name',
                'items.item_type',
                'items.item_category_id',
                'items.uom_id',
                'items.reorder_level',
                DB::raw('COALESCE(SUM(stock_batches.qty_on_hand), 0) as total_qty_on_hand'),
                DB::raw('COUNT(stock_batches.id) as batch_count'),
                DB::raw('COALESCE(SUM(stock_batches.qty_on_hand * stock_batches.unit_cost), 0) as stock_valuation'),
            ])
            ->groupBy([
                'items.id',
                'items.item_code',
                'items.name',
                'items.item_type',
                'items.item_category_id',
                'items.uom_id',
                'items.reorder_level',
            ]);

        $totalData = Item::where('status', true)->count();

        if ($request->filled('search.value')) {
            $search = $request->input('search.value');
            $baseQuery->where(function ($q) use ($search) {
                $q->where('items.item_code', 'LIKE', "%{$search}%")
                  ->orWhere('items.name', 'LIKE', "%{$search}%")
                  ->orWhere('items.fruit_variety', 'LIKE', "%{$search}%");
            });
        }

        if ($request->filled('item_type')) {
            $baseQuery->where('items.item_type', $request->item_type);
        }

        if ($request->filled('item_category_id')) {
            $baseQuery->where('items.item_category_id', $request->item_category_id);
        }

        if ($request->filled('stock_status')) {
            switch ($request->stock_status) {
                case 'in_stock':
                    $baseQuery->havingRaw('COALESCE(SUM(stock_batches.qty_on_hand), 0) > 0');
                    break;
                case 'low_stock':
                    $baseQuery->where('items.reorder_level', '>', 0)
                              ->havingRaw('COALESCE(SUM(stock_batches.qty_on_hand), 0) <= items.reorder_level');
                    break;
                case 'out_of_stock':
                    $baseQuery->havingRaw('COALESCE(SUM(stock_batches.qty_on_hand), 0) <= 0');
                    break;
            }
        }

        $totalFiltered = DB::table(DB::raw("({$baseQuery->toSql()}) as sub"))
            ->mergeBindings($baseQuery->getQuery())
            ->count();

        $start  = (int) $request->input('start', 0);
        $length = (int) $request->input('length', 10);

        $rows = $baseQuery->orderBy('items.name')->offset($start)->limit($length)->get();

        $typeLabels = [
            'raw_fruit'        => '<span class="badge badge-warning text-dark px-2 py-1">Raw Fruit</span>',
            'finished_product' => '<span class="badge badge-success px-2 py-1">Finished Product</span>',
            'packaging'        => '<span class="badge badge-info px-2 py-1">Packaging</span>',
        ];

        $data = [];
        $i = $start + 1;
        foreach ($rows as $r) {
            $qty     = (float) $r->total_qty_on_hand;
            $reorder = (float) $r->reorder_level;

            if ($qty <= 0) {
                $health = '<span class="badge badge-danger px-2 py-1">Out of Stock</span>';
            } elseif ($reorder > 0 && $qty <= $reorder) {
                $health = '<span class="badge badge-warning text-dark px-2 py-1">Low Stock</span>';
            } else {
                $health = '<span class="badge badge-success px-2 py-1">In Stock</span>';
            }

            $actions = '<a href="' . route('stock.item.show', $r->id) . '" class="btn btn-outline-info btn-sm" title="View Stock"><i class="fas fa-eye"></i></a>';

            $data[] = [
                'id'              => $i++,
                'item_code'       => '<span class="badge badge-light border font-weight-bold">' . e($r->item_code) . '</span>',
                'name'            => e($r->name),
                'item_type'       => $typeLabels[$r->item_type] ?? e($r->item_type),
                'category'        => e($r->category->name ?? '—'),
                'uom'             => e($r->uom->code ?? '—'),
                'qty_on_hand'     => number_format($qty, 3),
                'reorder_level'   => number_format($reorder, 3),
                'stock_valuation' => 'Rs. ' . number_format((float) $r->stock_valuation, 2),
                'health'          => $health,
                'actions'         => $actions,
            ];
        }

        return response()->json([
            'draw'            => (int) $request->input('draw'),
            'recordsTotal'    => $totalData,
            'recordsFiltered' => $totalFiltered,
            'data'            => $data,
        ]);
    }

    private function summaryQuery(Request $request)
{
    $locationId = $request->input('storage_location_id');

    $baseQuery = Item::query()
        ->with(['category', 'uom'])
        ->leftJoin('stock_batches', function ($join) use ($locationId) {
            $join->on('stock_batches.item_id', '=', 'items.id')
                 ->where('stock_batches.status', '=', 'active')
                 ->whereNull('stock_batches.deleted_at');
            if (! empty($locationId)) {
                $join->where('stock_batches.storage_location_id', '=', (int) $locationId);
            }
        })
        ->where('items.status', true)
        ->select([
            'items.id', 'items.item_code', 'items.name', 'items.item_type',
            'items.item_category_id', 'items.uom_id', 'items.reorder_level',
            DB::raw('COALESCE(SUM(stock_batches.qty_on_hand), 0) as total_qty_on_hand'),
            DB::raw('COUNT(stock_batches.id) as batch_count'),
            DB::raw('COALESCE(SUM(stock_batches.qty_on_hand * stock_batches.unit_cost), 0) as stock_valuation'),
        ])
        ->groupBy([
            'items.id', 'items.item_code', 'items.name', 'items.item_type',
            'items.item_category_id', 'items.uom_id', 'items.reorder_level',
        ]);

    if ($request->filled('search.value')) {
        $search = $request->input('search.value');
        $baseQuery->where(function ($q) use ($search) {
            $q->where('items.item_code', 'LIKE', "%{$search}%")
              ->orWhere('items.name', 'LIKE', "%{$search}%")
              ->orWhere('items.fruit_variety', 'LIKE', "%{$search}%");
        });
    }
    if ($request->filled('item_type')) {
        $baseQuery->where('items.item_type', $request->item_type);
    }
    if ($request->filled('item_category_id')) {
        $baseQuery->where('items.item_category_id', $request->item_category_id);
    }
    if ($request->filled('stock_status')) {
        switch ($request->stock_status) {
            case 'in_stock':
                $baseQuery->havingRaw('COALESCE(SUM(stock_batches.qty_on_hand), 0) > 0');
                break;
            case 'low_stock':
                $baseQuery->where('items.reorder_level', '>', 0)
                          ->havingRaw('COALESCE(SUM(stock_batches.qty_on_hand), 0) <= items.reorder_level');
                break;
            case 'out_of_stock':
                $baseQuery->havingRaw('COALESCE(SUM(stock_batches.qty_on_hand), 0) <= 0');
                break;
        }
    }

    return $baseQuery;
}
    public function printSummary(Request $request)
    {
        $rows = $this->summaryQuery($request)->orderBy('items.name')->get();

        $items = $rows->map(function ($r) {
            $qty     = (float) $r->total_qty_on_hand;
            $reorder = (float) $r->reorder_level;

            if ($qty <= 0) {
                $health = 'Out of Stock';
            } elseif ($reorder > 0 && $qty <= $reorder) {
                $health = 'Low Stock';
            } else {
                $health = 'In Stock';
            }

            return [
                'code'     => $r->item_code,
                'name'     => $r->name,
                'type'     => ucwords(str_replace('_', ' ', $r->item_type)),
                'category' => $r->category->name ?? '-',
                'uom'      => $r->uom->code ?? '-',
                'qty'      => $qty,
                'reorder'  => $reorder,
                'value'    => (float) $r->stock_valuation,
                'health'   => $health,
            ];
        });

        $filters = array_filter([
            'Type'         => $request->filled('item_type') ? ucwords(str_replace('_', ' ', $request->item_type)) : null,
            'Category'     => $request->filled('item_category_id') ? ItemCategory::find($request->item_category_id)?->name : null,
            'Location'     => $request->filled('storage_location_id') ? StorageLocation::find($request->storage_location_id)?->name : null,
            'Stock status' => $request->filled('stock_status') ? ucwords(str_replace('_', ' ', $request->stock_status)) : null,
            'Search'       => $request->input('search.value'),
        ]);

        $pdf = Pdf::loadView('stock.print_summary', [
            'items'      => $items,
            'filters'    => $filters,
            'totalValue' => $items->sum('value'),
            'printedAt'  => now()->format('d M Y, h:i A'),
            'printedBy'  => auth()->user()->name,
        ])->setPaper('a4', 'landscape');

        return $pdf->stream('stock-summary-' . now()->format('Ymd_His') . '.pdf');
    }

    public function showItem($itemId)
    {
        $item = Item::with(['category', 'uom'])->findOrFail($itemId);

        $batches = StockBatch::with(['storageLocation', 'grn'])
            ->where('item_id', $item->id)
            ->where('status', 'active')
            ->orderByRaw('expiry_date IS NULL, expiry_date ASC')
            ->orderBy('id')
            ->get();

        $byLocation = StockBatch::query()
            ->join('storage_locations', 'storage_locations.id', '=', 'stock_batches.storage_location_id')
            ->where('stock_batches.item_id', $item->id)
            ->where('stock_batches.status', 'active')
            ->groupBy('storage_locations.id', 'storage_locations.name', 'storage_locations.location_code')
            ->select([
                'storage_locations.id',
                'storage_locations.name',
                'storage_locations.location_code',
                DB::raw('SUM(stock_batches.qty_on_hand) as qty_on_hand'),
                DB::raw('SUM(stock_batches.qty_on_hand * stock_batches.unit_cost) as valuation'),
                DB::raw('COUNT(stock_batches.id) as batch_count'),
            ])
            ->get();

        $transactions = StockTransaction::with(['stockBatch', 'storageLocation', 'creator'])
            ->where('item_id', $item->id)
            ->latest('id')
            ->limit(25)
            ->get();

        $locations = StorageLocation::where('status', true)->orderBy('name')->get(['id', 'name']);

        $totalQty = (float) $batches->sum('qty_on_hand');
        $totalVal = (float) $batches->sum(fn($b) => (float) $b->qty_on_hand * (float) $b->unit_cost);

        return view('stock.show_item', compact('item', 'batches', 'byLocation', 'transactions', 'locations', 'totalQty', 'totalVal'));
    }

    public function adjust(StoreStockAdjustmentRequest $request)
    {
        $error = null;

        try {
            DB::transaction(function () use ($request) {
                $batch = StockBatch::lockForUpdate()->findOrFail($request->stock_batch_id);
                $qty   = round((float) $request->qty, 3);
                $type  = $request->adjustment_type;

                if ($type === 'ADJUSTMENT_OUT') {
                    if ($qty > round((float) $batch->qty_on_hand, 3)) {
                        throw new RuntimeException("Cannot deduct {$qty}: batch {$batch->batch_no} only has {$batch->qty_on_hand} on hand.");
                    }
                    $newQty = round((float) $batch->qty_on_hand - $qty, 3);
                    $batch->update([
                        'qty_on_hand' => $newQty,
                        'status'      => $newQty <= 0 ? 'exhausted' : 'active',
                    ]);
                } else {
                    $newQty = round((float) $batch->qty_on_hand + $qty, 3);
                    $batch->update([
                        'qty_on_hand' => $newQty,
                        'status'      => 'active',
                    ]);
                }

                StockTransaction::create([
                    'item_id'             => $batch->item_id,
                    'stock_batch_id'      => $batch->id,
                    'storage_location_id' => $batch->storage_location_id,
                    'transaction_type'    => $type,
                    'reference_type'      => 'ADJUSTMENT',
                    'reference_id'        => $batch->id,
                    'reference_number'    => $batch->batch_no,
                    'qty_in'              => $type === 'ADJUSTMENT_IN' ? $qty : 0,
                    'qty_out'             => $type === 'ADJUSTMENT_OUT' ? $qty : 0,
                    'balance_qty_after'   => $batch->qty_on_hand,
                    'unit_cost'           => $batch->unit_cost,
                    'notes'               => $request->notes,
                    'created_by'          => auth()->id(),
                ]);
            });
        } catch (RuntimeException $e) {
            $error = $e->getMessage();
        }

        if ($request->expectsJson()) {
            return response()->json([
                'success' => $error === null,
                'message' => $error ?? 'Stock adjustment recorded.',
            ], $error ? 422 : 200);
        }

        return back()->with($error ? 'error' : 'success', $error ?? 'Stock adjustment recorded.');
    }

    public function transfer(StoreStockTransferRequest $request)
    {
        $error = null;

        try {
            DB::transaction(function () use ($request) {
                $source = StockBatch::lockForUpdate()->findOrFail($request->stock_batch_id);
                $targetLocationId = (int) $request->target_storage_location_id;
                $qty = round((float) $request->qty, 3);

                if ($targetLocationId === (int) $source->storage_location_id) {
                    throw new RuntimeException('Target storage location must be different from the current location.');
                }

                if ($qty > round((float) $source->qty_on_hand, 3)) {
                    throw new RuntimeException("Cannot transfer {$qty}: batch {$source->batch_no} only has {$source->qty_on_hand} on hand.");
                }

                $sourceNewQty = round((float) $source->qty_on_hand - $qty, 3);
                $source->update([
                    'qty_on_hand' => $sourceNewQty,
                    'status'      => $sourceNewQty <= 0 ? 'exhausted' : 'active',
                ]);

                StockTransaction::create([
                    'item_id'             => $source->item_id,
                    'stock_batch_id'      => $source->id,
                    'storage_location_id' => $source->storage_location_id,
                    'transaction_type'    => 'TRANSFER_OUT',
                    'reference_type'      => 'TRANSFER',
                    'reference_id'        => $source->id,
                    'reference_number'    => $source->batch_no,
                    'qty_in'              => 0,
                    'qty_out'             => $qty,
                    'balance_qty_after'   => $source->qty_on_hand,
                    'unit_cost'           => $source->unit_cost,
                    'notes'               => $request->notes,
                    'created_by'          => auth()->id(),
                ]);

                // Match an existing active batch at the target location sharing provenance & cost.
                $destQuery = StockBatch::where('storage_location_id', $targetLocationId)
                    ->where('item_id', $source->item_id)
                    ->where('status', 'active')
                    ->where('unit_cost', $source->unit_cost);

                $source->grn_item_id !== null
                    ? $destQuery->where('grn_item_id', $source->grn_item_id)
                    : $destQuery->whereNull('grn_item_id');

                $source->expiry_date !== null
                    ? $destQuery->whereDate('expiry_date', $source->expiry_date->format('Y-m-d'))
                    : $destQuery->whereNull('expiry_date');

                $dest = $destQuery->lockForUpdate()->first();

                if ($dest) {
                    $dest->update([
                        'qty_on_hand' => round((float) $dest->qty_on_hand + $qty, 3),
                    ]);
                } else {
                    $dest = StockBatch::create([
                        'batch_no'            => CodeGenerator::next('BAT', 4),
                        'item_id'             => $source->item_id,
                        'storage_location_id' => $targetLocationId,
                        'uom_id'              => $source->uom_id,
                        'grn_id'              => $source->grn_id,
                        'grn_item_id'         => $source->grn_item_id,
                        'expiry_date'         => $source->expiry_date,
                        'unit_cost'           => $source->unit_cost,
                        'qty_on_hand'         => $qty,
                        'status'              => 'active',
                    ]);
                }

                StockTransaction::create([
                    'item_id'             => $dest->item_id,
                    'stock_batch_id'      => $dest->id,
                    'storage_location_id' => $targetLocationId,
                    'transaction_type'    => 'TRANSFER_IN',
                    'reference_type'      => 'TRANSFER',
                    'reference_id'        => $source->id,
                    'reference_number'    => $dest->batch_no,
                    'qty_in'              => $qty,
                    'qty_out'             => 0,
                    'balance_qty_after'   => $dest->qty_on_hand,
                    'unit_cost'           => $dest->unit_cost,
                    'notes'               => $request->notes,
                    'created_by'          => auth()->id(),
                ]);
            });
        } catch (RuntimeException $e) {
            $error = $e->getMessage();
        }

        if ($request->expectsJson()) {
            return response()->json([
                'success' => $error === null,
                'message' => $error ?? 'Stock transferred successfully.',
            ], $error ? 422 : 200);
        }

        return back()->with($error ? 'error' : 'success', $error ?? 'Stock transferred successfully.');
    }
}
