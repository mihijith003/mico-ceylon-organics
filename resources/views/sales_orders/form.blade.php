@extends('layouts.app')
@php $editing = isset($order); @endphp
@section('title', ($editing ? 'Edit ' . $order->so_number : 'New Sales Order'))

@section('content')
@include('layouts.production_navbar')

<div class="page-header d-flex align-items-center justify-content-between">
    <h1><i class="fas fa-file-signature mr-2 text-info"></i>{{ $editing ? 'Edit ' . $order->so_number : 'New Sales Order' }}</h1>
    <a href="{{ $editing ? route('sales-orders.show', $order->id) : route('sales-orders.index') }}" class="btn btn-outline-secondary btn-sm"><i class="fas fa-arrow-left mr-1"></i> Back</a>
</div>

@if($errors->any())
    <div class="alert alert-danger py-2 small">
        <ul class="mb-0 pl-3">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
    </div>
@endif

<form method="POST" action="{{ $editing ? route('sales-orders.update', $order->id) : route('sales-orders.store') }}">
    @csrf
    @if($editing) @method('PUT') @endif

    <div class="card shadow-sm border-0 mb-3">
        <div class="card-header py-2 bg-transparent border-bottom"><h6 class="mb-0 font-weight-bold">Order Details</h6></div>
        <div class="card-body">
            <div class="row">
                <div class="col-md-4 mb-3">
                    <label class="small font-weight-bold">Customer <span class="text-danger">*</span></label>
                    <select name="customer_id" id="customerSelect" class="form-control form-control-sm" required style="width:100%">
                        <option value="">— Select customer —</option>
                        @foreach($customers as $c)
                            <option value="{{ $c->id }}" {{ old('customer_id', $order->customer_id ?? '') == $c->id ? 'selected' : '' }}>{{ $c->customer_code }} — {{ $c->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-4 mb-3">
                    <label class="small font-weight-bold">Order Date <span class="text-danger">*</span></label>
                    <input type="date" name="order_date" class="form-control form-control-sm" required
                        value="{{ old('order_date', $editing ? $order->order_date->format('Y-m-d') : today()->format('Y-m-d')) }}">
                </div>
                <div class="col-md-4 mb-3">
                    <label class="small font-weight-bold">Required Date</label>
                    <input type="date" name="required_date" class="form-control form-control-sm"
                        value="{{ old('required_date', $editing ? $order->required_date?->format('Y-m-d') : '') }}">
                </div>
                <div class="col-12">
                    <label class="small font-weight-bold">Notes</label>
                    <textarea name="notes" rows="2" maxlength="2000" class="form-control form-control-sm">{{ old('notes', $order->notes ?? '') }}</textarea>
                </div>
            </div>
        </div>
    </div>

    @include('sales_orders._lines', ['showPrice' => true])

    <div class="d-flex justify-content-end mb-4">
        <button type="submit" name="action" value="draft" class="btn btn-outline-info btn-sm font-weight-bold px-4 mr-2"><i class="fas fa-save mr-1"></i> Save Draft</button>
        <button type="submit" name="action" value="submit" class="btn btn-info btn-sm font-weight-bold px-4"><i class="fas fa-paper-plane mr-1"></i> Save &amp; Submit</button>
    </div>
</form>
@endsection

@push('scripts')
<script>$(function () { $('#customerSelect').select2({ theme: 'bootstrap4', width: '100%' }); });</script>
@endpush
