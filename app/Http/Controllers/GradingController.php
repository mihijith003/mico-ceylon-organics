<?php

namespace App\Http\Controllers;

use App\Http\Requests\FinalizeGradingRequest;
use App\Http\Requests\ProductionReasonRequest;
use App\Http\Requests\SaveGradingRequest;
use App\Models\BatchGrading;
use App\Models\Grade;
use App\Models\Item;
use App\Models\ProductionBatch;
use App\Services\GradingService;
use Illuminate\Http\Request;

class GradingController extends Controller
{
    public function __construct(private GradingService $grading)
    {
        $this->middleware(['auth', 'role:Admin|Production Staff']);
        $this->middleware('role:Admin')->only('reopen');
    }

    public function index()
    {
        $grades = Grade::orderBy('sort_order')->orderBy('code')->get(['id', 'code', 'name']);
        $fruits = Item::whereIn('id', \App\Models\SalesProductionOrder::query()->select('raw_item_id'))->orderBy('name')->get(['id', 'name']);

        return view('production.gradings.index', compact('grades', 'fruits'));
    }

    public function getData(Request $request)
    {
        $base = BatchGrading::query();
        $totalData = (clone $base)->count();

        $query = BatchGrading::with(['batch.productionOrder.item', 'batch.productionOrder.rawItem', 'lines.grade']);
        if ($request->filled('search.value')) {
            $s = $request->input('search.value');
            $query->whereHas('batch', fn ($b) => $b->where('batch_no', 'LIKE', "%{$s}%"));
        }
        if ($request->filled('from')) {
            $query->whereDate('graded_at', '>=', $request->input('from'));
        }
        if ($request->filled('to')) {
            $query->whereDate('graded_at', '<=', $request->input('to'));
        }
        if ($request->filled('raw_item_id')) {
            $query->whereHas('batch.productionOrder', fn ($p) => $p->where('raw_item_id', $request->input('raw_item_id')));
        }
        if ($request->filled('grade_id')) {
            $query->whereHas('lines', fn ($l) => $l->where('grade_id', $request->input('grade_id')));
        }
        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }

        $totalFiltered = $query->count();
        $start = (int) $request->input('start', 0);
        $rows  = $query->latest('graded_at')->latest('id')->offset($start)->limit((int) $request->input('length', 10))->get();

        $i = $start + 1;
        $data = $rows->map(function (BatchGrading $g) use (&$i) {
            $graded = (float) $g->lines->sum('qty');
            $reject = (float) $g->lines->filter(fn ($l) => $l->grade->is_reject)->sum('qty');
            $mix = $g->lines->sortBy(fn ($l) => $l->grade->sort_order)
                ->map(fn ($l) => e($l->grade->code) . ' ' . rtrim(rtrim(number_format((float) $l->qty, 3), '0'), '.'))->implode(' · ');

            return [
                'id'      => $i++,
                'batch'   => '<a href="' . route('production.batches.show', $g->production_batch_id) . '" class="font-weight-bold">' . e($g->batch->batch_no) . '</a>',
                'product' => e($g->batch->productionOrder->item->name ?? '—'),
                'fruit'   => e($g->batch->productionOrder->rawItem->name ?? '—'),
                'date'    => $g->graded_at->format('Y-m-d H:i'),
                'dried'   => number_format((float) $g->total_dried_qty, 3),
                'graded'  => number_format($graded, 3),
                'mix'     => $mix ?: '—',
                'reject'  => $graded > 0 ? number_format($reject / $graded * 100, 1) . '%' : '—',
                'status'  => $g->isFinalized() ? '<span class="badge badge-success px-2 py-1">Finalized</span>' : '<span class="badge badge-warning px-2 py-1">Draft</span>',
                'actions' => '<a href="' . route('production.batches.show', $g->production_batch_id) . '" class="btn btn-outline-info btn-sm" title="Open batch"><i class="fas fa-eye"></i></a>',
            ];
        })->all();

        return response()->json([
            'draw' => (int) $request->input('draw'), 'recordsTotal' => $totalData, 'recordsFiltered' => $totalFiltered, 'data' => $data,
        ]);
    }

    public function save(SaveGradingRequest $request, ProductionBatch $batch)
    {
        return $this->respondToAction(fn () => $this->grading->save($batch, $request->validated(), $request->user()), 'Grading saved as a draft.');
    }

    public function finalize(FinalizeGradingRequest $request, ProductionBatch $batch)
    {
        return $this->respondToAction(fn () => $this->grading->finalize($batch, $request->validated(), $request->user()), 'Grading finalized.');
    }

    public function reopen(ProductionReasonRequest $request, BatchGrading $grading)
    {
        return $this->respondToAction(fn () => $this->grading->reopen($grading, $request->validated('reason'), $request->user()), 'Grading reopened.');
    }
}
