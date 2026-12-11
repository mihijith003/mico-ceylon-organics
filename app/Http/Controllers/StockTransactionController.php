<?php

namespace App\Http\Controllers;

use App\Models\Item;
use App\Models\StockTransaction;
use App\Models\StorageLocation;
use Illuminate\Http\Request;

class StockTransactionController extends Controller
{
    public const TYPE_LABELS = [
        'GRN_IN'         => ['GRN In', 'success'],
        'PRODUCTION_IN'  => ['Production In', 'primary'],
        'PRODUCTION_OUT' => ['Production Out', 'warning'],
        'SALE_OUT'       => ['Sale Out', 'info'],
        'ADJUSTMENT_IN'  => ['Adjustment In', 'success'],
        'ADJUSTMENT_OUT' => ['Adjustment Out', 'danger'],
        'TRANSFER_IN'    => ['Transfer In', 'info'],
        'TRANSFER_OUT'   => ['Transfer Out', 'secondary'],
    ];

    public function __construct()
    {
        $this->middleware(['auth', 'role:Admin']);
    }

    public function index()
    {
        $items     = Item::orderBy('name')->get(['id', 'item_code', 'name']);
        $locations = StorageLocation::orderBy('name')->get(['id', 'name']);
        $types     = self::TYPE_LABELS;

        return view('stock.transactions.index', compact('items', 'locations', 'types'));
    }

    public function getData(Request $request)
    {
        $query = StockTransaction::with(['item.uom', 'stockBatch', 'storageLocation', 'creator']);
        $totalData = StockTransaction::count();

        if ($request->filled('search.value')) {
            $search = $request->input('search.value');
            $query->where(function ($q) use ($search) {
                $q->where('reference_number', 'LIKE', "%{$search}%")
                  ->orWhere('notes', 'LIKE', "%{$search}%")
                  ->orWhereHas('item', fn($i) => $i->where('name', 'LIKE', "%{$search}%")->orWhere('item_code', 'LIKE', "%{$search}%"))
                  ->orWhereHas('stockBatch', fn($b) => $b->where('batch_no', 'LIKE', "%{$search}%"));
            });
        }

        if ($request->filled('transaction_type')) {
            $query->where('transaction_type', $request->transaction_type);
        }

        if ($request->filled('item_id')) {
            $query->where('item_id', $request->item_id);
        }

        if ($request->filled('storage_location_id')) {
            $query->where('storage_location_id', $request->storage_location_id);
        }

        if ($request->filled('date_from')) {
            $query->whereDate('created_at', '>=', $request->date_from);
        }

        if ($request->filled('date_to')) {
            $query->whereDate('created_at', '<=', $request->date_to);
        }

        $totalFiltered = $query->count();
        $start  = (int) $request->input('start', 0);
        $length = (int) $request->input('length', 15);
        $rows   = $query->latest('id')->offset($start)->limit($length)->get();

        $data = [];
        $i = $start + 1;
        foreach ($rows as $t) {
            [$label, $color] = self::TYPE_LABELS[$t->transaction_type] ?? [$t->transaction_type, 'secondary'];
            $typeBadge = '<span class="badge badge-' . $color . ' px-2 py-1">' . e($label) . '</span>';

            $ref = e($t->reference_number ?? '—');
            if ($t->reference_type === 'GRN' && $t->reference_id) {
                $ref = '<a href="' . route('grns.show', $t->reference_id) . '">' . e($t->reference_number) . '</a>';
            } elseif ($t->reference_type === 'PRODUCTION' && $t->reference_id) {
                $ref = '<a href="' . route('production-orders.show', $t->reference_id) . '">' . e($t->reference_number) . '</a>';
            }

            $batch = $t->stockBatch
                ? '<a href="' . route('stock.batches.show', $t->stock_batch_id) . '">' . e($t->stockBatch->batch_no) . '</a>'
                : '—';

            $data[] = [
                'id'            => $i++,
                'date'          => $t->created_at->format('Y-m-d H:i'),
                'type'          => $typeBadge,
                'reference'     => $ref,
                'item'          => e(($t->item->item_code ?? '') . ' — ' . ($t->item->name ?? '—')),
                'batch'         => $batch,
                'location'      => e($t->storageLocation->name ?? '—'),
                'qty_in'        => (float) $t->qty_in > 0 ? '<span class="text-success font-weight-bold">+' . number_format((float) $t->qty_in, 3) . '</span>' : '—',
                'qty_out'       => (float) $t->qty_out > 0 ? '<span class="text-danger font-weight-bold">-' . number_format((float) $t->qty_out, 3) . '</span>' : '—',
                'balance_after' => number_format((float) $t->balance_qty_after, 3),
                'notes'         => e($t->notes ?? '—'),
                'created_by'    => e($t->creator->name ?? '—'),
            ];
        }

        return response()->json([
            'draw'            => (int) $request->input('draw'),
            'recordsTotal'    => $totalData,
            'recordsFiltered' => $totalFiltered,
            'data'            => $data,
        ]);
    }
}
