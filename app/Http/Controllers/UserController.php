<?php

namespace App\Http\Controllers;

use App\Models\User;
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
        $users = User::with(['roles', 'supplier', 'customer'])->latest()->get();
        return view('users.index', compact('users'));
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
            'supplier_id' => $request->supplier_id,
            'customer_id' => $request->customer_id,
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
            'supplier_id' => $request->supplier_id,
            'customer_id' => $request->customer_id,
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
