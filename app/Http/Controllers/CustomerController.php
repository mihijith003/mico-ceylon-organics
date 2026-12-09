<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Services\CodeGenerator;
use App\Http\Requests\StoreCustomerRequest;
use App\Http\Requests\UpdateCustomerRequest;
use Illuminate\Http\Request;

class CustomerController extends Controller
{
    public function __construct()
    {
        $this->middleware(['auth', 'role:Admin']);
    }

    public function index()
    {
        return view('customers.index');
    }

    public function getData(Request $request)
    {
        $query = Customer::query();

        $totalData = $query->count();

        if ($request->filled('search.value')) {
            $search = $request->input('search.value');
            $query->where(function ($q) use ($search) {
                $q->where('customer_code', 'LIKE', "%{$search}%")
                  ->orWhere('name', 'LIKE', "%{$search}%")
                  ->orWhere('customer_type', 'LIKE', "%{$search}%")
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

        $customers = $query->latest('id')->offset($start)->limit($length)->get();

        $data = [];
        $i = $start + 1;
        foreach ($customers as $c) {
            $statusBadge = $c->status
                ? '<span class="badge badge-success px-2 py-1">Active</span>'
                : '<span class="badge badge-secondary px-2 py-1">Inactive</span>';

            $actions = '<div class="btn-group btn-group-sm">'
                . '<button class="btn btn-outline-info btn-sm btn-view-customer" data-id="' . $c->id . '" title="View"><i class="fas fa-eye"></i></button>'
                . '<button class="btn btn-outline-primary btn-sm btn-edit-customer" data-id="' . $c->id . '" title="Edit"><i class="fas fa-edit"></i></button>'
                . '<button class="btn btn-outline-' . ($c->status ? 'warning' : 'success') . ' btn-sm btn-toggle-customer" data-id="' . $c->id . '" title="' . ($c->status ? 'Deactivate' : 'Activate') . '">'
                . '<i class="fas fa-' . ($c->status ? 'ban' : 'check') . '"></i></button>'
                . '</div>';

            $data[] = [
                'id'            => $i++,
                'customer_code' => '<span class="badge badge-light border font-weight-bold">' . e($c->customer_code) . '</span>',
                'name'          => e($c->name),
                'customer_type' => e($c->customer_type ?? '—'),
                'contact_person'=> e($c->contact_person ?? '—'),
                'email'         => e($c->email ?? '—'),
                'city'          => e($c->city ?? '—'),
                'credit_limit'  => 'Rs. ' . number_format($c->credit_limit, 2),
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

    public function store(StoreCustomerRequest $request)
    {
        $customer = Customer::create(array_merge(
            $request->validated(),
            ['customer_code' => CodeGenerator::next('CUS')]
        ));

        return response()->json(['success' => true, 'message' => 'Customer added successfully.', 'customer' => $customer]);
    }

    public function show($id)
    {
        $customer = Customer::findOrFail($id);
        return response()->json($customer);
    }

    public function editData($id)
    {
        $customer = Customer::findOrFail($id);
        return response()->json($customer);
    }

    public function update(UpdateCustomerRequest $request, $id)
    {
        $customer = Customer::findOrFail($id);
        $customer->update($request->validated());

        return response()->json(['success' => true, 'message' => 'Customer updated successfully.']);
    }

    public function toggleStatus($id)
    {
        $customer = Customer::findOrFail($id);

        if ($customer->status) {
            $linked = $customer->users()->count();
            if ($linked > 0) {
                return response()->json([
                    'success' => false,
                    'message' => "Cannot deactivate: this customer is linked to {$linked} user account(s). Remove those links first.",
                ], 422);
            }
        }

        $customer->update(['status' => !$customer->status]);
        $label = $customer->status ? 'activated' : 'deactivated';

        return response()->json(['success' => true, 'message' => "Customer {$label} successfully."]);
    }
}
