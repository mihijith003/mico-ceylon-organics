<?php

namespace App\Http\Controllers;

use App\Models\GrnItem;
use App\Models\StockBatch;
use App\Models\Uom;
use App\Http\Requests\StoreUomRequest;
use App\Http\Requests\UpdateUomRequest;
use Illuminate\Http\Request;

class UomController extends Controller
{
    public function __construct()
    {
        $this->middleware(['auth', 'role:Admin']);
    }

    public function index()
    {
        return view('uoms.index');
    }

    public function getData(Request $request)
    {
        $query = Uom::query();
        $totalData = $query->count();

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
        $uoms   = $query->latest('id')->offset($start)->limit($length)->get();

        $data = [];
        $i = $start + 1;
        foreach ($uoms as $u) {
            $statusBadge = $u->status
                ? '<span class="badge badge-success px-2 py-1">Active</span>'
                : '<span class="badge badge-secondary px-2 py-1">Inactive</span>';

            $actions = '<div class="btn-group btn-group-sm">'
                . '<button class="btn btn-outline-primary btn-sm btn-edit-uom" data-id="' . $u->id . '" title="Edit"><i class="fas fa-edit"></i></button>'
                . '<button class="btn btn-outline-' . ($u->status ? 'warning' : 'success') . ' btn-sm btn-toggle-uom" data-id="' . $u->id . '" title="' . ($u->status ? 'Deactivate' : 'Activate') . '">'
                . '<i class="fas fa-' . ($u->status ? 'ban' : 'check') . '"></i></button>'
                . '</div>';

            $data[] = [
                'id'      => $i++,
                'code'    => '<span class="badge badge-light border font-weight-bold">' . e($u->code) . '</span>',
                'name'    => e($u->name),
                'status'  => $statusBadge,
                'actions' => $actions,
            ];
        }

        return response()->json([
            'draw'            => (int) $request->input('draw'),
            'recordsTotal'    => $totalData,
            'recordsFiltered' => $totalFiltered,
            'data'            => $data,
        ]);
    }

    public function store(StoreUomRequest $request)
    {
        $uom = Uom::create($request->validated());

        return response()->json(['success' => true, 'message' => 'UOM added.', 'uom' => $uom]);
    }

    public function editData($id)
    {
        return response()->json(Uom::findOrFail($id));
    }

    public function update(UpdateUomRequest $request, $id)
    {
        Uom::findOrFail($id)->update($request->validated());

        return response()->json(['success' => true, 'message' => 'UOM updated.']);
    }

    public function toggleStatus($id)
    {
        $uom = Uom::findOrFail($id);

        if ($uom->status) {
            $stock = StockBatch::where('uom_id', $uom->id)->count() + GrnItem::where('uom_id', $uom->id)->count();
            if ($stock > 0) {
                return response()->json([
                    'success' => false,
                    'message' => "Cannot deactivate: this UOM is used by {$stock} stock/GRN record(s).",
                ], 422);
            }

            $linked = $uom->items()->count();
            if ($linked > 0) {
                return response()->json([
                    'success' => false,
                    'message' => "Cannot deactivate: {$linked} item(s) use this UOM.",
                ], 422);
            }
        }

        $uom->update(['status' => !$uom->status]);
        $label = $uom->status ? 'activated' : 'deactivated';
        return response()->json(['success' => true, 'message' => "UOM {$label}."]);
    }
}