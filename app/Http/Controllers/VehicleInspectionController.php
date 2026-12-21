<?php

namespace App\Http\Controllers;

use Barryvdh\DomPDF\Facade\Pdf;
use App\Http\Requests\StoreVehicleInspectionRequest;
use App\Http\Requests\UpdateVehicleInspectionRequest;
use App\Models\Grn;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\VehicleInspection;
use App\Models\VehicleInspectionChecklistItem;
use App\Services\CodeGenerator;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\Models\Activity;

class VehicleInspectionController extends Controller
{
    public function __construct()
    {
        $this->middleware(['auth', 'role:Admin']);
    }

    public function index()
    {
        $stats = [
            'total'       => VehicleInspection::count(),
            'passed'      => VehicleInspection::where('overall_result', 'passed')->count(),
            'conditional' => VehicleInspection::where('overall_result', 'conditional')->count(),
            'rejected'    => VehicleInspection::where('overall_result', 'rejected')->count(),
        ];
        $suppliers = Supplier::orderBy('name')->get(['id', 'name']);

        return view('vehicle_inspections.index', compact('stats', 'suppliers'));
    }

    public function getData(Request $request)
    {
        $query = VehicleInspection::with(['supplier', 'purchaseOrder', 'grn', 'inspector', 'results']);
        $totalData = VehicleInspection::count();

        if ($request->filled('search.value')) {
            $search = $request->input('search.value');
            $query->where(function ($q) use ($search) {
                $q->where('inspection_number', 'LIKE', "%{$search}%")
                  ->orWhere('vehicle_number', 'LIKE', "%{$search}%")
                  ->orWhere('driver_name', 'LIKE', "%{$search}%")
                  ->orWhereHas('supplier', fn($s) => $s->where('name', 'LIKE', "%{$search}%"));
            });
        }

        if ($request->filled('overall_result')) {
            $query->where('overall_result', $request->overall_result);
        }
        if ($request->filled('supplier_id')) {
            $query->where('supplier_id', $request->supplier_id);
        }
        if ($request->filled('date_from')) {
            $query->whereDate('inspection_date', '>=', $request->date_from);
        }
        if ($request->filled('date_to')) {
            $query->whereDate('inspection_date', '<=', $request->date_to);
        }

        $totalFiltered = $query->count();
        $start  = (int) $request->input('start', 0);
        $length = (int) $request->input('length', 10);
        $rows   = $query->latest('id')->offset($start)->limit($length)->get();

        $data = [];
        $i = $start + 1;
        foreach ($rows as $vi) {
            $refs = [];
            if ($vi->purchaseOrder) {
                $refs[] = '<a href="' . route('purchase-orders.show', $vi->purchase_order_id) . '">' . e($vi->purchaseOrder->po_number) . '</a>';
            }
            if ($vi->grn) {
                $refs[] = '<a href="' . route('grns.show', $vi->grn_id) . '">' . e($vi->grn->grn_number) . '</a>';
            }

            $totalRes = $vi->results->count();
            $yesRes   = $vi->yesCount();

            $canDelete = ! ($vi->grn && $vi->grn->status === 'completed');

                        $actions = '<div class="btn-group btn-group-sm">'
                . '<a href="' . route('vehicle-inspections.show', $vi->id) . '" class="btn btn-outline-info btn-sm" title="View"><i class="fas fa-eye"></i></a>'
                . '<a href="' . route('vehicle-inspections.edit', $vi->id) . '" class="btn btn-outline-primary btn-sm" title="Edit"><i class="fas fa-edit"></i></a>'
                . '<a href="' . route('vehicle-inspections.print', $vi->id) . '" target="_blank" class="btn btn-outline-secondary btn-sm" title="Print"><i class="fas fa-print"></i></a>';
            if ($canDelete) {
                $actions .= '<button class="btn btn-outline-danger btn-sm btn-delete-vi" data-id="' . $vi->id . '" data-number="' . e($vi->inspection_number) . '" title="Delete"><i class="fas fa-trash"></i></button>';
            }
            $actions .= '</div>';

            $data[] = [
                'id'                => $i++,
                'inspection_number' => '<span class="badge badge-light border font-weight-bold">' . e($vi->inspection_number) . '</span>',
                'inspection_date'   => $vi->inspection_date->format('Y-m-d'),
                'vehicle_number'    => '<span class="badge badge-dark px-2 py-1">' . e($vi->vehicle_number) . '</span>',
                'supplier'          => e($vi->supplier->name ?? '—'),
                'refs'              => $refs ? implode(' / ', $refs) : '—',
                'compliance'        => '<span class="font-weight-bold">' . $yesRes . '/' . $totalRes . ' Yes</span>',
                'overall_result'    => $vi->result_badge,
                'inspected_by'      => e($vi->inspector->name ?? '—'),
                'actions'           => $actions,
            ];
        }

        return response()->json([
            'draw'            => (int) $request->input('draw'),
            'recordsTotal'    => $totalData,
            'recordsFiltered' => $totalFiltered,
            'data'            => $data,
        ]);
    }

