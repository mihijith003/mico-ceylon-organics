@extends('layouts.app')
@section('title', 'Edit ' . $po->po_number)

@section('content')
<div class="page-header d-flex align-items-center justify-content-between">
    <div>
        <h1><i class="fas fa-file-invoice-dollar mr-2 text-info"></i>Edit Purchase Order</h1>
        <small class="text-muted">{{ $po->po_number }}</small>
    </div>
    <a href="{{ route('purchase-orders.show', $po->id) }}" class="btn btn-outline-secondary btn-sm"><i class="fas fa-arrow-left mr-1"></i> Back</a>
</div>

@include('purchase_orders._form', ['action' => route('purchase-orders.update', $po->id), 'po' => $po])
@endsection