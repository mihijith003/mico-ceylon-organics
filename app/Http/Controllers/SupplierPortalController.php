<?php

namespace App\Http\Controllers;

class SupplierPortalController extends Controller
{
    public function __construct()
    {
        $this->middleware(['auth', 'role:Supplier']);
    }

    public function index()
    {
        return view('supplier_portal.index');
    }
}
