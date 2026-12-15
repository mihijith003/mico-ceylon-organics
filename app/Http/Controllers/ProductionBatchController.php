<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProductionReasonRequest;
use App\Models\CutShape;
use App\Models\Employee;
use App\Models\ProductionBatch;
use App\Services\CuttingService;
use App\Services\RawIssueService;
use Illuminate\Http\Request;
use Spatie\Activitylog\Models\Activity;

class ProductionBatchController extends Controller
{
    public function __construct(private RawIssueService $raw, private CuttingService $cuttingService)
    {
        $this->middleware(['auth', 'role:Admin|Production Staff']);
        // Issuing and cancelling touch stock: Admin only.
        $this->middleware('role:Admin')->only(['issueRaw', 'cancel']);
    }

    public function index()
    {
        $count = fn (array $s) => ProductionBatch::whereIn('status', $s)->count();
        $stats = [
            'planned' => $count(['planned']),
            'floor'   => $count(['raw_issued', 'cutting']),
            'drying'  => $count(['drying']),
            'done'    => $count(['completed']),
        ];

        return view('production.batches.index', compact('stats'));
    }

    public function getData(Request $request)
    {
        $query = ProductionBatch::with(['productionOrder.item', 'productionOrder.salesOrder.customer']);
        $totalData = ProductionBatch::count();

        if ($request->filled('search.value')) {
            $s = $request->input('search.value');
            $query->where(fn ($q) => $q->where('batch_no', 'LIKE', "%{$s}%")
                ->orWhereHas('productionOrder', fn ($p) => $p->where('prd_number', 'LIKE', "%{$s}%")));
        }
        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }

        $totalFiltered = $query->count();
        $start = (int) $request->input('start', 0);
        $rows  = $query->latest('id')->offset($start)->limit((int) $request->input('length', 10))->get();

        $i = $start + 1;
        $data = $rows->map(fn ($b) => [
            'id'        => $i++,
            'batch'     => '<a href="' . route('production.batches.show', $b->id) . '" class="font-weight-bold">' . e($b->batch_no) . '</a>',
            'prd'       => e($b->productionOrder->prd_number ?? '—'),
            'product'   => e($b->productionOrder->item->name ?? '—'),
            'customer'  => e($b->productionOrder->salesOrder->customer->name ?? '—'),
            'date'      => $b->batch_date->format('Y-m-d'),
            'planned'   => number_format((float) $b->planned_qty, 3),
            'raw'       => number_format((float) $b->raw_qty_issued, 3),
            'actual'    => $b->actual_finished_qty === null ? '—' : number_format((float) $b->actual_finished_qty, 3),
            'status'    => $b->status_badge,
            'actions'   => '<a href="' . route('production.batches.show', $b->id) . '" class="btn btn-outline-info btn-sm" title="Open"><i class="fas fa-eye"></i></a>',
        ])->all();

        return response()->json([
            'draw' => (int) $request->input('draw'), 'recordsTotal' => $totalData, 'recordsFiltered' => $totalFiltered, 'data' => $data,
        ]);
    }

    public function show(Request $request, ProductionBatch $batch)
    {
        $batch->load([
            'productionOrder.item', 'productionOrder.rawItem', 'productionOrder.salesOrder.customer',
            'rawIssues.stockBatch.grn.purchaseOrder.supplier', 'rawIssues.stockBatch.storageLocation',
            'cuttingLogs' => fn ($q) => $q->orderBy('id'), 'cuttingLogs.cutShape', 'cuttingLogs.cutter', 'cuttingLogs.peeler',
        ]);

        $canCut = in_array($batch->status, ['raw_issued', 'cutting', 'drying'], true);
        $cutting = [
            'left'      => $this->cuttingService->rawLeft($batch),
            'employees' => $canCut ? Employee::where('status', true)->orderBy('name')->get(['id', 'name', 'designation']) : collect(),
            'shapes'    => $canCut ? CutShape::where('status', true)->orderBy('name')->get(['id', 'name']) : collect(),
            'can'       => $canCut,
        ];

        $preview = $batch->status === 'planned' ? $this->raw->preview($batch) : null;
        $showCost = $request->user()->hasRole('Admin');
        $activities = Activity::where('subject_type', ProductionBatch::class)->where('subject_id', $batch->id)
            ->with('causer')->latest()->limit(10)->get();

        return view('production.batches.show', compact('batch', 'preview', 'showCost', 'activities', 'cutting'));
    }

    public function issueRaw(Request $request, ProductionBatch $batch)
    {
        return $this->respondToAction(fn () => $this->raw->issue($batch, $request->user()), 'Raw fruit issued.');
    }

    public function cancel(ProductionReasonRequest $request, ProductionBatch $batch)
    {
        return $this->respondToAction(fn () => $this->raw->cancel($batch, $request->validated('reason'), $request->user()), "{$batch->batch_no} cancelled.");
    }
}
