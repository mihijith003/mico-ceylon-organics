@extends('layouts.app')
@section('title', 'New Vehicle Inspection')

@section('content')
<div class="page-header d-flex align-items-center justify-content-between">
    <h1><i class="fas fa-clipboard-list mr-2 text-info"></i>New Vehicle Inspection</h1>
    <a href="{{ route('vehicle-inspections.index') }}" class="btn btn-outline-secondary btn-sm"><i class="fas fa-arrow-left mr-1"></i> Back</a>
</div>

@include('vehicle_inspections._form', ['action' => route('vehicle-inspections.store'), 'vi' => null])
@endsection
