<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\Grn;
use App\Models\Item;
use App\Models\ItemCategory;
use App\Models\PurchaseOrder;
use App\Models\StockBatch;
use App\Models\StorageLocation;
use App\Models\Supplier;
use App\Models\Uom;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    public function __construct()
    {
        $this->middleware(['auth', 'role:Admin']);
    }

    public function index()
    {
        $stockValuation = (float) StockBatch::where('status', 'active')
            ->selectRaw('COALESCE(SUM(qty_on_hand * unit_cost), 0) as val')
            ->value('val');

        $lowStockAlerts = DB::table('items')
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

        $stats = [
            'suppliers'       => Supplier::where('status', true)->count(),
            'customers'       => Customer::where('status', true)->count(),
            'items'           => Item::where('status', true)->count(),
            'raw_fruit_items' => Item::where('status', true)->where('item_type', 'raw_fruit')->count(),
            'finished_items'  => Item::where('status', true)->where('item_type', 'finished_product')->count(),
            'uoms'            => Uom::where('status', true)->count(),
            'locations'       => StorageLocation::where('status', true)->count(),
            'categories'      => ItemCategory::where('status', true)->count(),
            'stock_valuation' => $stockValuation,
            'open_pos'        => PurchaseOrder::whereIn('status', ['issued', 'partially_received'])->count(),
            'pending_grns'    => Grn::where('status', 'draft')->count(),
            'low_stock'       => $lowStockAlerts,
        ];

        return view('dashboard', compact('stats'));
    }
}
