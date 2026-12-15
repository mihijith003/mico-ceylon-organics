<?php

namespace App\Http\Controllers;

use App\Models\SalesOrder;
use Illuminate\Http\Request;

class CustomerPortalController extends Controller
{
    public function __construct()
    {
        $this->middleware(['auth', 'role:Customer']);
    }

    public function index(Request $request)
    {
        $customer = $request->user()->customer;
        $mine = SalesOrder::where('customer_id', $customer?->id ?? 0);

        $stats = [
            'open'          => (clone $mine)->whereIn('status', ['draft', 'submitted', 'approved'])->count(),
            'in_production' => (clone $mine)->where('status', 'in_production')->count(),
            'completed'     => (clone $mine)->where('status', 'completed')->count(),
        ];
        $recent = $customer
            ? (clone $mine)->withSum('items', 'qty_ordered')->withSum('items', 'qty_produced')->latest('id')->limit(5)->get()
            : collect();

        return view('customer_portal.index', compact('customer', 'stats', 'recent'));
    }
}
