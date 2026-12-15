<?php

namespace App\Http\Controllers;

use App\Http\Requests\CorrectCuttingTimesRequest;
use App\Http\Requests\FinishCuttingRequest;
use App\Http\Requests\StartCuttingRequest;
use App\Models\CuttingLog;
use App\Models\ProductionBatch;
use App\Services\CuttingService;
use Carbon\Carbon;
use Illuminate\Http\Request;

class CuttingLogController extends Controller
{
    public function __construct(private CuttingService $cutting)
    {
        $this->middleware(['auth', 'role:Admin|Production Staff']);
        $this->middleware('role:Admin')->only('correct');
    }

    public function index()
    {
        $stats = [
            'open'     => CuttingLog::whereNull('ended_at')->count(),
            'today'    => CuttingLog::whereDate('started_at', today())->count(),
            'out_today' => (float) CuttingLog::whereDate('ended_at', today())->sum('qty_out'),
        ];

        return view('production.cutting.index', compact('stats'));
    }

    public function getData(Request $request)
    {
        $query = CuttingLog::with(['productionBatch.productionOrder.item', 'cutShape', 'cutter', 'peeler']);
        $totalData = CuttingLog::count();

        if ($request->filled('search.value')) {
            $s = $request->input('search.value');
            $query->where(fn ($q) => $q->whereHas('productionBatch', fn ($b) => $b->where('batch_no', 'LIKE', "%{$s}%"))
                ->orWhereHas('cutter', fn ($e) => $e->where('name', 'LIKE', "%{$s}%"))
                ->orWhereHas('peeler', fn ($e) => $e->where('name', 'LIKE', "%{$s}%")));
        }
        if ($request->input('state') === 'open') {
            $query->whereNull('ended_at');
        } elseif ($request->input('state') === 'finished') {
            $query->whereNotNull('ended_at');
        }
        if ($request->filled('cut_shape_id')) {
            $query->where('cut_shape_id', $request->input('cut_shape_id'));
        }
        if ($request->filled('employee_id')) {
            $e = $request->input('employee_id');
            $query->where(fn ($q) => $q->where('cutter_employee_id', $e)->orWhere('peeler_employee_id', $e));
        }
        if ($request->filled('from')) {
            $query->whereDate('started_at', '>=', $request->input('from'));
        }
        if ($request->filled('to')) {
            $query->whereDate('started_at', '<=', $request->input('to'));
        }

        $totalFiltered = $query->count();
        $start = (int) $request->input('start', 0);
        $rows  = $query->latest('id')->offset($start)->limit((int) $request->input('length', 10))->get();

        $i = $start + 1;
        $data = $rows->map(fn ($l) => [
            'id'      => $i++,
            'batch'   => '<a href="' . route('production.batches.show', $l->production_batch_id) . '" class="font-weight-bold">' . e($l->productionBatch->batch_no ?? '—') . '</a>',
            'product' => e($l->productionBatch->productionOrder->item->name ?? '—'),
            'shape'   => e($l->cutShape->name ?? '—'),
            'cutter'  => e($l->cutter->name ?? '—'),
            'peeler'  => e($l->peeler->name ?? '—'),
            'started' => $l->started_at->format('Y-m-d H:i'),
            'ended'   => $l->ended_at?->format('Y-m-d H:i') ?? '<span class="badge badge-warning text-dark">Cutting</span>',
            'qty_in'  => number_format((float) $l->qty_in, 3),
            'qty_out' => $l->qty_out === null ? '—' : number_format((float) $l->qty_out, 3),
            'waste'   => $l->waste_qty === null ? '—' : number_format((float) $l->waste_qty, 3),
        ])->all();

        return response()->json([
            'draw' => (int) $request->input('draw'), 'recordsTotal' => $totalData, 'recordsFiltered' => $totalFiltered, 'data' => $data,
        ]);
    }

    public function start(StartCuttingRequest $request, ProductionBatch $batch)
    {
        return $this->respondToAction(fn () => $this->cutting->start($batch, $request->validated(), $request->user()), 'Cutting started.');
    }

    public function finish(FinishCuttingRequest $request, CuttingLog $log)
    {
        return $this->respondToAction(fn () => $this->cutting->finish($log, $request->validated(), $request->user()), 'Cutting finished.');
    }

    public function correct(CorrectCuttingTimesRequest $request, CuttingLog $log)
    {
        $v = $request->validated();

        return $this->respondToAction(fn () => $this->cutting->correctTimes(
            $log, Carbon::parse($v['started_at']), ! empty($v['ended_at']) ? Carbon::parse($v['ended_at']) : null, $v['reason'], $request->user()
        ), 'Times corrected.');
    }
}
