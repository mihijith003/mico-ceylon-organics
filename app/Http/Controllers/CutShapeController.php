<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreCutShapeRequest;
use App\Http\Requests\UpdateCutShapeRequest;
use App\Models\CutShape;
use App\Services\CodeGenerator;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CutShapeController extends Controller
{
    public function __construct()
    {
        $this->middleware(['auth', 'role:Admin']);
    }

    public function index()
    {
        return view('cut_shapes.index');
    }

    public function getData(Request $request)
    {
        $query = CutShape::query();
        $totalData = CutShape::count();

        if ($request->filled('search.value')) {
            $search = $request->input('search.value');
            $query->where(function ($q) use ($search) {
                $q->where('code', 'LIKE', "%{$search}%")
                  ->orWhere('name', 'LIKE', "%{$search}%");
            });
        }

        $totalFiltered = $query->count();
        $start  = (int) $request->input('start', 0);
        $length = (int) $request->input('length', 10);
        $rows   = $query->orderBy('code')->offset($start)->limit($length)->get();

        $data = [];
        $i = $start + 1;
        foreach ($rows as $s) {
            $data[] = [
                'id'          => $i++,
                'code'        => '<span class="badge badge-light border font-weight-bold">' . e($s->code) . '</span>',
                'name'        => e($s->name),
                'description' => e($s->description ?? '—'),
                'status'      => $this->activeBadge($s->status),
                'actions'     => $this->rowActions($s->id, $s->status),
            ];
        }

        return response()->json([
            'draw'            => (int) $request->input('draw'),
            'recordsTotal'    => $totalData,
            'recordsFiltered' => $totalFiltered,
            'data'            => $data,
        ]);
    }

    public function store(StoreCutShapeRequest $request)
    {
        DB::transaction(fn () => CutShape::create(
            $request->validated() + ['code' => CodeGenerator::next('SHP')]
        ));

        return response()->json(['success' => true, 'message' => 'Cut shape added.']);
    }

    public function editData($id)
    {
        return response()->json(CutShape::findOrFail($id));
    }

    public function update(UpdateCutShapeRequest $request, $id)
    {
        CutShape::findOrFail($id)->update($request->validated());

        return response()->json(['success' => true, 'message' => 'Cut shape updated.']);
    }

    public function toggleStatus($id)
    {
        $shape = CutShape::findOrFail($id);

        if ($shape->status && $shape->isInOpenWork()) {
            return response()->json([
                'success' => false,
                'message' => 'Cannot deactivate: this shape is used by unfinished cutting work.',
            ], 422);
        }

        $shape->update(['status' => ! $shape->status]);
        $label = $shape->status ? 'activated' : 'deactivated';

        return response()->json(['success' => true, 'message' => "Cut shape {$label}."]);
    }
}
