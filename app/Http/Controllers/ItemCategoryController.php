<?php

namespace App\Http\Controllers;

use App\Models\ItemCategory;
use App\Services\CodeGenerator;
use App\Http\Requests\StoreItemCategoryRequest;
use App\Http\Requests\UpdateItemCategoryRequest;
use Illuminate\Http\Request;

class ItemCategoryController extends Controller
{
    public function __construct()
    {
        $this->middleware(['auth', 'role:Admin']);
    }

    public function index()
    {
        return view('item_categories.index');
    }

    public function getData(Request $request)
    {
        $query = ItemCategory::query();
        $totalData = $query->count();

        if ($request->filled('search.value')) {
            $search = $request->input('search.value');
            $query->where('code', 'LIKE', "%{$search}%")
                  ->orWhere('name', 'LIKE', "%{$search}%");
        }

        $totalFiltered = $query->count();
        $start  = (int) $request->input('start', 0);
        $length = (int) $request->input('length', 10);
        $cats   = $query->withCount('items')->latest('id')->offset($start)->limit($length)->get();

        $data = [];
        $i = $start + 1;
        foreach ($cats as $c) {
            $statusBadge = $c->status
                ? '<span class="badge badge-success px-2 py-1">Active</span>'
                : '<span class="badge badge-secondary px-2 py-1">Inactive</span>';

            $actions = '<div class="btn-group btn-group-sm">'
                . '<button class="btn btn-outline-primary btn-sm btn-edit-category" data-id="' . $c->id . '" title="Edit"><i class="fas fa-edit"></i></button>'
                . '<button class="btn btn-outline-' . ($c->status ? 'warning' : 'success') . ' btn-sm btn-toggle-category" data-id="' . $c->id . '" title="' . ($c->status ? 'Deactivate' : 'Activate') . '">'
                . '<i class="fas fa-' . ($c->status ? 'ban' : 'check') . '"></i></button>'
                . '</div>';

            $data[] = [
                'id'          => $i++,
                'code'        => '<span class="badge badge-light border font-weight-bold">' . e($c->code) . '</span>',
                'name'        => e($c->name),
                'items_count' => $c->items_count,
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

    public function store(StoreItemCategoryRequest $request)
    {
        $category = ItemCategory::create(array_merge(
            $request->validated(),
            ['code' => CodeGenerator::next('CAT')]
        ));

        return response()->json(['success' => true, 'message' => 'Category added.', 'category' => $category]);
    }

    public function editData($id)
    {
        return response()->json(ItemCategory::findOrFail($id));
    }

    public function update(UpdateItemCategoryRequest $request, $id)
    {
        ItemCategory::findOrFail($id)->update($request->validated());
        return response()->json(['success' => true, 'message' => 'Category updated.']);
    }

    public function toggleStatus($id)
    {
        $category = ItemCategory::findOrFail($id);

        if ($category->status) {
            $linked = $category->items()->count();
            if ($linked > 0) {
                return response()->json([
                    'success' => false,
                    'message' => "Cannot deactivate: {$linked} item(s) use this category.",
                ], 422);
            }
        }

        $category->update(['status' => !$category->status]);
        $label = $category->status ? 'activated' : 'deactivated';
        return response()->json(['success' => true, 'message' => "Category {$label}."]);
    }
}
