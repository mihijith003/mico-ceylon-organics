<?php

namespace App\Http\Controllers;

use App\Models\Supplier;
use App\Services\CodeGenerator;
use App\Http\Requests\StoreSupplierRequest;
use App\Http\Requests\UpdateSupplierRequest;
use Illuminate\Http\Request;

class SupplierController extends Controller
{
    public function __construct()
    {
        $this->middleware(['auth', 'role:Admin']);
    }

    public function index()
    {
        return view('suppliers.index');
    }

    public function getData(Request $request)
    {
        $query = Supplier::query();

        $totalData = $query->count();

        if ($request->filled('search.value')) {
            $search = $request->input('search.value');
            $query->where(function ($q) use ($search) {
                $q->where('supplier_code', 'LIKE', "%{$search}%")
                  ->orWhere('name', 'LIKE', "%{$search}%")
                  ->orWhere('contact_person', 'LIKE', "%{$search}%")
                  ->orWhere('email', 'LIKE', "%{$search}%")
                  ->orWhere('city', 'LIKE', "%{$search}%");
            });
        }

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        $totalFiltered = $query->count();
        $start  = (int) $request->input('start', 0);
        $length = (int) $request->input('length', 10);

        $suppliers = $query->latest('id')->offset($start)->limit($length)->get();

        $data = [];
        $i = $start + 1;
        foreach ($suppliers as $s) {
            $statusBadge = $s->status
                ? '<span class="badge badge-success px-2 py-1">Active</span>'
                : '<span class="badge badge-secondary px-2 py-1">Inactive</span>';

            $actions = '<div class="btn-group btn-group-sm">'
                . '<button class="btn btn-outline-info btn-sm btn-view-supplier" data-id="' . $s->id . '" title="View"><i class="fas fa-eye"></i></button>'
                . '<button class="btn btn-outline-primary btn-sm btn-edit-supplier" data-id="' . $s->id . '" title="Edit"><i class="fas fa-edit"></i></button>'
                . '<button class="btn btn-outline-' . ($s->status ? 'warning' : 'success') . ' btn-sm btn-toggle-supplier" data-id="' . $s->id . '" title="' . ($s->status ? 'Deactivate' : 'Activate') . '">'
                . '<i class="fas fa-' . ($s->status ? 'ban' : 'check') . '"></i></button>'
                . '</div>';

            $data[] = [
                'id'             => $i++,
                'supplier_code'  => '<span class="badge badge-light border font-weight-bold">' . e($s->supplier_code) . '</span>',
                'name'           => e($s->name),
                'contact_person' => e($s->contact_person ?? '—'),
                'email'          => e($s->email ?? '—'),
                'phone'          => e($s->phone ?? $s->mobile ?? '—'),
                'city'           => e($s->city ?? '—'),
                'status'         => $statusBadge,
                'actions'        => $actions,
            ];
        }

        return response()->json([
            'draw'            => (int) $request->input('draw'),
            'recordsTotal'    => $totalData,
            'recordsFiltered' => $totalFiltered,
            'data'            => $data,
        ]);
    }

    public function store(StoreSupplierRequest $request)
    {
        $supplier = Supplier::create(array_merge(
            $request->validated(),
            ['supplier_code' => CodeGenerator::next('SUP')]
        ));

        return response()->json(['success' => true, 'message' => 'Supplier added successfully.', 'supplier' => $supplier]);
    }

    public function show($id)
    {
        $supplier = Supplier::withCount('supplierItems')->findOrFail($id);
        return response()->json($supplier);
    }

    public function editData($id)
    {
        $supplier = Supplier::findOrFail($id);
        return response()->json($supplier);
    }

    public function update(UpdateSupplierRequest $request, $id)
    {
        $supplier = Supplier::findOrFail($id);
        $supplier->update($request->validated());

        return response()->json(['success' => true, 'message' => 'Supplier updated successfully.']);
    }

    public function toggleStatus($id)
    {
        $supplier = Supplier::findOrFail($id);

        if ($supplier->status) {
            $activePos = $supplier->purchaseOrders()->where('status', '!=', 'cancelled')->count();
            if ($activePos > 0) {
                return response()->json([
                    'success' => false,
                    'message' => "Cannot deactivate: this supplier has {$activePos} active purchase order(s).",
                ], 422);
            }

            $linked = $supplier->supplierItems()->count()
                + $supplier->users()->count();

            if ($linked > 0) {
                return response()->json([
                    'success' => false,
                    'message' => "Cannot deactivate: this supplier is linked to {$linked} record(s). Remove those links first.",
                ], 422);
            }
        }

        $supplier->update(['status' => !$supplier->status]);
        $label = $supplier->status ? 'activated' : 'deactivated';

        return response()->json(['success' => true, 'message' => "Supplier {$label} successfully."]);
    }
}

