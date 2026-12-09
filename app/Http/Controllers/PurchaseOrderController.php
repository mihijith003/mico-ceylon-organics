<?php

namespace App\Http\Controllers;

use App\Http\Requests\StorePurchaseOrderRequest;
use App\Http\Requests\UpdatePurchaseOrderRequest;
use App\Models\Item;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\Uom;
use App\Services\CodeGenerator;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\Models\Activity;

class PurchaseOrderController extends Controller
{
    public function __construct()
    {
        $this->middleware(['auth', 'role:Admin']);
    }

    public function index()
    {
        $stats = [
            'total'    => PurchaseOrder::count(),
            'draft'    => PurchaseOrder::where('status', 'draft')->count(),
            'issued'   => PurchaseOrder::whereIn('status', ['issued', 'partially_received'])->count(),
            'received' => PurchaseOrder::where('status', 'received')->count(),
        ];
        $suppliers = Supplier::orderBy('name')->get(['id', 'name']);

        return view('purchase_orders.index', compact('stats', 'suppliers'));
    }

    public function getData(Request $request)
    {
        $query = PurchaseOrder::with(['supplier', 'creator']);
        $totalData = PurchaseOrder::count();

        if ($request->filled('search.value')) {
            $search = $request->input('search.value');
            $query->where(function ($q) use ($search) {
                $q->where('po_number', 'LIKE', "%{$search}%")
                  ->orWhereHas('supplier', fn($s) => $s->where('name', 'LIKE', "%{$search}%"));
            });
        }
        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }
        if ($request->filled('supplier_id')) {
            $query->where('supplier_id', $request->supplier_id);
        }

        $totalFiltered = $query->count();
        $start  = (int) $request->input('start', 0);
        $length = (int) $request->input('length', 10);
        $orders = $query->latest('id')->offset($start)->limit($length)->get();

        $data = [];
        $i = $start + 1;
        foreach ($orders as $po) {
            $actions = '<div class="btn-group btn-group-sm">'
                . '<a href="' . route('purchase-orders.show', $po->id) . '" class="btn btn-outline-info btn-sm" title="View"><i class="fas fa-eye"></i></a>';
            if ($po->isEditable()) {
                $actions .= '<a href="' . route('purchase-orders.edit', $po->id) . '" class="btn btn-outline-primary btn-sm" title="Edit"><i class="fas fa-edit"></i></a>'
                    . '<button class="btn btn-outline-success btn-sm btn-issue-po" data-id="' . $po->id . '" data-number="' . e($po->po_number) . '" title="Issue"><i class="fas fa-paper-plane"></i></button>';
            }
            if (in_array($po->status, ['draft', 'issued'], true)) {
                $actions .= '<button class="btn btn-outline-danger btn-sm btn-cancel-po" data-id="' . $po->id . '" data-number="' . e($po->po_number) . '" title="Cancel"><i class="fas fa-times"></i></button>';
            }
            $actions .= '</div>';

            $data[] = [
                'id'                     => $i++,
                'po_number'              => '<span class="badge badge-light border font-weight-bold">' . e($po->po_number) . '</span>',
                'order_date'             => $po->order_date->format('Y-m-d'),
                'supplier'               => e($po->supplier->name ?? '—'),
                'expected_delivery_date' => $po->expected_delivery_date ? $po->expected_delivery_date->format('Y-m-d') : '—',
                'grand_total'            => 'Rs. ' . number_format($po->grand_total, 2),
                'status'                 => $po->status_badge,
                'created_by'             => e($po->creator->name ?? '—'),
                'actions'                => $actions,
            ];
        }

