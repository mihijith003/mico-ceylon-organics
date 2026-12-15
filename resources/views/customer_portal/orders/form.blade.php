@extends('layouts.app')
@php $editing = isset($order); @endphp
@section('title', $editing ? 'Edit ' . $order->so_number : 'Place an Order')

@section('content')
<div class="page-header d-flex align-items-center justify-content-between">
    <h1><i class="fas fa-clipboard-list mr-2 text-primary"></i>{{ $editing ? 'Edit ' . $order->so_number : 'Place an Order' }}</h1>
    <a href="{{ $editing ? route('customer.orders.show', $order->id) : route('customer.orders.index') }}" class="btn btn-outline-secondary btn-sm"><i class="fas fa-arrow-left mr-1"></i> Back</a>
</div>

@if($errors->any())
    <div class="alert alert-danger py-2 small">
        <ul class="mb-0 pl-3">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
    </div>
@endif

<form method="POST" action="{{ $editing ? route('customer.orders.update', $order->id) : route('customer.orders.store') }}">
    @csrf
    @if($editing) @method('PUT') @endif

    <div class="card shadow-sm border-0 mb-3">
        <div class="card-header py-2 bg-transparent border-bottom"><h6 class="mb-0 font-weight-bold">Order Details</h6></div>
        <div class="card-body">
            <div class="row">
                <div class="col-md-4 mb-3">
                    <label class="small font-weight-bold">Required By</label>
                    <input type="date" name="required_date" class="form-control form-control-sm" min="{{ today()->format('Y-m-d') }}"
                        value="{{ old('required_date', $editing ? $order->required_date?->format('Y-m-d') : '') }}">
                </div>
                <div class="col-md-8 mb-3">
                    <label class="small font-weight-bold">Notes</label>
                    <textarea name="notes" rows="2" maxlength="2000" class="form-control form-control-sm">{{ old('notes', $order->notes ?? '') }}</textarea>
                </div>
            </div>
        </div>
    </div>

    @include('sales_orders._lines', ['showPrice' => false])

    <div class="d-flex justify-content-end mb-4">
        <button type="submit" name="action" value="draft" class="btn btn-outline-primary btn-sm font-weight-bold px-4 mr-2"><i class="fas fa-save mr-1"></i> Save Draft</button>
        <button type="submit" name="action" value="submit" class="btn btn-success btn-sm font-weight-bold px-4"><i class="fas fa-paper-plane mr-1"></i> Send for Approval</button>
    </div>
</form>
@endsection
