@extends('layouts.app')
@section('title', 'New Purchase Order')

@section('content')
<div class="page-header d-flex align-items-center justify-content-between">
    <h1><i class="fas fa-file-invoice-dollar mr-2 text-info"></i>New Purchase Order</h1>
    <a href="{{ route('purchase-orders.index') }}" class="btn btn-outline-secondary btn-sm"><i class="fas fa-arrow-left mr-1"></i> Back</a>
</div>

@include('purchase_orders._form', ['action' => route('purchase-orders.store'), 'po' => null])
@endsection