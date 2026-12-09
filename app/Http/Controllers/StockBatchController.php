<?php

namespace App\Http\Controllers;

use App\Models\Item;
use App\Models\StockBatch;
use App\Models\StockTransaction;
use App\Models\StorageLocation;
use Illuminate\Http\Request;

class StockBatchController extends Controller
{
    public function __construct()
    {
        $this->middleware(['auth', 'role:Admin']);
    }

    public function index()
    {
        $stats = [
            'active'        => StockBatch::where('status', 'active')->count(),
            'exhausted'     => StockBatch::where('status', 'exhausted')->count(),
            'expiring_soon' => StockBatch::where('status', 'active')->where('qty_on_hand', '>', 0)
                ->whereNotNull('expiry_date')->whereDate('expiry_date', '>=', today())
                ->whereDate('expiry_date', '<=', now()->addDays(30))->count(),
            'expired'       => StockBatch::where('status', 'active')->where('qty_on_hand', '>', 0)
                ->whereNotNull('expiry_date')->whereDate('expiry_date', '<', today())->count(),
        ];

        $items     = Item::where('status', true)->orderBy('name')->get(['id', 'item_code', 'name']);
        $locations = StorageLocation::where('status', true)->orderBy('name')->get(['id', 'name']);

        return view('stock.batches.index', compact('stats', 'items', 'locations'));
    }

    public function getData(Request $request)
    {
        $query = StockBatch::with(['item', 'storageLocation', 'uom', 'grn']);
        $totalData = StockBatch::count();

        if ($request->filled('search.value')) {
            $search = $request->input('search.value');
            $query->where(function ($q) use ($search) {
                $q->where('batch_no', 'LIKE', "%{$search}%")
                  ->orWhereHas('item', fn($i) => $i->where('name', 'LIKE', "%{$search}%")->orWhere('item_code', 'LIKE', "%{$search}%"));
            });
        }

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        if ($request->filled('item_id')) {
            $query->where('item_id', $request->item_id);
        }

        if ($request->filled('storage_location_id')) {
            $query->where('storage_location_id', $request->storage_location_id);
        }

        if ($request->filled('expiry_filter')) {
            if ($request->expiry_filter === 'expiring_soon') {
                $query->where('status', 'active')->where('qty_on_hand', '>', 0)
                      ->whereNotNull('expiry_date')
                      ->whereDate('expiry_date', '>=', today())
                      ->whereDate('expiry_date', '<=', now()->addDays(30));
            } elseif ($request->expiry_filter === 'expired') {
                $query->where('status', 'active')->where('qty_on_hand', '>', 0)
                      ->whereNotNull('expiry_date')
                      ->whereDate('expiry_date', '<', today());
            }
        }

        $totalFiltered = $query->count();
        $start  = (int) $request->input('start', 0);
        $length = (int) $request->input('length', 10);
        $batches = $query->latest('id')->offset($start)->limit($length)->get();

        $data = [];
        $i = $start + 1;
        foreach ($batches as $b) {
            $statusBadge = $b->status === 'active'
                ? '<span class="badge badge-success px-2 py-1">Active</span>'
                : '<span class="badge badge-secondary px-2 py-1">Exhausted</span>';

            $expiry = '—';
            if ($b->expiry_date) {
                $expStr = $b->expiry_date->format('Y-m-d');
                if ($b->status === 'active' && $b->expiry_date->lt(today())) {
                    $expiry = '<span class="text-danger font-weight-bold">' . $expStr . ' (Expired)</span>';
                } elseif ($b->status === 'active' && $b->expiry_date->lte(now()->addDays(30))) {
                    $expiry = '<span class="text-warning font-weight-bold">' . $expStr . '</span>';
                } else {
                    $expiry = $expStr;
                }
            }

            $data[] = [
                'id'          => $i++,
                'batch_no'    => '<span class="badge badge-info px-2 py-1">' . e($b->batch_no) . '</span>',
                'item'        => '<a href="' . route('stock.item.show', $b->item_id) . '">' . e(($b->item->item_code ?? '') . ' — ' . ($b->item->name ?? '—')) . '</a>',
                'location'    => e($b->storageLocation->name ?? '—'),
                'grn'         => $b->grn ? '<a href="' . route('grns.show', $b->grn_id) . '">' . e($b->grn->grn_number) . '</a>' : '—',
                'qty_on_hand' => number_format((float) $b->qty_on_hand, 3) . ' ' . e($b->uom->code ?? ''),
                'unit_cost'   => 'Rs. ' . number_format((float) $b->unit_cost, 4),
                'expiry_date' => $expiry,
                'status'      => $statusBadge,
                'actions'     => '<a href="' . route('stock.batches.show', $b->id) . '" class="btn btn-outline-info btn-sm" title="View Batch"><i class="fas fa-eye"></i></a>',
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
        $batch = StockBatch::with(['item.uom', 'storageLocation', 'uom', 'grn', 'grnItem'])->findOrFail($id);
        $transactions = StockTransaction::with(['storageLocation', 'creator'])
            ->where('stock_batch_id', $batch->id)
            ->latest('id')
            ->get();
        $locations = StorageLocation::where('status', true)->orderBy('name')->get(['id', 'name']);

        return view('stock.batches.show', compact('batch', 'transactions', 'locations'));
    }
}
