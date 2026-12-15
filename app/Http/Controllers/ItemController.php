<?php

namespace App\Http\Controllers;

use App\Models\Item;
use App\Models\ItemCategory;
use App\Models\Uom;
use App\Services\CodeGenerator;
use App\Http\Requests\StoreItemRequest;
use App\Http\Requests\UpdateItemRequest;
use Illuminate\Http\Request;

class ItemController extends Controller
{
    public function __construct()
    {
        $this->middleware(['auth', 'role:Admin']);
    }

    public function index()
    {
        return view('items.index');
    }

    public function getData(Request $request)
    {
        $query = Item::with(['category', 'uom']);
        $totalData = $query->count();

        if ($request->filled('search.value')) {
            $search = $request->input('search.value');
            $query->where(function ($q) use ($search) {
                $q->where('item_code', 'LIKE', "%{$search}%")
                  ->orWhere('name', 'LIKE', "%{$search}%")
                  ->orWhere('fruit_variety', 'LIKE', "%{$search}%");
            });
        }

        if ($request->filled('item_type')) {
            $query->where('item_type', $request->item_type);
        }

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        $totalFiltered = $query->count();
        $start  = (int) $request->input('start', 0);
        $length = (int) $request->input('length', 10);
        $items  = $query->latest('id')->offset($start)->limit($length)->get();

        $typeLabels = [
            'raw_fruit'       => '<span class="badge badge-warning text-dark px-2 py-1">Raw Fruit</span>',
            'finished_product'=> '<span class="badge badge-success px-2 py-1">Finished Product</span>',
            'packaging'       => '<span class="badge badge-info px-2 py-1">Packaging</span>',
        ];

        $data = [];
        $i = $start + 1;
        foreach ($items as $item) {
            $statusBadge = $item->status
                ? '<span class="badge badge-success px-2 py-1">Active</span>'
                : '<span class="badge badge-secondary px-2 py-1">Inactive</span>';

            $actions = '<div class="btn-group btn-group-sm">'
                . '<a href="' . route('master.items.show', $item->id) . '" class="btn btn-outline-info btn-sm" title="View"><i class="fas fa-eye"></i></a>'
                . '<a href="' . route('master.items.edit', $item->id) . '" class="btn btn-outline-primary btn-sm" title="Edit"><i class="fas fa-edit"></i></a>'
                . '<button class="btn btn-outline-' . ($item->status ? 'warning' : 'success') . ' btn-sm btn-toggle-item" data-id="' . $item->id . '" title="' . ($item->status ? 'Deactivate' : 'Activate') . '">'
                . '<i class="fas fa-' . ($item->status ? 'ban' : 'check') . '"></i></button>'
                . '</div>';

            $data[] = [
                'id'            => $i++,
                'item_code'     => '<span class="badge badge-light border font-weight-bold">' . e($item->item_code) . '</span>',
                'name'          => e($item->name),
                'item_type'     => $typeLabels[$item->item_type] ?? e($item->item_type),
                'category'      => e($item->category->name ?? '—'),
                'uom'           => e($item->uom->code ?? '—'),
                'fruit_variety' => e($item->fruit_variety ?? '—'),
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

    public function create()
    {
        $categories = ItemCategory::where('status', true)->orderBy('name')->get();
        $uoms       = Uom::where('status', true)->orderBy('code')->get();
        $rawFruits  = Item::where('item_type', 'raw_fruit')->where('status', true)->orderBy('name')->get(['id', 'item_code', 'name']);

        return view('items.create', compact('categories', 'uoms', 'rawFruits'));
    }

    public function store(StoreItemRequest $request)
    {
        $item = Item::create(array_merge(
            $this->productionFields($request->validated()),
            ['item_code' => CodeGenerator::next('ITM')]
        ));

        return redirect()->route('master.items.show', $item->id)
            ->with('success', 'Item created successfully.');
    }

    public function show($id)
    {
        $item = Item::with(['category', 'uom', 'suppliers', 'sourceItem'])->findOrFail($id);
        return view('items.show', compact('item'));
    }

    public function edit($id)
    {
        $item       = Item::findOrFail($id);
        $categories = ItemCategory::where('status', true)->orderBy('name')->get();
        $uoms       = Uom::where('status', true)->orderBy('code')->get();
        // Keep the current source fruit selectable even if it has since been deactivated.
        $rawFruits  = Item::where('item_type', 'raw_fruit')
            ->where('id', '!=', $item->id)
            ->where(fn ($q) => $q->where('status', true)->orWhere('id', $item->source_item_id))
            ->orderBy('name')->get(['id', 'item_code', 'name']);

        return view('items.edit', compact('item', 'categories', 'uoms', 'rawFruits'));
    }

    public function update(UpdateItemRequest $request, $id)
    {
        Item::findOrFail($id)->update($this->productionFields($request->validated()));

        return redirect()->route('master.items.show', $id)
            ->with('success', 'Item updated successfully.');
    }

    /** Source fruit and yield only mean something on finished products. */
    private function productionFields(array $data): array
    {
        if ($data['item_type'] !== 'finished_product') {
            $data['source_item_id'] = null;
            $data['yield_ratio'] = null;
        }

        return $data;
    }

    public function toggleStatus($id)
    {
        $item = Item::findOrFail($id);

        if ($item->status) {
            $stock = $item->stockBatches()->count() + $item->stockTransactions()->count();
            if ($stock > 0) {
                return response()->json([
                    'success' => false,
                    'message' => "Cannot deactivate: this item has {$stock} stock batch/transaction record(s).",
                ], 422);
            }

            $derived = $item->derivedProducts()->count();
            if ($derived > 0) {
                return response()->json([
                    'success' => false,
                    'message' => "Cannot deactivate: {$derived} finished product(s) are made from this fruit.",
                ], 422);
            }

            $linked = $item->supplierItems()->count();
            if ($linked > 0) {
                return response()->json([
                    'success' => false,
                    'message' => "Cannot deactivate: {$linked} supplier link(s) exist for this item.",
                ], 422);
            }
        }

        $item->update(['status' => !$item->status]);
        $label = $item->status ? 'activated' : 'deactivated';
        return response()->json(['success' => true, 'message' => "Item {$label}."]);
    }
}