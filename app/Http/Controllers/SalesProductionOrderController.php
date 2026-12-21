<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProductionReasonRequest;
use App\Http\Requests\StoreProductionBatchRequest;
use App\Http\Requests\StoreSalesProductionOrderRequest;
use App\Models\SalesOrderItem;
use App\Models\SalesProductionOrder;
use App\Models\StockBatch;
use App\Services\BatchCapExceeded;
use App\Services\ProductionOrderService;
use Illuminate\Http\Request;
use RuntimeException;
use Spatie\Activitylog\Models\Activity;

class SalesProductionOrderController extends Controller
{
    public function __construct(private ProductionOrderService $orders)
    {
        $this->middleware(['auth', 'role:Admin']);
    }

    public function index()
    {
        $count = fn (string $s) => SalesProductionOrder::where('status', $s)->count();
        $stats = ['planned' => $count('planned'), 'in_progress' => $count('in_progress'), 'completed' => $count('completed')];

        return view('production.orders.index', compact('stats'));
    }

    public function getData(Request $request)
    {
        $query = SalesProductionOrder::with(['salesOrder.customer', 'item'])->withCount(['batches as open_batches' => fn ($q) => $q->whereIn('status', ProductionOrderService::OPEN_BATCH)]);
        $totalData = SalesProductionOrder::count();

        if ($request->filled('search.value')) {
            $s = $request->input('search.value');
            $query->where(fn ($q) => $q->where('prd_number', 'LIKE', "%{$s}%")
                ->orWhereHas('salesOrder', fn ($o) => $o->where('so_number', 'LIKE', "%{$s}%"))
                ->orWhereHas('item', fn ($i) => $i->where('name', 'LIKE', "%{$s}%")));
        }
        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }

        $totalFiltered = $query->count();
        $start = (int) $request->input('start', 0);
        $rows  = $query->latest('id')->offset($start)->limit((int) $request->input('length', 10))->get();

        $i = $start + 1;
        $data = $rows->map(function ($p) use (&$i) {
            $target = (float) $p->qty_target;
            $pct = $target > 0 ? (int) min(100, floor((float) $p->qty_completed / $target * 100)) : 0;

            return [
                'id'        => $i++,
                'prd'       => '<a href="' . route('production.orders.show', $p->id) . '" class="font-weight-bold">' . e($p->prd_number) . '</a>',
                'so'        => e($p->salesOrder->so_number ?? '—'),
                'customer'  => e($p->salesOrder->customer->name ?? '—'),
                'product'   => e($p->item->name ?? '—'),
                'target'    => number_format($target, 3),
                'completed' => number_format((float) $p->qty_completed, 3),
                'progress'  => '<div class="progress" style="height:14px;min-width:90px"><div class="progress-bar bg-success" style="width:' . $pct . '%">' . $pct . '%</div></div>',
                'open'      => $p->open_batches,
                'status'    => $p->status_badge,
                'actions'   => '<a href="' . route('production.orders.show', $p->id) . '" class="btn btn-outline-info btn-sm" title="Open"><i class="fas fa-eye"></i></a>',
            ];
        })->all();

        return response()->json([
            'draw' => (int) $request->input('draw'), 'recordsTotal' => $totalData, 'recordsFiltered' => $totalFiltered, 'data' => $data,
        ]);
    }

    public function store(StoreSalesProductionOrderRequest $request)
    {
        $line = SalesOrderItem::findOrFail($request->validated('sales_order_item_id'));
        $prd = null;

        $response = $this->respondToAction(function () use ($request, $line, &$prd) {
            $prd = $this->orders->create($line, $request->validated(), $request->user());
        }, 'Production order created.');

        if ($prd) {
            $response->setData(['success' => true, 'message' => "{$prd->prd_number} created.", 'url' => route('production.orders.show', $prd->id)]);
        }

        return $response;
    }

    public function show(SalesProductionOrder $order)
    {
        $order->load(['salesOrder.customer', 'item.uom', 'rawItem', 'batches' => fn ($q) => $q->orderBy('id'), 'batches.rawIssues']);

        $committed = $this->orders->committed($order);
        $remaining = max(0, round((float) $order->qty_target - $committed, 3));

        $rawAvailable = (float) StockBatch::where('item_id', $order->raw_item_id)->where('status', 'active')
            ->where(fn ($q) => $q->whereNull('expiry_date')->orWhereDate('expiry_date', '>=', today()))
            ->sum('qty_on_hand');

        $issued = (float) $order->batches->whereNotIn('status', ['cancelled'])->sum('raw_qty_issued');
        $activities = Activity::where('subject_type', SalesProductionOrder::class)->where('subject_id', $order->id)
            ->with('causer')->latest()->limit(10)->get();

        return view('production.orders.show', compact('order', 'committed', 'remaining', 'rawAvailable', 'issued', 'activities'));
    }

    public function storeBatch(StoreProductionBatchRequest $request, SalesProductionOrder $order)
    {
        try {
            $batch = $this->orders->addBatch($order, $request->validated(), $request->user());
        } catch (BatchCapExceeded $e) {
            return response()->json(['success' => false, 'needs_override' => true, 'message' => $e->getMessage()], 422);
        } catch (RuntimeException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }

        return response()->json(['success' => true, 'message' => "{$batch->batch_no} planned.", 'url' => route('production.batches.show', $batch->id)]);
    }

    public function close(ProductionReasonRequest $request, SalesProductionOrder $order)
    {
        return $this->respondToAction(fn () => $this->orders->closeShort($order, $request->validated('reason'), $request->user()), "{$order->prd_number} closed.");
    }

    public function cancel(ProductionReasonRequest $request, SalesProductionOrder $order)
    {
        return $this->respondToAction(fn () => $this->orders->cancel($order, $request->validated('reason')), "{$order->prd_number} cancelled.");
    }
}
