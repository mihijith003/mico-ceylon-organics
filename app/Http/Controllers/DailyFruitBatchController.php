<?php

namespace App\Http\Controllers;

use App\Models\DailyFruitBatch;
use App\Models\DailyFruitBatchSource;
use App\Models\Item;
use App\Models\StockBatch;
use App\Services\CodeGenerator;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DailyFruitBatchController extends Controller
{
    public function __construct()
    {
        $this->middleware(['auth', 'role:Admin']);
    }

    public function index()
    {
        $stats = [
            'total'         => DailyFruitBatch::count(),
            'open'          => DailyFruitBatch::where('status', 'open')->count(),
            'in_processing' => DailyFruitBatch::where('status', 'in_processing')->count(),
            'exhausted'     => DailyFruitBatch::where('status', 'exhausted')->count(),
        ];

        $rawFruits = Item::where('item_type', 'raw_fruit')->where('status', true)->orderBy('name')->get(['id', 'item_code', 'name']);

        $ungroupedBatches = StockBatch::with(['item', 'grn.purchaseOrder.supplier', 'storageLocation'])
            ->where('status', 'active')
            ->where('qty_on_hand', '>', 0)
            ->whereHas('item', fn($q) => $q->where('item_type', 'raw_fruit'))
            ->whereNotIn('id', DailyFruitBatchSource::pluck('stock_batch_id'))
            ->latest('id')
            ->get();

        return view('daily_batches.index', compact('stats', 'rawFruits', 'ungroupedBatches'));
    }

    public function getData(Request $request)
    {
        $query = DailyFruitBatch::with(['item', 'uom'])->withCount('sources');
        $totalData = DailyFruitBatch::count();

        if ($request->filled('search.value')) {
            $search = $request->input('search.value');
            $query->where(function ($q) use ($search) {
                $q->where('batch_code', 'LIKE', "%{$search}%")
                  ->orWhere('batch_label', 'LIKE', "%{$search}%")
                  ->orWhereHas('item', fn($i) => $i->where('name', 'LIKE', "%{$search}%"));
            });
        }
        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }
        if ($request->filled('item_id')) {
            $query->where('item_id', $request->item_id);
        }

        $totalFiltered = $query->count();
        $start  = (int) $request->input('start', 0);
        $length = (int) $request->input('length', 10);
        $batches = $query->latest('id')->offset($start)->limit($length)->get();

        $data = [];
        $i = $start + 1;
        foreach ($batches as $b) {
            $data[] = [
                'id'                 => $i++,
                'batch_code'         => '<span class="badge badge-info px-2 py-1">' . e($b->batch_code) . '</span>',
                'batch_label'        => e($b->batch_label),
                'intake_date'        => $b->intake_date->format('Y-m-d'),
                'item'               => e(($b->item->item_code ?? '') . ' — ' . ($b->item->name ?? '—')),
                'suppliers_count'    => '<span class="badge badge-light border">' . $b->sources_count . ' receipt(s)</span>',
                'total_received_qty' => number_format((float) $b->total_received_qty, 3) . ' ' . e($b->uom->code ?? ''),
                'qty_remaining'      => number_format((float) $b->qty_remaining, 3) . ' ' . e($b->uom->code ?? ''),
                'weighted_unit_cost' => 'Rs. ' . number_format((float) $b->weighted_unit_cost, 4),
                'status'             => $b->status_badge,
                'actions'            => '<a href="' . route('daily-batches.show', $b->id) . '" class="btn btn-outline-info btn-sm" title="View Breakdown"><i class="fas fa-eye"></i></a>',
            ];
        }

        return response()->json([
            'draw'            => (int) $request->input('draw'),
            'recordsTotal'    => $totalData,
            'recordsFiltered' => $totalFiltered,
            'data'            => $data,
        ]);
    }

    public function show($id)
    {
        $batch = DailyFruitBatch::with([
            'item', 'uom', 'creator',
            'sources.supplier', 'sources.grn', 'sources.stockBatch',
            'consumptions.productionOrder',
        ])->findOrFail($id);

        return view('daily_batches.show', compact('batch'));
    }

    public function updateLabel(Request $request, $id)
    {
        $data = $request->validate([
            'batch_label' => 'required|string|max:100',
            'notes'       => 'nullable|string|max:2000',
        ]);

        $batch = DailyFruitBatch::findOrFail($id);
        $batch->update($data);

        return redirect()->route('daily-batches.show', $batch->id)->with('success', 'Daily Fruit Batch updated.');
    }

    public function consolidate(Request $request)
    {
        $request->validate([
            'stock_batch_ids'   => 'required|array|min:1',
            'stock_batch_ids.*' => 'integer|exists:stock_batches,id',
            'intake_date'       => 'required|date',
            'batch_label'       => 'nullable|string|max:100',
        ]);

        $created = DB::transaction(function () use ($request) {
            $batches = StockBatch::with(['item', 'grn.purchaseOrder'])
                ->whereIn('id', $request->stock_batch_ids)
                ->where('status', 'active')
                ->where('qty_on_hand', '>', 0)
                ->whereNotIn('id', DailyFruitBatchSource::pluck('stock_batch_id'))
                ->lockForUpdate()
                ->get();

            if ($batches->isEmpty()) {
                return 0;
            }

            $grouped = $batches->groupBy('item_id');
            foreach ($grouped as $itemId => $group) {
                $first = $group->first();
                $intakeDate = $request->intake_date;

                $fb = DailyFruitBatch::where('item_id', $itemId)
                    ->whereDate('intake_date', $intakeDate)
                    ->lockForUpdate()
                    ->first();

                if (! $fb) {
                    $existingDays = DailyFruitBatch::distinct('intake_date')->count('intake_date');
                    $dayNum = DailyFruitBatch::whereDate('intake_date', $intakeDate)->exists() ? $existingDays : ($existingDays + 1);
                    $batchNum = DailyFruitBatch::withTrashed()->count() + 1;

                    $fb = DailyFruitBatch::create([
                        'batch_code'         => CodeGenerator::next('FB', 4),
                        'batch_label'        => $request->batch_label ?: "Day {$dayNum} - Batch {$batchNum}",
                        'intake_date'        => $intakeDate,
                        'item_id'            => $itemId,
                        'uom_id'             => $first->uom_id,
                        'total_received_qty' => 0,
                        'qty_remaining'      => 0,
                        'total_raw_cost'     => 0,
                        'weighted_unit_cost' => 0,
                        'status'             => 'open',
                        'created_by'         => auth()->id(),
                    ]);
                }

                $addedQty = 0;
                foreach ($group as $sb) {
                    $qty = (float) $sb->qty_on_hand;
                    $addedQty += $qty;
                    DailyFruitBatchSource::create([
                        'daily_fruit_batch_id' => $fb->id,
                        'stock_batch_id'       => $sb->id,
                        'grn_id'               => $sb->grn_id,
                        'supplier_id'          => $sb->grn?->purchaseOrder?->supplier_id,
                        'allocated_qty'        => $qty,
                        'unit_cost'            => $sb->unit_cost,
                        'line_cost'            => round($qty * (float) $sb->unit_cost, 2),
                    ]);
                }

                $totalRec  = round((float) $fb->sources()->sum('allocated_qty'), 3);
                $totalCost = round((float) $fb->sources()->sum('line_cost'), 2);
                $fb->update([
                    'total_received_qty' => $totalRec,
                    'qty_remaining'      => round((float) $fb->qty_remaining + $addedQty, 3),
                    'total_raw_cost'     => $totalCost,
                    'weighted_unit_cost' => $totalRec > 0 ? round($totalCost / $totalRec, 4) : 0,
                ]);
            }

            return $batches->count();
        });

        return redirect()->route('daily-batches.index')->with(
            $created > 0 ? 'success' : 'error',
            $created > 0 ? "{$created} raw fruit stock batch(es) consolidated." : 'No eligible ungrouped batches found.'
        );
    }
}
