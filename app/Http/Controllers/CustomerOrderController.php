<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreCustomerOrderRequest;
use App\Http\Requests\UpdateCustomerOrderRequest;
use App\Models\Item;
use App\Models\SalesOrder;
use App\Services\SalesOrderService;
use Illuminate\Http\Request;
use RuntimeException;

/**
 * Customer portal orders. The customer always comes from the logged-in user,
 * never from the request, and every record goes through SalesOrderPolicy.
 */
class CustomerOrderController extends Controller
{
    public function __construct(private SalesOrderService $orders)
    {
        $this->middleware(['auth', 'role:Customer']);
    }

    public function index(Request $request)
    {
        $mine = SalesOrder::where('customer_id', $request->user()->customer_id);
        $stats = [
            'open'          => (clone $mine)->whereIn('status', ['draft', 'submitted', 'approved'])->count(),
            'in_production' => (clone $mine)->where('status', 'in_production')->count(),
            'completed'     => (clone $mine)->where('status', 'completed')->count(),
        ];

        $canOrder = $this->orderBlocker($request) === null;

        return view('customer_portal.orders.index', compact('stats', 'canOrder'));
    }

    public function getData(Request $request)
    {
        $customerId = $request->user()->customer_id;
        $base = SalesOrder::where('customer_id', $customerId);

        $query = (clone $base)->withSum('items', 'qty_ordered')->withSum('items', 'qty_produced');

        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }
        if ($request->filled('search.value')) {
            $query->where('so_number', 'LIKE', '%' . $request->input('search.value') . '%');
        }

        $totalFiltered = $query->count();
        $start  = (int) $request->input('start', 0);
        $length = (int) $request->input('length', 10);
        $rows   = $query->latest('id')->offset($start)->limit($length)->get();

        $data = [];
        $i = $start + 1;
        foreach ($rows as $o) {
            $ordered  = (float) $o->items_sum_qty_ordered;
            $produced = (float) $o->items_sum_qty_produced;
            $percent  = $ordered > 0 ? (int) min(100, floor($produced / $ordered * 100)) : 0;

            $data[] = [
                'id'            => $i++,
                'so_number'     => '<a href="' . route('customer.orders.show', $o->id) . '" class="font-weight-bold">' . e($o->so_number) . '</a>',
                'order_date'    => $o->order_date->format('Y-m-d'),
                'required_date' => $o->required_date?->format('Y-m-d') ?? '—',
                'quantity'      => number_format($ordered, 3) . ' kg',
                'progress'      => '<div class="progress" style="height:14px;min-width:90px"><div class="progress-bar bg-success" style="width:' . $percent . '%">' . $percent . '%</div></div>',
                'status'        => $o->status_badge,
                'actions'       => '<a href="' . route('customer.orders.show', $o->id) . '" class="btn btn-outline-info btn-sm" title="View"><i class="fas fa-eye"></i></a>',
            ];
        }

        return response()->json([
            'draw'            => (int) $request->input('draw'),
            'recordsTotal'    => $base->count(),
            'recordsFiltered' => $totalFiltered,
            'data'            => $data,
        ]);
    }

    public function create(Request $request)
    {
        if ($message = $this->orderBlocker($request)) {
            return redirect()->route('customer.dashboard')->with('error', $message);
        }

        return view('customer_portal.orders.form', ['products' => $this->products()]);
    }

    public function store(StoreCustomerOrderRequest $request)
    {
        if ($message = $this->orderBlocker($request)) {
            return redirect()->route('customer.dashboard')->with('error', $message);
        }
        $customer = $request->user()->customer;

        try {
            $order = $this->orders->save(
                null,
                ['customer_id' => $customer->id, 'order_date' => today(), 'required_date' => $request->input('required_date'), 'notes' => $request->input('notes')],
                $request->validated('lines'),
                $request->user(),
                'customer_portal'
            );
            if ($request->input('action') === 'submit') {
                $this->orders->submit($order);
            }
        } catch (RuntimeException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('customer.orders.show', $order->id)
            ->with('success', $request->input('action') === 'submit' ? "{$order->so_number} has been sent to us for approval." : "{$order->so_number} saved as a draft.");
    }

    public function show(SalesOrder $salesOrder)
    {
        $this->authorize('view', $salesOrder);

        $salesOrder->load(['items.item', 'items.uom']);

        // Dates, quantities and a plain status only: no batch numbers, costs or temperatures.
        $updates = $salesOrder->productionOrders()
            ->where('status', '!=', 'cancelled')
            ->with(['item', 'batches' => fn ($q) => $q->where('status', '!=', 'cancelled')->orderBy('batch_date')])
            ->get()
            ->flatMap(fn ($prd) => $prd->batches->map(fn ($b) => [
                'date'     => $b->batch_date,
                'product'  => $prd->item->name ?? '—',
                'planned'  => (float) $b->planned_qty,
                'produced' => $b->status === 'completed' ? (float) $b->actual_finished_qty : null,
                'status'   => $b->customerStatus(),
            ]))
            ->sortBy('date')->values();

        return view('customer_portal.orders.show', [
            'order' => $salesOrder, 'progress' => $salesOrder->progress(), 'updates' => $updates,
        ]);
    }

    public function edit(SalesOrder $salesOrder)
    {
        $this->authorize('manage', $salesOrder);

        if (! $salesOrder->isEditable()) {
            return redirect()->route('customer.orders.show', $salesOrder->id)
                ->with('error', "Only draft orders can be changed. {$salesOrder->so_number} is {$salesOrder->status}.");
        }

        return view('customer_portal.orders.form', ['products' => $this->products(), 'order' => $salesOrder->load('items')]);
    }

    public function update(UpdateCustomerOrderRequest $request, SalesOrder $salesOrder)
    {
        $this->authorize('manage', $salesOrder);

        try {
            $order = $this->orders->save(
                $salesOrder,
                ['required_date' => $request->input('required_date'), 'notes' => $request->input('notes')],
                $request->validated('lines'),
                $request->user(),
                'customer_portal'
            );
            if ($request->input('action') === 'submit') {
                $this->orders->submit($order);
            }
        } catch (RuntimeException $e) {
            return redirect()->route('customer.orders.show', $salesOrder->id)->with('error', $e->getMessage());
        }

        return redirect()->route('customer.orders.show', $order->id)
            ->with('success', $request->input('action') === 'submit' ? "{$order->so_number} has been sent to us for approval." : "{$order->so_number} updated.");
    }

    public function submit(SalesOrder $salesOrder)
    {
        $this->authorize('manage', $salesOrder);

        return $this->respondToAction(fn () => $this->orders->submit($salesOrder), 'Your order has been sent for approval.');
    }

    public function cancel(SalesOrder $salesOrder)
    {
        $this->authorize('manage', $salesOrder);

        return $this->respondToAction(fn () => $this->orders->cancel($salesOrder, beforeApprovalOnly: true), 'Your order has been cancelled.');
    }

    /** Why this login cannot place orders, or null when it can. */
    private function orderBlocker(Request $request): ?string
    {
        $customer = $request->user()->customer;

        return match (true) {
            ! $customer         => 'Your login is not linked to a customer account yet, so you cannot place orders. Please contact us.',
            ! $customer->status => 'Your customer account is inactive, so you cannot place orders. Please contact us.',
            default             => null,
        };
    }

    private function products()
    {
        return Item::producible()->with('uom')->orderBy('name')->get();
    }
}
