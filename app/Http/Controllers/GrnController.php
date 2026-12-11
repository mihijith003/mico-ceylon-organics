<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreGrnRequest;
use App\Http\Requests\UpdateGrnRequest;
use App\Models\DailyFruitBatch;
use App\Models\DailyFruitBatchSource;
use App\Models\Grn;
use App\Models\GrnItem;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\StockBatch;
use App\Models\StockTransaction;
use App\Models\StorageLocation;
use App\Models\Supplier;
use App\Models\SupplierItem;
use App\Models\VehicleInspection;
use App\Models\VehicleInspectionChecklistItem;
use App\Services\CodeGenerator;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Spatie\Activitylog\Models\Activity;

class GrnController extends Controller
{
    public function __construct()
    {
        $this->middleware(['auth', 'role:Admin']);
    }

    public function index()
    {
        $stats = [
            'total'      => Grn::count(),
            'draft'      => Grn::where('status', 'draft')->count(),
            'today'      => Grn::where('status', 'completed')->whereDate('received_date', today())->count(),
            'this_month' => Grn::where('status', 'completed')
                ->whereYear('received_date', now()->year)->whereMonth('received_date', now()->month)->count(),
        ];
        $suppliers = Supplier::orderBy('name')->get(['id', 'name']);
        $locations = StorageLocation::orderBy('name')->get(['id', 'name']);

        return view('grns.index', compact('stats', 'suppliers', 'locations'));
    }

    public function getData(Request $request)
    {
        $query = Grn::with(['purchaseOrder.supplier', 'storageLocation', 'receiver']);
        $totalData = Grn::count();

        if ($request->filled('search.value')) {
            $search = $request->input('search.value');
            $query->where(function ($q) use ($search) {
                $q->where('grn_number', 'LIKE', "%{$search}%")
                  ->orWhereHas('purchaseOrder', fn($p) => $p->where('po_number', 'LIKE', "%{$search}%"));
            });
        }
        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }
        if ($request->filled('supplier_id')) {
            $query->whereHas('purchaseOrder', fn($p) => $p->where('supplier_id', $request->supplier_id));
        }
        if ($request->filled('storage_location_id')) {
            $query->where('storage_location_id', $request->storage_location_id);
        }

        $totalFiltered = $query->count();
        $start  = (int) $request->input('start', 0);
        $length = (int) $request->input('length', 10);
        $grns   = $query->latest('id')->offset($start)->limit($length)->get();

