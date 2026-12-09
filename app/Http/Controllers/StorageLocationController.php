<?php

namespace App\Http\Controllers;

use App\Models\StorageLocation;
use App\Services\CodeGenerator;
use App\Http\Requests\StoreStorageLocationRequest;
use App\Http\Requests\UpdateStorageLocationRequest;
use Illuminate\Http\Request;

class StorageLocationController extends Controller
{
    public function __construct()
    {
        $this->middleware(['auth', 'role:Admin']);
    }

    public function index()
    {
        return view('storage_locations.index');
    }

    public function getData(Request $request)
    {
        $query = StorageLocation::query();
        $totalData = $query->count();

        if ($request->filled('search.value')) {
            $search = $request->input('search.value');
            $query->where(function ($q) use ($search) {
                $q->where('location_code', 'LIKE', "%{$search}%")
                  ->orWhere('name', 'LIKE', "%{$search}%");
            });
        }

        $totalFiltered = $query->count();
        $start  = (int) $request->input('start', 0);
        $length = (int) $request->input('length', 10);
        $locations = $query->latest('id')->offset($start)->limit($length)->get();

        $typeLabels = [
            'cold_room'      => '<span class="badge badge-info px-2 py-1">Cold Room</span>',
            'dry_store'      => '<span class="badge badge-warning text-dark px-2 py-1">Dry Store</span>',
            'finished_goods' => '<span class="badge badge-success px-2 py-1">Finished Goods</span>',
        ];

        $data = [];
        $i = $start + 1;
        foreach ($locations as $l) {
            $statusBadge = $l->status
                ? '<span class="badge badge-success px-2 py-1">Active</span>'
                : '<span class="badge badge-secondary px-2 py-1">Inactive</span>';

            $actions = '<div class="btn-group btn-group-sm">'
                . '<button class="btn btn-outline-primary btn-sm btn-edit-location" data-id="' . $l->id . '" title="Edit"><i class="fas fa-edit"></i></button>'
                . '<button class="btn btn-outline-' . ($l->status ? 'warning' : 'success') . ' btn-sm btn-toggle-location" data-id="' . $l->id . '" title="' . ($l->status ? 'Deactivate' : 'Activate') . '">'
                . '<i class="fas fa-' . ($l->status ? 'ban' : 'check') . '"></i></button>'
                . '</div>';

            $data[] = [
                'id'            => $i++,
                'location_code' => '<span class="badge badge-light border font-weight-bold">' . e($l->location_code) . '</span>',
                'name'          => e($l->name),
                'type'          => $typeLabels[$l->type] ?? e($l->type),
                'description'   => e($l->description ?? '—'),
                'status'        => $statusBadge,
                'actions'       => $actions,
            ];
        }

        return response()->json([
            'draw'            => (int) $request->input('draw'),
            'recordsTotal'    => $totalData,
            'recordsFiltered' => $totalFiltered,
            'data'            => $data,
        ]);
    }

    public function store(StoreStorageLocationRequest $request)
    {
        $location = StorageLocation::create(array_merge(
            $request->validated(),
            ['location_code' => CodeGenerator::next('LOC')]
        ));

        return response()->json(['success' => true, 'message' => 'Storage location added.', 'location' => $location]);
    }

    public function editData($id)
    {
        return response()->json(StorageLocation::findOrFail($id));
    }

    public function update(UpdateStorageLocationRequest $request, $id)
    {
        StorageLocation::findOrFail($id)->update($request->validated());

        return response()->json(['success' => true, 'message' => 'Storage location updated.']);
    }

    public function toggleStatus($id)
    {
        $location = StorageLocation::findOrFail($id);

        if ($location->status) {
            $refs = $location->grns()->count() + $location->stockBatches()->count() + $location->stockTransactions()->count();
            if ($refs > 0) {
                return response()->json([
                    'success' => false,
                    'message' => "Cannot deactivate: this location is referenced by {$refs} GRN/stock record(s).",
                ], 422);
            }
        }

        $location->update(['status' => !$location->status]);
        $label = $location->status ? 'activated' : 'deactivated';
        return response()->json(['success' => true, 'message' => "Storage location {$label}."]);
    }
}