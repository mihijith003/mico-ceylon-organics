@extends('layouts.app')
@section('title', 'Edit ' . $order->production_number)

@section('content')
@include('layouts.production_navbar')

<div class="page-header d-flex align-items-center justify-content-between">
    <div>
        <h1><i class="fas fa-industry mr-2 text-info"></i>Edit Production Run</h1>
        <small class="text-muted">{{ $order->production_number }}</small>
    </div>
    <a href="{{ route('production-orders.show', $order->id) }}" class="btn btn-outline-secondary btn-sm"><i class="fas fa-arrow-left mr-1"></i> Back</a>
</div>

@include('production_orders._form', ['action' => route('production-orders.update', $order->id), 'order' => $order])
@endsection
