<?php

namespace App\Http\Controllers;
use Barryvdh\DomPDF\Facade\Pdf;
use App\Http\Requests\LoadDryerRequest;
use App\Http\Requests\ProductionReasonRequest;
use App\Http\Requests\UnloadDryerRequest;
use App\Models\Dryer;
use App\Models\DryingRun;
use App\Models\ProductionBatch;
use App\Services\CapacityWarning;
use App\Services\DryingService;
use App\Services\TemperatureService;
use Illuminate\Http\Request;
use RuntimeException;

class DryingRunController extends Controller
{
    public function __construct(private DryingService $drying, private TemperatureService $temperatures)
    {
        $this->middleware(['auth', 'role:Admin|Production Staff']);
        $this->middleware('role:Admin')->only('abort');
    }

    public function printReport(ProductionBatch $batch)
{
    $batch->load('productionOrder.item');
    $runs = $batch->dryingRuns()->where('status', '!=', 'aborted')->orderBy('id')
        ->with(['dryer', 'loadedBy', 'temperatureLogs' => fn ($q) => $q->orderBy('recorded_at'), 'temperatureLogs.employee'])->get();

    return Pdf::loadView('production.batches.dryer_report', compact('batch', 'runs'))
        ->setPaper('a4', 'portrait')->stream('dryer-report-' . $batch->batch_no . '.pdf');
}
    public function index()
    {
        $dryers = Dryer::where('is_active', true)->orderBy('dryer_code')
            ->with(['openRun.productionBatch.productionOrder.item', 'openRun.temperatureLogs'])->get();

        $standing = [];
        foreach ($dryers as $d) {
            if ($d->openRun) {
                $standing[$d->id] = $this->temperatures->standing($d->openRun);
            }
        }
        $stats = [
            'in_use' => $dryers->whereNotNull('openRun')->count(),
            'active' => $dryers->count(),
            'loaded' => (float) $dryers->sum(fn ($d) => (float) ($d->openRun->loaded_qty ?? 0)),
        ];

        return view('production.drying.index', compact('dryers', 'standing', 'stats'));
    }

    public function getData(Request $request)
    {
        $query = DryingRun::with(['dryer', 'productionBatch.productionOrder.item', 'loadedBy'])->withCount(['temperatureLogs', 'temperatureLogs as out_of_range_count' => fn ($q) => $q->where('is_out_of_range', true)]);
        $totalData = DryingRun::count();

        if ($request->filled('search.value')) {
            $s = $request->input('search.value');
            $query->whereHas('productionBatch', fn ($b) => $b->where('batch_no', 'LIKE', "%{$s}%"));
        }
        foreach (['status', 'dryer_id'] as $f) {
            if ($request->filled($f)) {
                $query->where($f, $request->input($f));
            }
        }
        if ($request->filled('from')) {
            $query->whereDate('loaded_at', '>=', $request->input('from'));
        }
        if ($request->filled('to')) {
            $query->whereDate('loaded_at', '<=', $request->input('to'));
        }

        $totalFiltered = $query->count();
        $start = (int) $request->input('start', 0);
        $rows  = $query->latest('id')->offset($start)->limit((int) $request->input('length', 10))->get();

        $badge = ['running' => 'warning text-dark', 'completed' => 'success', 'aborted' => 'dark'];
        $i = $start + 1;
        $data = $rows->map(fn ($r) => [
            'id'      => $i++,
            'dryer'   => e($r->dryer->dryer_code ?? '—'),
            'batch'   => '<a href="' . route('production.batches.show', $r->production_batch_id) . '" class="font-weight-bold">' . e($r->productionBatch->batch_no ?? '—') . '</a>',
            'product' => e($r->productionBatch->productionOrder->item->name ?? '—'),
            'loaded'  => $r->loaded_at->format('Y-m-d H:i'),
            'unloaded' => $r->unloaded_at?->format('Y-m-d H:i') ?? '—',
            'loaded_qty' => number_format((float) $r->loaded_qty, 3),
            'dried'   => $r->dried_qty_out === null ? '—' : number_format((float) $r->dried_qty_out, 3),
            'readings' => $r->temperature_logs_count . ($r->out_of_range_count ? ' <span class="badge badge-danger">' . $r->out_of_range_count . ' out of range</span>' : ''),
            'status'  => '<span class="badge badge-' . $badge[$r->status] . ' px-2 py-1">' . e(ucfirst($r->status)) . '</span>',
        ])->all();

        return response()->json([
            'draw' => (int) $request->input('draw'), 'recordsTotal' => $totalData, 'recordsFiltered' => $totalFiltered, 'data' => $data,
        ]);
    }

    public function load(LoadDryerRequest $request, ProductionBatch $batch)
    {
        try {
            $this->drying->load($batch, $request->validated(), $request->user());
        } catch (CapacityWarning $e) {
            return response()->json(['success' => false, 'needs_confirm' => true, 'message' => $e->getMessage()], 422);
        } catch (RuntimeException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }

        return response()->json(['success' => true, 'message' => 'Loaded into the dryer.']);
    }

    public function unload(UnloadDryerRequest $request, DryingRun $run)
    {
        return $this->respondToAction(fn () => $this->drying->unload($run, $request->validated(), $request->user()), 'Dryer unloaded.');
    }

    public function abort(ProductionReasonRequest $request, DryingRun $run)
    {
        return $this->respondToAction(fn () => $this->drying->abort($run, $request->validated('reason'), $request->user()), 'Drying run aborted.');
    }
}
