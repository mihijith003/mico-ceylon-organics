<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use App\Models\Supplier;
use App\Models\Customer;
use App\Http\Requests\StoreUserRequest;
use App\Http\Requests\UpdateUserRequest;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;

class UserController extends Controller
{
    public function __construct()
    {
        $this->middleware(['auth', 'role:Admin']);
    }

    public function index()
    {
        return view('users.index');
    }

    public function getData(Request $request)
    {
        $query = User::with(['roles', 'supplier', 'customer']);
        $totalData = User::count();

        if ($request->filled('search.value')) {
            $search = $request->input('search.value');
            $query->where(function ($q) use ($search) {
                $q->where('name', 'LIKE', "%{$search}%")->orWhere('email', 'LIKE', "%{$search}%");
            });
        }
        if ($request->filled('role')) {
            $query->whereHas('roles', fn ($q) => $q->where('name', $request->input('role')));
        }
        if ($request->filled('status')) {
            $query->where('is_active', (bool) $request->input('status'));
        }

        $totalFiltered = $query->count();
        $start  = (int) $request->input('start', 0);
        $length = (int) $request->input('length', 10);
        $users  = $query->latest('id')->offset($start)->limit($length)->get();

        $data = [];
        $i = $start + 1;
        foreach ($users as $u) {
            $linked = $u->supplier?->name ?? $u->customer?->name;

            $data[] = [
                'id'        => $i++,
                'name'      => e($u->name),
                'email'     => e($u->email),
                'role'      => '<span class="badge badge-light border px-2 py-1">' . e($u->getRoleNames()->first() ?? '—') . '</span>',
                'linked_to' => e($linked ?? '—'),
                'status'    => $this->activeBadge($u->is_active),
                'actions'   => '<div class="btn-group btn-group-sm">'
                    . '<a href="' . route('master.users.edit', $u->id) . '" class="btn btn-outline-primary btn-sm" title="Edit"><i class="fas fa-edit"></i></a>'
                    . '<button class="btn btn-outline-' . ($u->is_active ? 'warning' : 'success') . ' btn-sm btn-toggle-user" data-id="' . $u->id . '" title="' . ($u->is_active ? 'Deactivate' : 'Activate') . '">'
                    . '<i class="fas fa-' . ($u->is_active ? 'ban' : 'check') . '"></i></button>'
                    . '</div>',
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
        $roles     = Role::orderBy('name')->get();
        $suppliers = Supplier::where('status', true)->orderBy('name')->get();
        $customers = Customer::where('status', true)->orderBy('name')->get();
        return view('users.create', compact('roles', 'suppliers', 'customers'));
    }

    public function store(StoreUserRequest $request)
    {
        $user = User::create([
            'name'        => $request->name,
            'email'       => $request->email,
            'password'    => Hash::make($request->password),
            'is_active'   => true,
            'supplier_id' => $request->role === 'Supplier' ? $request->supplier_id : null,
            'customer_id' => $request->role === 'Customer' ? $request->customer_id : null,
        ]);

        $user->assignRole($request->role);

        return redirect()->route('master.users.index')
            ->with('success', 'User created successfully.');
    }

    public function edit($id)
    {
        $user      = User::with('roles')->findOrFail($id);
        $roles     = Role::orderBy('name')->get();
        $suppliers = Supplier::where('status', true)->orderBy('name')->get();
        $customers = Customer::where('status', true)->orderBy('name')->get();
        return view('users.edit', compact('user', 'roles', 'suppliers', 'customers'));
    }

    public function update(UpdateUserRequest $request, $id)
    {
        $user = User::findOrFail($id);

        $data = [
            'name'        => $request->name,
            'email'       => $request->email,
            'supplier_id' => $request->role === 'Supplier' ? $request->supplier_id : null,
            'customer_id' => $request->role === 'Customer' ? $request->customer_id : null,
        ];

        if ($request->filled('password')) {
            $data['password'] = Hash::make($request->password);
        }

        $user->update($data);
        $user->syncRoles([$request->role]);

        return redirect()->route('master.users.index')
            ->with('success', 'User updated successfully.');
    }

    public function toggleStatus($id)
    {
        $user = User::findOrFail($id);

        if ($user->id === auth()->id()) {
            return response()->json(['success' => false, 'message' => 'You cannot deactivate your own account.'], 422);
        }

        $user->update(['is_active' => !$user->is_active]);
        $label = $user->is_active ? 'activated' : 'deactivated';

        return response()->json(['success' => true, 'message' => "User {$label}."]);
    }
}
