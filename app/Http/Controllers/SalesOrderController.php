<?php

namespace App\Http\Controllers;

use App\Http\Requests\RejectSalesOrderRequest;
use App\Http\Requests\StoreSalesOrderRequest;
use App\Http\Requests\UpdateSalesOrderRequest;
use App\Models\Customer;
use App\Models\Item;
use App\Models\SalesOrder;
use App\Services\SalesOrderService;
use Illuminate\Http\Request;
use RuntimeException;
use Spatie\Activitylog\Models\Activity;

class SalesOrderController extends Controller
{
    public function __construct(private SalesOrderService $orders)
    {
        $this->middleware(['auth', 'role:Admin']);
    }

    public function index()
    {
        $count = fn (string $status) => SalesOrder::where('status', $status)->count();

        $stats = [
            'awaiting'      => $count('submitted'),
            'approved'      => $count('approved'),
            'in_production' => $count('in_production'),
            'completed'     => $count('completed'),
        ];
        $customers = Customer::orderBy('name')->get(['id', 'name']);

        return view('sales_orders.index', compact('stats', 'customers'));
    }

    public function getData(Request $request)
    {
        $query = SalesOrder::with('customer')->withSum('items', 'qty_ordered')->withSum('items', 'qty_produced')->withCount('items');
        $totalData = SalesOrder::count();

        if ($request->filled('search.value')) {
            $search = $request->input('search.value');
            $query->where(function ($q) use ($search) {
                $q->where('so_number', 'LIKE', "%{$search}%")
                  ->orWhereHas('customer', fn ($c) => $c->where('name', 'LIKE', "%{$search}%"));
            });
        }
        foreach (['status', 'customer_id', 'source'] as $filter) {
            if ($request->filled($filter)) {
                $query->where($filter, $request->input($filter));
            }
        }
        if ($request->filled('from')) {
            $query->whereDate('order_date', '>=', $request->input('from'));
        }
        if ($request->filled('to')) {
            $query->whereDate('order_date', '<=', $request->input('to'));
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

            $actions = '<div class="btn-group btn-group-sm">'
                . '<a href="' . route('sales-orders.show', $o->id) . '" class="btn btn-outline-info btn-sm" title="View"><i class="fas fa-eye"></i></a>'
                . ($o->isEditable() ? '<a href="' . route('sales-orders.edit', $o->id) . '" class="btn btn-outline-primary btn-sm" title="Edit"><i class="fas fa-edit"></i></a>' : '')
                . '</div>';

            $data[] = [
                'id'            => $i++,
                'so_number'     => '<a href="' . route('sales-orders.show', $o->id) . '" class="font-weight-bold">' . e($o->so_number) . '</a>',
                'customer'      => e($o->customer->name ?? '—'),
                'order_date'    => $o->order_date->format('Y-m-d'),
                'required_date' => $o->required_date?->format('Y-m-d') ?? '—',
                'source'        => $o->source === 'customer_portal'
                    ? '<span class="badge badge-light border">Portal</span>'
                    : '<span class="badge badge-light border">Admin</span>',
                'lines'         => $o->items_count,
                'quantity'      => number_format($ordered, 3),
                'progress'      => '<div class="progress" style="height:14px;min-width:90px"><div class="progress-bar bg-success" style="width:' . $percent . '%">' . $percent . '%</div></div>',
                'status'        => $o->status_badge,
                'actions'       => $actions,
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
        return view('sales_orders.form', $this->formData());
    }

    public function store(StoreSalesOrderRequest $request)
    {
        try {
            $order = $this->orders->save(null, $this->header($request), $request->validated('lines'), $request->user(), 'admin');
            if ($request->input('action') === 'submit') {
                $this->orders->submit($order);
            }
        } catch (RuntimeException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('sales-orders.show', $order->id)
            ->with('success', $request->input('action') === 'submit'
                ? "{$order->so_number} submitted for approval."
                : "{$order->so_number} saved as draft.");
    }

    public function show(SalesOrder $salesOrder)
    {
        $this->authorize('view', $salesOrder);

        $salesOrder->load(['customer', 'items.item', 'items.uom', 'items.productionOrders', 'creator', 'approver']);
        $activities = Activity::with('causer')
            ->where('subject_type', SalesOrder::class)->where('subject_id', $salesOrder->id)
            ->latest('id')->limit(15)->get();

        return view('sales_orders.show', ['order' => $salesOrder, 'progress' => $salesOrder->progress(), 'activities' => $activities]);
    }

    public function edit(SalesOrder $salesOrder)
    {
        $this->authorize('manage', $salesOrder);

        if (! $salesOrder->isEditable()) {
            return redirect()->route('sales-orders.show', $salesOrder->id)
                ->with('error', "Only draft orders can be edited. {$salesOrder->so_number} is {$salesOrder->status}.");
        }

        return view('sales_orders.form', $this->formData() + ['order' => $salesOrder->load('items')]);
    }

    public function update(UpdateSalesOrderRequest $request, SalesOrder $salesOrder)
    {
        $this->authorize('manage', $salesOrder);

        try {
            $order = $this->orders->save($salesOrder, $this->header($request), $request->validated('lines'), $request->user(), 'admin');
            if ($request->input('action') === 'submit') {
                $this->orders->submit($order);
            }
        } catch (RuntimeException $e) {
            return redirect()->route('sales-orders.show', $salesOrder->id)->with('error', $e->getMessage());
        }

        return redirect()->route('sales-orders.show', $order->id)
            ->with('success', $request->input('action') === 'submit' ? "{$order->so_number} submitted for approval." : "{$order->so_number} updated.");
    }

    public function submit(SalesOrder $salesOrder)
    {
        $this->authorize('manage', $salesOrder);

        return $this->respondToAction(fn () => $this->orders->submit($salesOrder), 'Order submitted for approval.');
    }

    public function approve(Request $request, SalesOrder $salesOrder)
    {
        $this->authorize('review', $salesOrder);

        return $this->respondToAction(fn () => $this->orders->approve($salesOrder, $request->user()), 'Order approved.');
    }

    public function reject(RejectSalesOrderRequest $request, SalesOrder $salesOrder)
    {
        $this->authorize('review', $salesOrder);

        return $this->respondToAction(fn () => $this->orders->reject($salesOrder, $request->validated('reason')), 'Order rejected.');
    }

    public function cancel(SalesOrder $salesOrder)
    {
        $this->authorize('manage', $salesOrder);

        return $this->respondToAction(fn () => $this->orders->cancel($salesOrder), 'Order cancelled.');
    }

    private function header(Request $request): array
    {
        return $request->only('customer_id', 'order_date', 'required_date', 'notes');
    }

    private function formData(): array
    {
        return [
            'customers' => Customer::where('status', true)->orderBy('name')->get(['id', 'customer_code', 'name']),
            'products'  => Item::producible()->with('uom')->orderBy('name')->get(),
        ];
    }
}
