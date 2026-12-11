@extends('layouts.app')
@section('title', 'Edit ' . $vi->inspection_number)

@section('content')
<div class="page-header d-flex align-items-center justify-content-between">
    <div>
        <h1><i class="fas fa-clipboard-list mr-2 text-info"></i>Edit Vehicle Inspection</h1>
        <small class="text-muted">{{ $vi->inspection_number }}</small>
    </div>
    <a href="{{ route('vehicle-inspections.show', $vi->id) }}" class="btn btn-outline-secondary btn-sm"><i class="fas fa-arrow-left mr-1"></i> Back</a>
</div>

@include('vehicle_inspections._form', ['action' => route('vehicle-inspections.update', $vi->id), 'vi' => $vi])
@endsection
