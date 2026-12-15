<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreDryerRequest;
use App\Http\Requests\UpdateDryerRequest;
use App\Models\Dryer;
use App\Services\CodeGenerator;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DryerController extends Controller
{
    private const STATE_BADGES = [
        'available'   => '<span class="badge badge-success px-2 py-1">Available</span>',
        'in_use'      => '<span class="badge badge-primary px-2 py-1">In Use</span>',
        'maintenance' => '<span class="badge badge-warning text-dark px-2 py-1">Maintenance</span>',
    ];

    public function __construct()
    {
        $this->middleware(['auth', 'role:Admin']);
    }

    public function index()
    {
        return view('dryers.index');
    }

    public function getData(Request $request)
    {
        $query = Dryer::query();
        $totalData = Dryer::count();

        if ($request->filled('search.value')) {
            $search = $request->input('search.value');
            $query->where(function ($q) use ($search) {
                $q->where('dryer_code', 'LIKE', "%{$search}%")
                  ->orWhere('name', 'LIKE', "%{$search}%");
            });
        }

        $totalFiltered = $query->count();
        $start  = (int) $request->input('start', 0);
        $length = (int) $request->input('length', 10);
        $rows   = $query->orderBy('dryer_code')->offset($start)->limit($length)->get();

        $data = [];
        $i = $start + 1;
        foreach ($rows as $d) {
            $range = ($d->min_temp_c === null && $d->max_temp_c === null)
                ? '<span class="text-muted">Not set</span>'
                : e(($d->min_temp_c ?? '…') . ' – ' . ($d->max_temp_c ?? '…') . ' °C');

            $data[] = [
                'id'         => $i++,
                'dryer_code' => '<span class="badge badge-light border font-weight-bold">' . e($d->dryer_code) . '</span>',
                'name'       => e($d->name),
                'capacity'   => $d->capacity_kg === null ? '—' : number_format((float) $d->capacity_kg, 3),
                'range'      => $range,
                'state'      => self::STATE_BADGES[$d->status] ?? e($d->status),
                'status'     => $this->activeBadge($d->is_active),
                'actions'    => $this->rowActions($d->id, $d->is_active),
            ];
        }

        return response()->json([
            'draw'            => (int) $request->input('draw'),
            'recordsTotal'    => $totalData,
            'recordsFiltered' => $totalFiltered,
            'data'            => $data,
        ]);
    }

    public function store(StoreDryerRequest $request)
    {
        DB::transaction(function () use ($request) {
            $data = $request->validated();
            $data['status'] = $data['status'] ?? 'available';

            Dryer::create($data + ['dryer_code' => CodeGenerator::next('DRY', 2)]);
        });

        return response()->json(['success' => true, 'message' => 'Dryer added.']);
    }

    public function editData($id)
    {
        return response()->json(Dryer::findOrFail($id));
    }

    public function update(UpdateDryerRequest $request, $id)
    {
        DB::transaction(function () use ($request, $id) {
            $dryer = Dryer::lockForUpdate()->findOrFail($id);
            $data  = $request->validated();

            // A loaded dryer keeps its state until it is unloaded.
            if (empty($data['status']) || $dryer->openRun()->exists()) {
                unset($data['status']);
            }

            $dryer->update($data);
        });

        return response()->json(['success' => true, 'message' => 'Dryer updated.']);
    }

    public function toggleStatus($id)
    {
        return DB::transaction(function () use ($id) {
            $dryer = Dryer::lockForUpdate()->findOrFail($id);

            if ($dryer->is_active && $dryer->openRun()->exists()) {
                return response()->json([
                    'success' => false,
                    'message' => "Cannot deactivate: {$dryer->dryer_code} is loaded. Unload it first.",
                ], 422);
            }

            $dryer->update(['is_active' => ! $dryer->is_active]);
            $label = $dryer->is_active ? 'activated' : 'deactivated';

            return response()->json(['success' => true, 'message' => "Dryer {$label}."]);
        });
    }
}
