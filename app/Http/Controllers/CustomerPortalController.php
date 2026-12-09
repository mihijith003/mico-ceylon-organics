<?php

namespace App\Http\Controllers;

class CustomerPortalController extends Controller
{
    public function __construct()
    {
        $this->middleware(['auth', 'role:Customer']);
    }

    public function index()
    {
        return view('customer_portal.index');
    }
}
