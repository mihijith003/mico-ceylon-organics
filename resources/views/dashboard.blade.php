@extends('layouts.app')
@section('title', 'Dashboard — Mico Ceylon Organics')

@section('content')
<div class="page-header d-flex align-items-center justify-content-between">
    <h1><i class="fas fa-tachometer-alt mr-2 text-success"></i>Dashboard</h1>
    <small class="text-muted">{{ now()->format('D, d M Y') }}</small>
</div>

{{-- Master File Stats --}}
<h6 class="font-weight-bold text-muted text-uppercase mb-2" style="font-size: 11px; letter-spacing: .08em;">Master Files</h6>
<div class="row mb-4">
    <div class="col-xl-2 col-md-4 col-6 mb-3">
        <x-stat-card title="Suppliers" :value="$stats['suppliers']" icon="fas fa-truck" color="success" />
    </div>
    <div class="col-xl-2 col-md-4 col-6 mb-3">
        <x-stat-card title="Customers" :value="$stats['customers']" icon="fas fa-users" color="primary" />
    </div>
    <div class="col-xl-2 col-md-4 col-6 mb-3">
        <x-stat-card title="Total Items" :value="$stats['items']" icon="fas fa-boxes" color="info" />
    </div>
    <div class="col-xl-2 col-md-4 col-6 mb-3">
        <x-stat-card title="Raw Fruits" :value="$stats['raw_fruit_items']" icon="fas fa-apple-alt" color="warning" />
    </div>
    <div class="col-xl-2 col-md-4 col-6 mb-3">
        <x-stat-card title="Finished Products" :value="$stats['finished_items']" icon="fas fa-box" color="success" />
    </div>
    <div class="col-xl-2 col-md-4 col-6 mb-3">
        <x-stat-card title="Locations" :value="$stats['locations']" icon="fas fa-warehouse" color="secondary" />
    </div>
</div>

{{-- Inventory & PO --}}
<h6 class="font-weight-bold text-muted text-uppercase mb-2" style="font-size: 11px; letter-spacing: .08em;">Inventory & Purchase Orders</h6>
<div class="row mb-4">
    <div class="col-xl-3 col-md-6 mb-3">
        <a href="{{ route('stock.index') }}" class="text-decoration-none">
            <x-stat-card title="Stock Valuation (Rs.)" :value="number_format($stats['stock_valuation'], 2)" icon="fas fa-cubes" color="info" />
        </a>
    </div>
    <div class="col-xl-3 col-md-6 mb-3">
        <a href="{{ route('purchase-orders.index') }}" class="text-decoration-none">
            <x-stat-card title="Open Purchase Orders" :value="$stats['open_pos']" icon="fas fa-file-invoice" color="warning" />
        </a>
    </div>
    <div class="col-xl-3 col-md-6 mb-3">
        <a href="{{ route('grns.index') }}" class="text-decoration-none">
            <x-stat-card title="Pending Draft GRNs" :value="$stats['pending_grns']" icon="fas fa-dolly" color="primary" />
        </a>
    </div>
    <div class="col-xl-3 col-md-6 mb-3">
        <a href="{{ route('stock.index') }}" class="text-decoration-none">
            <x-stat-card title="Low Stock Alerts" :value="$stats['low_stock']" icon="fas fa-exclamation-triangle" color="danger" />
        </a>
    </div>
</div>
@endsection
