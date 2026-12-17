<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProductionReasonRequest;
use App\Models\CutShape;
use App\Models\Employee;
use App\Models\ProductionBatch;
use App\Http\Requests\CompleteBatchRequest;
use App\Models\Dryer;
use App\Models\StorageLocation;
use App\Services\BatchCompletionService;
use App\Services\CuttingService;
use App\Models\Grade;
use App\Services\DryingService;
use App\Services\GradingService;
use App\Services\TemperatureService;
use App\Services\RawIssueService;
use Illuminate\Http\Request;
use Spatie\Activitylog\Models\Activity;

class ProductionBatchController extends Controller
{
    public function __construct(private RawIssueService $raw, private CuttingService $cuttingService, private DryingService $drying, private BatchCompletionService $completion, private GradingService $gradingService)
    {
        $this->middleware(['auth', 'role:Admin|Production Staff']);
        // Issuing and cancelling touch stock: Admin only.
        $this->middleware('role:Admin')->only(['issueRaw', 'cancel', 'complete']);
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

        $batch->load(['dryingRuns' => fn ($q) => $q->orderBy('id'), 'dryingRuns.dryer', 'dryingRuns.loadedBy', 'dryingRuns.unloadedBy', 'finishedStockBatch']);
        $batch->dryingRuns->each->loadCount(['temperatureLogs', 'temperatureLogs as out_of_range_count' => fn ($q) => $q->where('is_out_of_range', true)]);

        $canDry = in_array($batch->status, ['cutting', 'drying'], true);
        $toLoad = $this->drying->availableToLoad($batch);
        $drying = [
            'can'       => $canDry,
            'to_load'   => $toLoad,
            'dryers'    => $canDry ? Dryer::where('is_active', true)->where('status', 'available')->whereDoesntHave('openRun')->orderBy('dryer_code')->get(['id', 'dryer_code', 'name', 'capacity_kg']) : collect(),
            'standing'  => $batch->dryingRuns->where('status', 'running')->mapWithKeys(fn ($r) => [$r->id => app(TemperatureService::class)->standing($r)]),
        ];
        $blocker = $this->completion->blocker($batch);
        $completion = [
            'blocker'   => $blocker,
            'suggested' => $this->completion->suggestedQty($batch),
            'locations' => $blocker === null ? StorageLocation::where('status', true)->where('type', 'finished_goods')->orderBy('name')->get(['id', 'name']) : collect(),
            'raw_cost'  => round((float) $batch->rawIssues->sum(fn ($i) => (float) $i->qty * (float) $i->unit_cost), 2),
        ];
        $grading = $batch->grading()->with(['lines.grade', 'lines.stockBatch', 'gradedBy'])->first();
        $gradingBlocker = $batch->status === 'drying' ? $this->gradingService->blocker($batch) : null;
        $canGrade = $batch->status === 'drying' && $gradingBlocker === null && (! $grading || ! $grading->isFinalized());
        $gradingData = [
            'grading'   => $grading,
            'blocker'   => $gradingBlocker,
            'can_edit'  => $canGrade,
            'finalized' => (bool) $grading?->isFinalized(),
            'grades'    => Grade::where('status', true)->orderBy('sort_order')->orderBy('code')->get(),
            'employees' => $canGrade ? Employee::where('status', true)->orderBy('name')->get(['id', 'name']) : collect(),
            'my_employee' => Employee::where('user_id', $request->user()->id)->value('id'),
            'figures'   => $this->gradingService->figures($batch, $grading),
        ];
        if ($drying['can'] || $batch->dryingRuns->isNotEmpty()) {
            $cutting['employees'] = $cutting['employees']->isNotEmpty() ? $cutting['employees'] : Employee::where('status', true)->orderBy('name')->get(['id', 'name', 'designation']);
        }

        $preview = $batch->status === 'planned' ? $this->raw->preview($batch) : null;
        $showCost = $request->user()->hasRole('Admin');
        $activities = Activity::where('subject_type', ProductionBatch::class)->where('subject_id', $batch->id)
            ->with('causer')->latest()->limit(10)->get();

        return view('production.batches.show', compact('batch', 'preview', 'showCost', 'activities', 'cutting', 'drying', 'completion', 'gradingData'));
    }

    public function issueRaw(Request $request, ProductionBatch $batch)
    {
        return $this->respondToAction(fn () => $this->raw->issue($batch, $request->user()), 'Raw fruit issued.');
    }

    public function complete(CompleteBatchRequest $request, ProductionBatch $batch)
    {
        return $this->respondToAction(fn () => $this->completion->complete($batch, $request->validated(), $request->user()), "{$batch->batch_no} completed.");
    }

    public function cancel(ProductionReasonRequest $request, ProductionBatch $batch)
    {
        return $this->respondToAction(fn () => $this->raw->cancel($batch, $request->validated('reason'), $request->user()), "{$batch->batch_no} cancelled.");
    }
}