        $data = [];
        $i = $start + 1;
        foreach ($grns as $g) {
            $actions = '<div class="btn-group btn-group-sm">'
                . '<a href="' . route('grns.show', $g->id) . '" class="btn btn-outline-info btn-sm" title="View"><i class="fas fa-eye"></i></a>';
            if ($g->isEditable()) {
                $actions .= '<a href="' . route('grns.edit', $g->id) . '" class="btn btn-outline-primary btn-sm" title="Edit"><i class="fas fa-edit"></i></a>'
                    . '<button class="btn btn-outline-success btn-sm btn-complete-grn" data-id="' . $g->id . '" data-number="' . e($g->grn_number) . '" title="Complete"><i class="fas fa-check"></i></button>'
                    . '<button class="btn btn-outline-danger btn-sm btn-delete-grn" data-id="' . $g->id . '" data-number="' . e($g->grn_number) . '" title="Delete"><i class="fas fa-trash"></i></button>';
            }
            $actions .= '</div>';

            $po = $g->purchaseOrder;
            $data[] = [
                'id'               => $i++,
                'grn_number'       => '<span class="badge badge-light border font-weight-bold">' . e($g->grn_number) . '</span>',
                'received_date'    => $g->received_date->format('Y-m-d'),
                'po_number'        => $po ? '<a href="' . route('purchase-orders.show', $po->id) . '">' . e($po->po_number) . '</a>' : '—',
                'supplier'         => e($po->supplier->name ?? '—'),
                'storage_location' => e($g->storageLocation->name ?? '—'),
                'status'           => $g->status_badge,
                'received_by'      => e($g->receiver->name ?? '—'),
                'actions'          => $actions,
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
        $orders = $this->eligibleOrders();
        $selectedPoId = $orders->contains('id', (int) $request->query('po_id')) ? (int) $request->query('po_id') : null;

        return view('grns.create', [
            'orders'              => $orders,
            'locations'           => $this->activeLocations(),
            'selectedPoId'        => $selectedPoId,
            'checklistItems'      => VehicleInspectionChecklistItem::active()->get(),
            'approvedInspections' => $this->availableInspections(),
        ]);
    }

    public function store(StoreGrnRequest $request)
    {
        try {
            $grn = DB::transaction(function () use ($request) {
                $grn = Grn::create([
                    'grn_number'          => CodeGenerator::next('GRN', 4),
                    'purchase_order_id'   => $request->purchase_order_id,
                    'received_date'       => $request->received_date,
                    'received_by'         => auth()->id(),
                    'storage_location_id' => $request->storage_location_id,
                    'notes'               => $request->notes,
                    'status'              => 'draft',
                ]);

                $this->syncLines($grn, $request->input('items'));
                $this->syncVehicleInspection($grn, $request);

                if ($request->input('action') === 'complete') {
                    $this->completeGrn($grn->id);
                }

                return $grn;
            });
        } catch (RuntimeException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        $grn->refresh();
        $msg = $grn->status === 'completed'
            ? "GRN {$grn->grn_number} completed and stock updated."
            : "GRN {$grn->grn_number} saved as draft.";

        return redirect()->route('grns.show', $grn->id)->with('success', $msg);
    }

    public function show($id)
    {
        $grn = Grn::with([
            'purchaseOrder.supplier', 'receiver', 'storageLocation',
            'vehicleInspection.results.checklistItem', 'vehicleInspection.inspector',
            'items.item', 'items.uom', 'items.stockBatch', 'items.storageLocation',
        ])->findOrFail($id);

        $lineIds = $grn->items->pluck('id');
        $activities = Activity::with('causer')
            ->where(function ($q) use ($grn, $lineIds) {
                $q->where(fn($s) => $s->where('subject_type', Grn::class)->where('subject_id', $grn->id))
                  ->orWhere(fn($s) => $s->where('subject_type', GrnItem::class)->whereIn('subject_id', $lineIds));
            })
            ->latest('id')->limit(15)->get();

        return view('grns.show', compact('grn', 'activities'));
    }

    public function edit($id)
    {
        $grn = Grn::with(['items', 'vehicleInspection.results'])->findOrFail($id);

        if (! $grn->isEditable()) {
            return redirect()->route('grns.show', $grn->id)
                ->with('error', "Only draft GRNs can be edited. {$grn->grn_number} is completed.");
        }

        return view('grns.edit', [
            'grn'                 => $grn,
            'locations'           => $this->activeLocations(),
            'checklistItems'      => VehicleInspectionChecklistItem::active()->get(),
            'approvedInspections' => $this->availableInspections($grn->vehicle_inspection_id),
        ]);
    }

    public function update(UpdateGrnRequest $request, $id)
    {
        try {
            $grn = DB::transaction(function () use ($request, $id) {
                $grn = Grn::lockForUpdate()->findOrFail($id);

                if (! $grn->isEditable()) {
                    throw new RuntimeException("Only draft GRNs can be edited. {$grn->grn_number} is completed.");
                }

                $grn->update([
                    'received_date'       => $request->received_date,
                    'storage_location_id' => $request->storage_location_id,
                    'notes'               => $request->notes,
                ]);

                $grn->items()->get()->each->delete();
                $this->syncLines($grn, $request->input('items'));
                $this->syncVehicleInspection($grn, $request);

                if ($request->input('action') === 'complete') {
                    $this->completeGrn($grn->id);
                }

                return $grn;
            });
        } catch (RuntimeException $e) {
            $grn = Grn::findOrFail($id);
            return $grn->isEditable()
                ? back()->withInput()->with('error', $e->getMessage())
                : redirect()->route('grns.show', $grn->id)->with('error', $e->getMessage());
        }

        $grn->refresh();
        $msg = $grn->status === 'completed'
            ? "GRN {$grn->grn_number} completed and stock updated."
            : "GRN {$grn->grn_number} updated.";

        return redirect()->route('grns.show', $grn->id)->with('success', $msg);
    }

    public function complete(Request $request, $id)
    {
        $error = null;
        try {
            DB::transaction(fn() => $this->completeGrn($id));
        } catch (RuntimeException $e) {
            $error = $e->getMessage();
        }

        return $this->respond($request, route('grns.show', $id), $error, 'GRN completed and stock updated.');
    }

    public function destroy(Request $request, $id)
    {
        $error = null;
        try {
            DB::transaction(function () use ($id) {
                $grn = Grn::lockForUpdate()->findOrFail($id);
                if (! $grn->isEditable()) {
                    throw new RuntimeException('Completed GRNs cannot be deleted.');
                }
                $grn->items()->get()->each->delete();
                $grn->delete();
            });
        } catch (RuntimeException $e) {
            $error = $e->getMessage();
        }

        return $this->respond($request, $error ? route('grns.show', $id) : route('grns.index'), $error, 'GRN deleted.');
    }

    public function getPoItems($poId)
    {
        $po = PurchaseOrder::findOrFail($poId);

        if (! in_array($po->status, ['issued', 'partially_received'], true)) {
            return response()->json(['success' => false, 'message' => 'This purchase order is not receivable.'], 422);
        }

        $lines = PurchaseOrderItem::with(['item', 'uom'])
            ->where('purchase_order_id', $po->id)
            ->orderBy('id')->get()
            ->map(function ($l) {
                $remaining = round((float) $l->qty_ordered - (float) $l->qty_received, 3);
                return [
                    'purchase_order_item_id' => $l->id,
                    'item_id'                => $l->item_id,
                    'item_code'              => $l->item->item_code ?? '',
                    'item_name'              => $l->item->name ?? '',
                    'uom_id'                 => $l->uom_id,
                    'uom_code'               => $l->uom->code ?? '',
                    'qty_ordered'            => (float) $l->qty_ordered,
                    'qty_already_received'   => (float) $l->qty_received,
                    'qty_remaining'          => $remaining,
                    'unit_price'             => (float) $l->unit_price,
                    'shelf_life_days'        => $l->item->shelf_life_days ?? null,
                ];
            })
            ->filter(fn($l) => $l['qty_remaining'] > 0)->values();

        return response()->json($lines);
    }

    // ── helpers ─────────────────────────────────────────────────────────────

    private function eligibleOrders()
    {
        return PurchaseOrder::with('supplier')
            ->whereIn('status', ['issued', 'partially_received'])
            ->orderByDesc('id')->get();
    }

    private function activeLocations()
    {
        return StorageLocation::where('status', true)->orderBy('name')->get(['id', 'name']);
    }

    private function availableInspections(?int $includeId = null)
    {
        return VehicleInspection::with('supplier')
            ->where(function ($q) use ($includeId) {
                $q->whereIn('overall_result', ['passed', 'conditional']);
                if ($includeId) {
                    $q->orWhere('id', $includeId);
                }
            })
            ->orderByDesc('id')->limit(50)->get();
    }

    private function syncVehicleInspection(Grn $grn, Request $request): void
    {
        $mode = $request->input('vi_mode', 'none');
        if ($mode === 'none') {
            return;
        }

        $po = $grn->purchaseOrder;

        if ($mode === 'existing' && $request->filled('vehicle_inspection_id')) {
            $viId = (int) $request->vehicle_inspection_id;
            $grn->update(['vehicle_inspection_id' => $viId]);
            VehicleInspection::where('id', $viId)->update([
                'grn_id'            => $grn->id,
                'purchase_order_id' => $grn->purchase_order_id,
            ]);
            return;
        }

        if ($mode === 'inline') {
            $viData = $request->input('vi', []);
            $vi = $grn->vehicleInspection;

            $attrs = [
                'vehicle_number'    => strtoupper(trim((string) ($viData['vehicle_number'] ?? ''))),
                'driver_name'       => $viData['driver_name'] ?? null,
                'driver_contact'    => $viData['driver_contact'] ?? null,
                'inspection_date'   => $grn->received_date,
                'supplier_id'       => $po?->supplier_id,
                'purchase_order_id' => $grn->purchase_order_id,
                'grn_id'            => $grn->id,
                'overall_result'    => $viData['overall_result'] ?? 'passed',
                'general_remarks'   => $viData['general_remarks'] ?? null,
            ];

            if ($vi) {
                $vi->update($attrs);
                $vi->results()->delete();
            } else {
                $attrs['inspection_number'] = CodeGenerator::next('VI', 4);
                $attrs['inspected_by']      = auth()->id();
                $vi = VehicleInspection::create($attrs);
                $grn->update(['vehicle_inspection_id' => $vi->id]);
            }

            foreach ($viData['results'] ?? [] as $itemId => $row) {
                $vi->results()->create([
                    'checklist_item_id' => (int) $itemId,
                    'is_compliant'      => filter_var($row['is_compliant'] ?? true, FILTER_VALIDATE_BOOLEAN),
                    'comments'          => $row['comments'] ?? null,
                ]);
            }
        }
    }

    private function respond(Request $request, string $redirectTo, ?string $error, string $success)
    {
        if ($request->expectsJson()) {
            return response()->json(['success' => $error === null, 'message' => $error ?? $success], $error ? 422 : 200);
        }

        return redirect($redirectTo)->with($error ? 'error' : 'success', $error ?? $success);
    }

    private function syncLines(Grn $grn, array $rows): void
    {
        foreach ($rows as $row) {
            $poLine   = PurchaseOrderItem::findOrFail($row['purchase_order_item_id']);
            $received = round((float) $row['qty_received'], 3);
            $rejected = round((float) ($row['qty_rejected'] ?? 0), 3);

            $grn->items()->create([
                'purchase_order_item_id' => $poLine->id,
                'item_id'                => $poLine->item_id,
                'uom_id'                 => $poLine->uom_id,
                'storage_location_id'    => $row['storage_location_id'] ?? null ?: null,
                'qty_received'           => $received,
                'qty_rejected'           => $rejected,
                'qty_accepted'           => round($received - $rejected, 3),
                'unit_cost'              => isset($row['unit_cost']) && $row['unit_cost'] !== '' ? $row['unit_cost'] : $poLine->unit_price,
                'expiry_date'            => ($row['expiry_date'] ?? null) ?: null,
                'notes'                  => $row['notes'] ?? null,
            ]);
        }
    }

    /**
     * Atomic completion. MUST be called inside a DB transaction.
     */
    private function completeGrn($id): Grn
    {
        $grn = Grn::lockForUpdate()->findOrFail($id);

        if (! $grn->canBeCompleted()) {
            throw new RuntimeException($grn->isEditable()
                ? 'A GRN needs at least one line before it can be completed.'
                : "GRN {$grn->grn_number} is already completed.");
        }

        if ($grn->vehicle_inspection_id && ($vi = $grn->vehicleInspection) && ! $vi->isApprovedForGrn()) {
            throw new RuntimeException("Cannot complete GRN: Vehicle Inspection {$vi->inspection_number} ({$vi->vehicle_number}) was Rejected.");
        }

        // 1. Lock PO + its lines and re-verify.
        $po = PurchaseOrder::lockForUpdate()->findOrFail($grn->purchase_order_id);
        if (! in_array($po->status, ['issued', 'partially_received'], true)) {
            throw new RuntimeException("Purchase order {$po->po_number} is {$po->status_label} and can no longer receive goods.");
        }
        $poLines = PurchaseOrderItem::where('purchase_order_id', $po->id)->lockForUpdate()->get()->keyBy('id');

        $lines = $grn->items()->with('item')->get();
        foreach ($lines as $line) {
            $poLine = $poLines->get($line->purchase_order_item_id);
            if (! $poLine) {
                throw new RuntimeException('A GRN line no longer matches a purchase order line.');
            }
            $remaining = round((float) $poLine->qty_ordered - (float) $poLine->qty_received, 3);
            if ((float) $line->qty_accepted > $remaining) {
                throw new RuntimeException("Accepted quantity for {$line->item->name} ({$line->qty_accepted}) exceeds the remaining PO quantity ({$remaining}).");
            }
        }

        // 2. Create batches, ledger entries, update PO lines.
        foreach ($lines as $line) {
            $accepted = round((float) $line->qty_accepted, 3);
            if ($accepted <= 0) {
                continue;
            }
            $poLine = $poLines->get($line->purchase_order_item_id);

            $batch = StockBatch::create([
                'batch_no'            => CodeGenerator::next('BAT', 4),
                'item_id'             => $line->item_id,
                'storage_location_id' => $line->storage_location_id ?: $grn->storage_location_id,
                'uom_id'              => $line->uom_id,
                'grn_id'              => $grn->id,
                'grn_item_id'         => $line->id,
                'expiry_date'         => $line->expiry_date,
                'unit_cost'           => $line->unit_cost,
                'qty_on_hand'         => $accepted,
                'status'              => 'active',
            ]);

            $line->update(['stock_batch_id' => $batch->id]);

            StockTransaction::create([
                'item_id'             => $line->item_id,
                'stock_batch_id'      => $batch->id,
                'storage_location_id' => $batch->storage_location_id,
                'transaction_type'    => 'GRN_IN',
                'reference_type'      => 'GRN',
                'reference_id'        => $grn->id,
                'reference_number'    => $grn->grn_number,
                'qty_in'              => $accepted,
                'qty_out'             => 0,
                'balance_qty_after'   => $accepted,
                'unit_cost'           => $line->unit_cost,
                'created_by'          => auth()->id(),
            ]);

            $poLine->qty_received = round((float) $poLine->qty_received + $accepted, 3);
            $poLine->save();

            SupplierItem::where('supplier_id', $po->supplier_id)
                ->where('item_id', $line->item_id)
                ->update(['last_price' => $line->unit_cost]);

            if ($line->item && $line->item->item_type === 'raw_fruit') {
                $this->attachToDailyFruitBatch($grn, $po, $line, $batch, $accepted);
            }
        }

        // 3. Recalculate PO status.
        $all = $poLines->every(fn($l) => (float) $l->qty_received >= (float) $l->qty_ordered);
        $any = $poLines->contains(fn($l) => (float) $l->qty_received > 0);
        if ($all) {
            $po->update(['status' => 'received']);
        } elseif ($any) {
            $po->update(['status' => 'partially_received']);
        }

        // 4. Complete the GRN.
        $grn->update(['status' => 'completed']);

        return $grn;
    }

    /**
     * Group accepted raw fruit receipts by (item_id, received_date) into a DailyFruitBatch.
     */
    private function attachToDailyFruitBatch(Grn $grn, PurchaseOrder $po, GrnItem $line, StockBatch $batch, float $accepted): void
    {
        $intakeDate = $grn->received_date->format('Y-m-d');

        $fruitBatch = DailyFruitBatch::where('item_id', $line->item_id)
            ->whereDate('intake_date', $intakeDate)
            ->lockForUpdate()
            ->first();

        if (! $fruitBatch) {
            $existingDays = DailyFruitBatch::distinct('intake_date')->count('intake_date');
            $dayForDate   = DailyFruitBatch::whereDate('intake_date', $intakeDate)->exists();
            $dayNum       = $dayForDate ? $existingDays : ($existingDays + 1);
            $batchNum     = DailyFruitBatch::withTrashed()->count() + 1;

            $fruitBatch = DailyFruitBatch::create([
                'batch_code'         => CodeGenerator::next('FB', 4),
                'batch_label'        => "Day {$dayNum} - Batch {$batchNum}",
                'intake_date'        => $intakeDate,
                'item_id'            => $line->item_id,
                'uom_id'             => $line->uom_id,
                'total_received_qty' => 0,
                'qty_remaining'      => 0,
                'total_raw_cost'     => 0,
                'weighted_unit_cost' => 0,
                'status'             => 'open',
                'created_by'         => auth()->id() ?? $grn->received_by,
            ]);
        }

        $lineCost = round($accepted * (float) $line->unit_cost, 2);

        DailyFruitBatchSource::create([
            'daily_fruit_batch_id' => $fruitBatch->id,
            'stock_batch_id'       => $batch->id,
            'grn_id'               => $grn->id,
            'supplier_id'          => $po->supplier_id,
            'allocated_qty'        => $accepted,
            'unit_cost'            => $line->unit_cost,
            'line_cost'            => $lineCost,
        ]);

        $totalReceived = round((float) $fruitBatch->sources()->sum('allocated_qty'), 3);
        $totalRawCost  = round((float) $fruitBatch->sources()->sum('line_cost'), 2);
        $newRemaining  = round((float) $fruitBatch->qty_remaining + $accepted, 3);
        $weightedCost  = $totalReceived > 0 ? round($totalRawCost / $totalReceived, 4) : 0;

        $newStatus = $fruitBatch->status;
        if ($newStatus === 'exhausted' && $newRemaining > 0) {
            $newStatus = 'in_processing';
        }

        $fruitBatch->update([
            'total_received_qty' => $totalReceived,
            'qty_remaining'      => $newRemaining,
            'total_raw_cost'     => $totalRawCost,
            'weighted_unit_cost' => $weightedCost,
            'status'             => $newStatus,
        ]);
    }
}