    public function create(Request $request)
    {
        $selectedPoId  = $request->query('po_id') ? (int) $request->query('po_id') : null;
        $selectedGrnId = $request->query('grn_id') ? (int) $request->query('grn_id') : null;
        $selectedSupplierId = null;

        if ($selectedGrnId && $grn = Grn::with('purchaseOrder')->find($selectedGrnId)) {
            $selectedPoId = $grn->purchase_order_id;
            $selectedSupplierId = $grn->purchaseOrder?->supplier_id;
        } elseif ($selectedPoId && $po = PurchaseOrder::find($selectedPoId)) {
            $selectedSupplierId = $po->supplier_id;
        }

        return view('vehicle_inspections.create', array_merge($this->formData(), [
            'selectedPoId'       => $selectedPoId,
            'selectedGrnId'      => $selectedGrnId,
            'selectedSupplierId' => $selectedSupplierId,
        ]));
    }

    public function store(StoreVehicleInspectionRequest $request)
    {
        $vi = DB::transaction(function () use ($request) {
            $vi = VehicleInspection::create([
                'inspection_number' => CodeGenerator::next('VI', 4),
                'vehicle_number'    => strtoupper(trim($request->vehicle_number)),
                'driver_name'       => $request->driver_name,
                'driver_contact'    => $request->driver_contact,
                'inspection_date'   => $request->inspection_date,
                'supplier_id'       => $request->supplier_id,
                'purchase_order_id' => $request->purchase_order_id,
                'grn_id'            => $request->grn_id,
                'overall_result'    => $request->overall_result,
                'general_remarks'   => $request->general_remarks,
                'inspected_by'      => auth()->id(),
            ]);

            $this->syncResults($vi, $request->input('results', []));

            if ($vi->grn_id) {
                Grn::where('id', $vi->grn_id)->update(['vehicle_inspection_id' => $vi->id]);
            }

            return $vi;
        });

        return redirect()->route('vehicle-inspections.show', $vi->id)
            ->with('success', "Vehicle inspection {$vi->inspection_number} recorded.");
    }

    public function show($id)
    {
        $vi = VehicleInspection::with([
            'supplier', 'purchaseOrder', 'grn', 'inspector',
            'results.checklistItem',
        ])->findOrFail($id);

        $activities = Activity::with('causer')
            ->where('subject_type', VehicleInspection::class)
            ->where('subject_id', $vi->id)
            ->latest('id')->limit(15)->get();

        return view('vehicle_inspections.show', compact('vi', 'activities'));
    }

