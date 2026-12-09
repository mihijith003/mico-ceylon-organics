@extends('layouts.app')
@section('title', 'New GRN')

@section('content')
<div class="page-header d-flex align-items-center justify-content-between">
    <h1><i class="fas fa-truck-loading mr-2 text-info"></i>New Goods Received Note</h1>
    <a href="{{ route('grns.index') }}" class="btn btn-outline-secondary btn-sm"><i class="fas fa-arrow-left mr-1"></i> Back</a>
</div>

@include('grns._form', ['action' => route('grns.store'), 'grn' => null])
@endsection