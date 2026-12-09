<?php

namespace App\Http\Controllers;

use App\Models\Supplier;
use App\Models\Customer;
use App\Models\Item;
use App\Models\Uom;
use App\Models\StorageLocation;
use App\Models\ItemCategory;

class DashboardController extends Controller
{
    public function __construct()
    {
        $this->middleware(['auth', 'role:Admin']);
    }

    public function index()
    {
        $stats = [
            'suppliers'        => Supplier::where('status', true)->count(),
            'customers'        => Customer::where('status', true)->count(),
            'items'            => Item::where('status', true)->count(),
            'raw_fruit_items'  => Item::where('status', true)->where('item_type', 'raw_fruit')->count(),
            'finished_items'   => Item::where('status', true)->where('item_type', 'finished_product')->count(),
            'uoms'             => Uom::where('status', true)->count(),
            'locations'        => StorageLocation::where('status', true)->count(),
            'categories'       => ItemCategory::where('status', true)->count(),
        ];

        return view('dashboard', compact('stats'));
    }
}
