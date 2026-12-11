@extends('layouts.app')
@section('title', 'New Production Run')

@section('content')
@include('layouts.production_navbar')

<div class="page-header d-flex align-items-center justify-content-between">
    <h1><i class="fas fa-industry mr-2 text-info"></i>New Production &amp; Costing Run</h1>
    <a href="{{ route('production-orders.index') }}" class="btn btn-outline-secondary btn-sm"><i class="fas fa-arrow-left mr-1"></i> Back</a>
</div>

@include('production_orders._form', ['action' => route('production-orders.store'), 'order' => null])
@endsection
