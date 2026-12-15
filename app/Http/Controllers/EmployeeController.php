<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreEmployeeRequest;
use App\Http\Requests\UpdateEmployeeRequest;
use App\Models\Employee;
use App\Models\User;
use App\Services\CodeGenerator;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class EmployeeController extends Controller
{
    public function __construct()
    {
        $this->middleware(['auth', 'role:Admin']);
    }

    public function index()
    {
        // Only accounts that can work on the floor may be linked.
        $users = User::whereHas('roles', fn ($q) => $q->whereIn('name', ['Admin', 'Production Staff']))
            ->orderBy('name')->get(['id', 'name', 'email']);

        return view('employees.index', ['users' => $users, 'designations' => Employee::DESIGNATIONS]);
    }

    public function getData(Request $request)
    {
        $query = Employee::with('user');
        $totalData = Employee::count();

        if ($request->filled('search.value')) {
            $search = $request->input('search.value');
            $query->where(function ($q) use ($search) {
                $q->where('employee_code', 'LIKE', "%{$search}%")
                  ->orWhere('name', 'LIKE', "%{$search}%")
                  ->orWhere('phone', 'LIKE', "%{$search}%");
            });
        }

        $totalFiltered = $query->count();
        $start  = (int) $request->input('start', 0);
        $length = (int) $request->input('length', 10);
        $rows   = $query->latest('id')->offset($start)->limit($length)->get();

        $data = [];
        $i = $start + 1;
        foreach ($rows as $e) {
            $data[] = [
                'id'            => $i++,
                'employee_code' => '<span class="badge badge-light border font-weight-bold">' . e($e->employee_code) . '</span>',
                'name'          => e($e->name),
                'designation'   => e(Employee::DESIGNATIONS[$e->designation] ?? $e->designation),
                'phone'         => e($e->phone ?? '—'),
                'user'          => e($e->user->email ?? '—'),
                'status'        => $this->activeBadge($e->status),
                'actions'       => $this->rowActions($e->id, $e->status),
            ];
        }

        return response()->json([
            'draw'            => (int) $request->input('draw'),
            'recordsTotal'    => $totalData,
            'recordsFiltered' => $totalFiltered,
            'data'            => $data,
        ]);
    }

    public function store(StoreEmployeeRequest $request)
    {
        DB::transaction(fn () => Employee::create(
            $request->validated() + ['employee_code' => CodeGenerator::next('EMP')]
        ));

        return response()->json(['success' => true, 'message' => 'Employee added.']);
    }

    public function editData($id)
    {
        return response()->json(Employee::findOrFail($id));
    }

    public function update(UpdateEmployeeRequest $request, $id)
    {
        Employee::findOrFail($id)->update($request->validated());

        return response()->json(['success' => true, 'message' => 'Employee updated.']);
    }

    public function toggleStatus($id)
    {
        $employee = Employee::findOrFail($id);

        if ($employee->status && $employee->isInOpenWork()) {
            return response()->json([
                'success' => false,
                'message' => 'Cannot deactivate: this employee has unfinished cutting or drying work.',
            ], 422);
        }

        $employee->update(['status' => ! $employee->status]);
        $label = $employee->status ? 'activated' : 'deactivated';

        return response()->json(['success' => true, 'message' => "Employee {$label}."]);
    }
}
