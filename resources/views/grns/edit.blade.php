@extends('layouts.app')
@section('title', 'Edit ' . $grn->grn_number)

@section('content')
<div class="page-header d-flex align-items-center justify-content-between">
    <div>
        <h1><i class="fas fa-truck-loading mr-2 text-info"></i>Edit GRN</h1>
        <small class="text-muted">{{ $grn->grn_number }}</small>
    </div>
    <a href="{{ route('grns.show', $grn->id) }}" class="btn btn-outline-secondary btn-sm"><i class="fas fa-arrow-left mr-1"></i> Back</a>
</div>

@include('grns._form', ['action' => route('grns.update', $grn->id), 'grn' => $grn, 'selectedPoId' => null])
@endsection