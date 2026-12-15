@extends('layouts.app')
@section('title', 'Production')

@section('content')
<div class="page-header">
    <h1><i class="fas fa-industry mr-2 text-primary"></i>Production</h1>
</div>

<div class="card shadow-sm border-0">
    <div class="card-body text-center py-5">
        <h4 class="font-weight-bold text-primary">Welcome, {{ auth()->user()->name }}</h4>
        <p class="text-muted">Open a batch to follow it through raw issue, cutting, drying and completion.</p>
        <a href="{{ route('production.batches.index') }}" class="btn btn-primary"><i class="fas fa-boxes mr-1"></i> Production Batches</a>
    </div>
</div>
@endsection
