@extends('layouts.app')
@section('title', 'Supplier Portal')

@section('content')
<div class="page-header">
    <h1><i class="fas fa-truck mr-2 text-success"></i>Supplier Portal</h1>
</div>

<div class="row">
    <div class="col-12">
        <div class="card shadow-sm border-0">
            <div class="card-body text-center py-5">
                <i class="fas fa-truck fa-4x text-success mb-3 d-block"></i>
                <h4 class="font-weight-bold text-success">Welcome, {{ auth()->user()->name }}</h4>
                @if(auth()->user()->supplier)
                    <p class="text-muted">{{ auth()->user()->supplier->supplier_code }} — {{ auth()->user()->supplier->name }}</p>
                @endif
                <hr class="w-25 mx-auto">
                <p class="text-muted mb-0">The supplier portal is coming soon.</p>
                <small class="text-muted">Purchase orders, GRN history and delivery confirmations will be available here.</small>
            </div>
        </div>
    </div>
</div>
@endsection
