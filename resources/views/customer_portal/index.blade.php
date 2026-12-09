@extends('layouts.app')
@section('title', 'Customer Portal')

@section('content')
<div class="page-header">
    <h1><i class="fas fa-store mr-2 text-primary"></i>Customer Portal</h1>
</div>

<div class="row">
    <div class="col-12">
        <div class="card shadow-sm border-0">
            <div class="card-body text-center py-5">
                <i class="fas fa-store fa-4x text-primary mb-3 d-block"></i>
                <h4 class="font-weight-bold text-primary">Welcome, {{ auth()->user()->name }}</h4>
                @if(auth()->user()->customer)
                    <p class="text-muted">{{ auth()->user()->customer->customer_code }} — {{ auth()->user()->customer->name }}</p>
                @endif
                <hr class="w-25 mx-auto">
                <p class="text-muted mb-0">The customer portal is coming soon.</p>
                <small class="text-muted">Order history, invoices and delivery tracking will be available here.</small>
            </div>
        </div>
    </div>
</div>
@endsection