        return response()->json([
            'draw'            => (int) $request->input('draw'),
            'recordsTotal'    => $totalData,
            'recordsFiltered' => $totalFiltered,
            'data'            => $data,
        ]);
    }

    public function create()
    {
        return view('purchase_orders.create', $this->formData());
    }

    public function store(StorePurchaseOrderRequest $request)
    {
        $po = DB::transaction(function () use ($request) {
            $totals = $this->calculate($request->input('items'), $request->input('discount_amount'));

            $po = PurchaseOrder::create([
                'po_number'              => CodeGenerator::next('PO', 4),
                'supplier_id'            => $request->supplier_id,
                'order_date'             => $request->order_date,
                'expected_delivery_date' => $request->expected_delivery_date,
                'created_by'             => auth()->id(),
                'subtotal'               => $totals['subtotal'],
                'tax_amount'             => $totals['tax_amount'],
                'discount_amount'        => $totals['discount_amount'],
                'grand_total'            => $totals['grand_total'],
                'status'                 => 'draft',
                'terms_conditions'       => $request->terms_conditions,
                'notes'                  => $request->notes,
            ]);

            foreach ($totals['lines'] as $line) {
                $po->items()->create($line);
            }

            if ($request->input('action') === 'issue') {
                $po->update(['status' => 'issued']);
            }

            return $po;
        });

        $msg = $po->status === 'issued'
            ? "Purchase order {$po->po_number} created and issued."
            : "Purchase order {$po->po_number} saved as draft.";

        return redirect()->route('purchase-orders.show', $po->id)->with('success', $msg);
    }

    public function show($id)
    {
        $po = PurchaseOrder::with(['supplier', 'creator', 'items.item', 'items.uom', 'grns'])->findOrFail($id);

        $itemIds = $po->items->pluck('id');
        $activities = Activity::with('causer')
            ->where(function ($q) use ($po, $itemIds) {
                $q->where(fn($s) => $s->where('subject_type', PurchaseOrder::class)->where('subject_id', $po->id))
                  ->orWhere(fn($s) => $s->where('subject_type', \App\Models\PurchaseOrderItem::class)->whereIn('subject_id', $itemIds));
            })
            ->latest('id')->limit(15)->get();

        return view('purchase_orders.show', compact('po', 'activities'));
    }

    public function edit($id)
    {
        $po = PurchaseOrder::with('items')->findOrFail($id);

        if (! $po->isEditable()) {
            return redirect()->route('purchase-orders.show', $po->id)
                ->with('error', "Only draft purchase orders can be edited. {$po->po_number} is {$po->status_label}.");
        }

        return view('purchase_orders.edit', array_merge($this->formData(), ['po' => $po]));
    }

    public function update(UpdatePurchaseOrderRequest $request, $id)
    {
        $result = DB::transaction(function () use ($request, $id) {
            $po = PurchaseOrder::lockForUpdate()->findOrFail($id);

            if (! $po->isEditable()) {
                return $po;
            }

            $totals = $this->calculate($request->input('items'), $request->input('discount_amount'));

            $po->update([
                'supplier_id'            => $request->supplier_id,
                'order_date'             => $request->order_date,
                'expected_delivery_date' => $request->expected_delivery_date,
                'subtotal'               => $totals['subtotal'],
                'tax_amount'             => $totals['tax_amount'],
                'discount_amount'        => $totals['discount_amount'],
                'grand_total'            => $totals['grand_total'],
                'terms_conditions'       => $request->terms_conditions,
                'notes'                  => $request->notes,
            ]);

            $po->items()->get()->each->delete();
            foreach ($totals['lines'] as $line) {
                $po->items()->create($line);
            }

            if ($request->input('action') === 'issue') {
                $po->update(['status' => 'issued']);
            }

            $po->updated_in_request = true;
            return $po;
        });

        if (! ($result->updated_in_request ?? false)) {
            return redirect()->route('purchase-orders.show', $result->id)
                ->with('error', "Only draft purchase orders can be edited. {$result->po_number} is {$result->status_label}.");
        }

        $msg = $result->status === 'issued'
            ? "Purchase order {$result->po_number} updated and issued."
            : "Purchase order {$result->po_number} updated.";

        return redirect()->route('purchase-orders.show', $result->id)->with('success', $msg);
    }

    public function issue(Request $request, $id)
    {
        $error = null;

        DB::transaction(function () use ($id, &$error) {
            $po = PurchaseOrder::lockForUpdate()->findOrFail($id);

            if (! $po->canBeIssued()) {
                $error = "Only draft purchase orders can be issued. {$po->po_number} is {$po->status_label}.";
                return;
            }
            if ($po->items()->count() < 1) {
                $error = 'A purchase order needs at least one line item before it can be issued.';
                return;
            }
            $po->update(['status' => 'issued']);
        });

        return $this->respond($request, $id, $error, 'Purchase order issued successfully.');
    }

    public function cancel(Request $request, $id)
    {
        $error = null;

        DB::transaction(function () use ($id, &$error) {
            $po = PurchaseOrder::lockForUpdate()->findOrFail($id);

            if (! $po->canBeCancelled()) {
                $error = in_array($po->status, ['draft', 'issued'], true)
                    ? 'Cannot cancel: goods have already been received against this purchase order.'
                    : "Cannot cancel a purchase order that is {$po->status_label}.";
                return;
            }
            $po->update(['status' => 'cancelled']);
        });

        return $this->respond($request, $id, $error, 'Purchase order cancelled.');
    }

    public function getSupplierItems(Request $request, $supplierId)
    {
        Supplier::findOrFail($supplierId);

        $linked = Item::query()
            ->join('supplier_items', 'supplier_items.item_id', '=', 'items.id')
            ->leftJoin('units_of_measure', 'units_of_measure.id', '=', 'items.uom_id')
            ->where('supplier_items.supplier_id', $supplierId)
            ->where('items.status', true)
            ->orderBy('items.name')
            ->get([
                'items.id', 'items.item_code', 'items.name', 'items.uom_id',
                'units_of_measure.code as uom_code', 'items.standard_cost',
                'supplier_items.last_price', 'supplier_items.lead_time_days',
            ])->map(fn($r) => $r->setAttribute('linked', true));

        $result = ['linked' => $linked, 'others' => []];

        if ($request->boolean('include_others')) {
            $result['others'] = Item::query()
                ->leftJoin('units_of_measure', 'units_of_measure.id', '=', 'items.uom_id')
                ->where('items.status', true)
                ->whereNotIn('items.id', $linked->pluck('id'))
                ->orderBy('items.name')
                ->get([
                    'items.id', 'items.item_code', 'items.name', 'items.uom_id',
                    'units_of_measure.code as uom_code', 'items.standard_cost',
                ])->map(function ($r) {
                    $r->last_price = null;
                    $r->lead_time_days = null;
                    $r->linked = false;
                    return $r;
                });
        }

        return response()->json($result);
    }

    // -- helpers -------------------------------------------------------------

    private function formData(): array
    {
        return [
            'suppliers' => Supplier::where('status', true)->orderBy('name')->get(['id', 'name']),
            'uoms'      => Uom::where('status', true)->orderBy('code')->get(['id', 'code']),
        ];
    }

    private function respond(Request $request, $id, ?string $error, string $success)
    {
        if ($request->expectsJson()) {
            return response()->json(['success' => $error === null, 'message' => $error ?? $success], $error ? 422 : 200);
        }

        return redirect()->route('purchase-orders.show', $id)->with($error ? 'error' : 'success', $error ?? $success);
    }

    /**
     * Server-side calculation — client totals are never trusted.
     */
    private function calculate(array $rows, $discount): array
    {
        $lines = [];
        $subtotal = 0.0;
        $tax = 0.0;

        foreach ($rows as $row) {
            $qty      = (float) $row['qty_ordered'];
            $price    = (float) $row['unit_price'];
            $rate     = (float) ($row['tax_rate'] ?? 0);
            $lineSub  = round($qty * $price, 2);
            $lineTax  = round($lineSub * ($rate / 100), 2);
            $lineTot  = round($lineSub + $lineTax, 2);

            $subtotal += $lineSub;
            $tax      += $lineTax;

            $lines[] = [
                'item_id'     => $row['item_id'],
                'uom_id'      => $row['uom_id'],
                'qty_ordered' => $qty,
                'unit_price'  => $price,
                'tax_rate'    => $rate,
                'tax_amount'  => $lineTax,
                'line_total'  => $lineTot,
                'remarks'     => $row['remarks'] ?? null,
            ];
        }

        $subtotal = round($subtotal, 2);
        $tax      = round($tax, 2);
        $discount = round((float) ($discount ?? 0), 2);

        return [
            'lines'           => $lines,
            'subtotal'        => $subtotal,
            'tax_amount'      => $tax,
            'discount_amount' => $discount,
            'grand_total'     => round($subtotal + $tax - $discount, 2),
        ];
    }
}