        public function printPdf($id)
    {
        $vi = VehicleInspection::with([
            'supplier', 'purchaseOrder', 'grn', 'inspector',
            'results.checklistItem',
        ])->findOrFail($id);

        $results = $vi->results
            ->sortBy(fn ($r) => $r->checklistItem->sort_order ?? 0)
            ->values();

        $pdf = Pdf::loadView('vehicle_inspections.print', [
            'vi'        => $vi,
            'results'   => $results,
            'printedAt' => now()->format('d M Y, h:i A'),
            'printedBy' => auth()->user()->name,
        ])->setPaper('a4', 'portrait');

        return $pdf->stream($vi->inspection_number . '.pdf');
    }
    public function edit($id)
    {
        $vi = VehicleInspection::with('results')->findOrFail($id);

        return view('vehicle_inspections.edit', array_merge($this->formData(), ['vi' => $vi]));
    }

    public function update(UpdateVehicleInspectionRequest $request, $id)
    {
        $vi = DB::transaction(function () use ($request, $id) {
            $vi = VehicleInspection::lockForUpdate()->findOrFail($id);
            $oldGrnId = $vi->grn_id;

            $vi->update([
                'vehicle_number'    => strtoupper(trim($request->vehicle_number)),
                'driver_name'       => $request->driver_name,
                'driver_contact'    => $request->driver_contact,
                'inspection_date'   => $request->inspection_date,
                'supplier_id'       => $request->supplier_id,
                'purchase_order_id' => $request->purchase_order_id,
                'grn_id'            => $request->grn_id,
                'overall_result'    => $request->overall_result,
                'general_remarks'   => $request->general_remarks,
            ]);

            $vi->results()->delete();
            $this->syncResults($vi, $request->input('results', []));

            if ($oldGrnId && $oldGrnId !== $vi->grn_id) {
                Grn::where('id', $oldGrnId)->where('vehicle_inspection_id', $vi->id)->update(['vehicle_inspection_id' => null]);
            }
            if ($vi->grn_id) {
                Grn::where('id', $vi->grn_id)->update(['vehicle_inspection_id' => $vi->id]);
            }

            return $vi;
        });

        return redirect()->route('vehicle-inspections.show', $vi->id)
            ->with('success', "Vehicle inspection {$vi->inspection_number} updated.");
    }

    public function destroy(Request $request, $id)
    {
        $vi = VehicleInspection::with('grn')->findOrFail($id);

        if ($vi->grn && $vi->grn->status === 'completed') {
            $msg = 'Cannot delete: this inspection is linked to a completed GRN.';
            return $request->expectsJson()
                ? response()->json(['success' => false, 'message' => $msg], 422)
                : back()->with('error', $msg);
        }

        DB::transaction(function () use ($vi) {
            Grn::where('vehicle_inspection_id', $vi->id)->update(['vehicle_inspection_id' => null]);
            $vi->delete();
        });

        $msg = "Vehicle inspection {$vi->inspection_number} deleted.";
        return $request->expectsJson()
            ? response()->json(['success' => true, 'message' => $msg])
            : redirect()->route('vehicle-inspections.index')->with('success', $msg);
    }

    // ── helpers ─────────────────────────────────────────────────────────────

    private function formData(): array
    {
        return [
            'checklistItems' => VehicleInspectionChecklistItem::active()->get(),
            'suppliers'      => Supplier::where('status', true)->orderBy('name')->get(['id', 'name']),
            'orders'         => PurchaseOrder::whereIn('status', ['issued', 'partially_received', 'received'])
                ->orderByDesc('id')->get(['id', 'po_number', 'supplier_id']),
            'grns'           => Grn::orderByDesc('id')->get(['id', 'grn_number']),
        ];
    }

    private function syncResults(VehicleInspection $vi, array $results): void
    {
        foreach ($results as $itemId => $row) {
            $vi->results()->create([
                'checklist_item_id' => (int) $itemId,
                'is_compliant'      => filter_var($row['is_compliant'], FILTER_VALIDATE_BOOLEAN),
                'comments'          => $row['comments'] ?? null,
            ]);
        }
    }
}
