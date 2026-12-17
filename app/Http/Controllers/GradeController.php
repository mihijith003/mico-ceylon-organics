<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreGradeRequest;
use App\Http\Requests\UpdateGradeRequest;
use App\Models\Grade;
use Illuminate\Http\Request;

class GradeController extends Controller
{
    public function __construct()
    {
        $this->middleware(['auth', 'role:Admin']);
    }

    public function index()
    {
        return view('grades.index');
    }

    public function getData(Request $request)
    {
        $query = Grade::query();
        $totalData = Grade::count();

        if ($request->filled('search.value')) {
            $search = $request->input('search.value');
            $query->where(fn ($q) => $q->where('code', 'LIKE', "%{$search}%")->orWhere('name', 'LIKE', "%{$search}%"));
        }

        $totalFiltered = $query->count();
        $start  = (int) $request->input('start', 0);
        $length = (int) $request->input('length', 10);
        $rows   = $query->orderBy('sort_order')->orderBy('code')->offset($start)->limit($length)->get();

        $i = $start + 1;
        $data = $rows->map(fn (Grade $g) => [
            'id'          => $i++,
            'code'        => '<span class="badge badge-light border font-weight-bold">' . e($g->code) . '</span>',
            'name'        => e($g->name),
            'description' => e($g->description ?? '—'),
            'type'        => $g->is_reject
                ? '<span class="badge badge-danger px-2 py-1">Reject (waste)</span>'
                : '<span class="badge badge-primary px-2 py-1">Sellable</span>',
            'sort_order'  => (int) $g->sort_order,
            'status'      => $this->activeBadge($g->status),
            'actions'     => $this->rowActions($g->id, $g->status),
        ])->all();

        return response()->json([
            'draw'            => (int) $request->input('draw'),
            'recordsTotal'    => $totalData,
            'recordsFiltered' => $totalFiltered,
            'data'            => $data,
        ]);
    }

    public function store(StoreGradeRequest $request)
    {
        Grade::create($request->gradeData() + ['status' => true]);

        return response()->json(['success' => true, 'message' => 'Grade added.']);
    }

    public function editData($id)
    {
        $grade = Grade::findOrFail($id);

        return response()->json($grade->toArray() + ['type' => $grade->is_reject ? 'reject' : 'sellable']);
    }

    public function update(UpdateGradeRequest $request, $id)
    {
        $grade = Grade::findOrFail($id);
        $data  = $request->gradeData();

        // Once a grade has been used, its code and type are part of the records: only wording and order can change.
        $changesIdentity = $data['code'] !== $grade->code
            || (bool) $data['is_reject'] !== (bool) $grade->is_reject;
        if ($changesIdentity && $grade->isReferenced()) {
            return response()->json([
                'success' => false,
                'message' => "{$grade->code} has already been used in gradings, stock or orders, so its code and type cannot be changed. Name, description and order can.",
            ], 422);
        }

        $grade->update($data);

        return response()->json(['success' => true, 'message' => 'Grade updated.']);
    }

    /** Grades are never deleted: switching one off hides it from new gradings and orders but keeps the history. */
    public function toggleStatus($id)
    {
        $grade = Grade::findOrFail($id);

        if ($grade->status && $grade->isInOpenWork()) {
            return response()->json([
                'success' => false,
                'message' => 'Cannot deactivate: this grade is used by a draft grading or an unfinished sales order.',
            ], 422);
        }

        $grade->update(['status' => ! $grade->status]);
        $label = $grade->status ? 'activated' : 'deactivated';

        return response()->json(['success' => true, 'message' => "Grade {$label}."]);
    }
}
