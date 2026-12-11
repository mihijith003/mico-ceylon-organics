<?php

namespace App\Http\Controllers;

use App\Models\VehicleInspectionChecklistItem;
use Illuminate\Http\Request;

class VehicleInspectionChecklistController extends Controller
{
    public function __construct()
    {
        $this->middleware(['auth', 'role:Admin']);
    }

    public function index()
    {
        return view('vehicle_inspections.checklist_index');
    }

    public function getData(Request $request)
    {
        $query = VehicleInspectionChecklistItem::query();
        $totalData = VehicleInspectionChecklistItem::count();

        if ($request->filled('search.value')) {
            $search = $request->input('search.value');
            $query->where('name', 'LIKE', "%{$search}%")
                  ->orWhere('description', 'LIKE', "%{$search}%");
        }

        $totalFiltered = $query->count();
        $start  = (int) $request->input('start', 0);
        $length = (int) $request->input('length', 25);
        $items  = $query->orderBy('sort_order')->orderBy('id')->offset($start)->limit($length)->get();

        $data = [];
        foreach ($items as $c) {
            $statusBadge = $c->status
                ? '<span class="badge badge-success px-2 py-1">Active</span>'
                : '<span class="badge badge-secondary px-2 py-1">Inactive</span>';

            $criticalBadge = $c->is_critical
                ? '<span class="badge badge-danger px-2 py-1">Critical</span>'
                : '<span class="badge badge-light border px-2 py-1">Standard</span>';

            $actions = '<div class="btn-group btn-group-sm">'
                . '<button class="btn btn-outline-primary btn-sm btn-edit-chk" data-id="' . $c->id . '" title="Edit"><i class="fas fa-edit"></i></button>'
                . '<button class="btn btn-outline-' . ($c->status ? 'warning' : 'success') . ' btn-sm btn-toggle-chk" data-id="' . $c->id . '" title="' . ($c->status ? 'Deactivate' : 'Activate') . '">'
                . '<i class="fas fa-' . ($c->status ? 'ban' : 'check') . '"></i></button>'
                . '</div>';

            $data[] = [
                'sort_order'  => $c->sort_order,
                'name'        => e($c->name),
                'description' => e($c->description ?? '—'),
                'is_critical' => $criticalBadge,
                'status'      => $statusBadge,
                'actions'     => $actions,
            ];
        }

        return response()->json([
            'draw'            => (int) $request->input('draw'),
            'recordsTotal'    => $totalData,
            'recordsFiltered' => $totalFiltered,
            'data'            => $data,
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'sort_order'  => 'required|integer|min:0|max:999',
            'name'        => 'required|string|max:200',
            'description' => 'nullable|string|max:1000',
            'is_critical' => 'nullable|boolean',
        ]);
        $data['is_critical'] = $request->boolean('is_critical');

        $item = VehicleInspectionChecklistItem::create($data);

        return response()->json(['success' => true, 'message' => 'Checklist item added.', 'item' => $item]);
    }

    public function editData($id)
    {
        return response()->json(VehicleInspectionChecklistItem::findOrFail($id));
    }

    public function update(Request $request, $id)
    {
        $data = $request->validate([
            'sort_order'  => 'required|integer|min:0|max:999',
            'name'        => 'required|string|max:200',
            'description' => 'nullable|string|max:1000',
            'is_critical' => 'nullable|boolean',
        ]);
        $data['is_critical'] = $request->boolean('is_critical');

        VehicleInspectionChecklistItem::findOrFail($id)->update($data);

        return response()->json(['success' => true, 'message' => 'Checklist item updated.']);
    }

    public function toggleStatus($id)
    {
        $item = VehicleInspectionChecklistItem::findOrFail($id);
        $item->update(['status' => ! $item->status]);
        $label = $item->status ? 'activated' : 'deactivated';

        return response()->json(['success' => true, 'message' => "Checklist item {$label}."]);
    }
}
