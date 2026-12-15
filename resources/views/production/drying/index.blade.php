@extends('layouts.app')
@section('title', 'Drying')

@section('content')
@include('layouts.production_navbar')

@php $dryerList = \App\Models\Dryer::orderBy('dryer_code')->get(['id', 'dryer_code']); @endphp

<div class="page-header d-flex align-items-center justify-content-between">
    <h1><i class="fas fa-fire mr-2 text-warning"></i>Drying</h1>
    <small class="text-muted">Load and unload dryers from the batch page.</small>
</div>

<div class="row mb-3">
    <div class="col-6 col-lg-4 mb-2"><x-stat-card title="Dryers in use" :value="$stats['in_use'] . ' of ' . $stats['active']" icon="fas fa-fire" color="warning" /></div>
    <div class="col-6 col-lg-4 mb-2"><x-stat-card title="Free dryers" :value="$stats['active'] - $stats['in_use']" icon="fas fa-check" color="success" /></div>
    <div class="col-6 col-lg-4 mb-2"><x-stat-card title="Fruit in dryers (kg)" :value="number_format($stats['loaded'], 3)" icon="fas fa-weight" color="primary" /></div>
</div>

<div class="row mb-3">
    @foreach($dryers as $d)
        @php $run = $d->openRun; $st = $standing[$d->id] ?? null; @endphp
        <div class="col-6 col-md-4 col-xl-3 mb-2">
            <div class="card shadow-sm border-0 h-100 {{ $run ? 'border-left-warning' : '' }}" style="{{ $run ? 'border-left:4px solid #f6c23e !important' : 'border-left:4px solid #1cc88a !important' }}">
                <div class="card-body py-2 px-3 small">
                    <div class="d-flex justify-content-between"><strong>{{ $d->dryer_code }}</strong>
                        @if($run)<span class="badge badge-warning text-dark">In use</span>@elseif($d->status === 'maintenance')<span class="badge badge-secondary">Maintenance</span>@else<span class="badge badge-success">Free</span>@endif
                    </div>
                    @if($run)
                        <div><a href="{{ route('production.batches.show', $run->production_batch_id) }}">{{ $run->productionBatch->batch_no }}</a> · {{ $run->productionBatch->productionOrder->item->name ?? '' }}</div>
                        <div class="text-muted">{{ number_format((float) $run->loaded_qty, 3) }} kg since {{ $run->loaded_at->format('H:i') }}</div>
                        @if($st && $st['overdue'])<span class="badge badge-danger">CHECK OVERDUE · {{ $st['minutes'] }} min</span>@endif
                    @else
                        <div class="text-muted">{{ $d->capacity_kg ? 'Holds ' . number_format((float) $d->capacity_kg, 0) . ' kg' : 'Capacity not set' }}</div>
                    @endif
                </div>
            </div>
        </div>
    @endforeach
</div>

<div class="card shadow-sm border-0">
    <div class="card-header py-2 bg-transparent border-bottom"><h6 class="mb-0 font-weight-bold">Drying Runs</h6></div>
    <div class="card-body p-3">
        <div class="row mb-2">
            <div class="col-md-2 mb-1">
                <select id="fStatus" class="form-control form-control-sm"><option value="">All</option><option value="running">Running</option><option value="completed">Completed</option><option value="aborted">Aborted</option></select>
            </div>
            <div class="col-md-2 mb-1">
                <select id="fDryer" class="form-control form-control-sm"><option value="">All Dryers</option>@foreach($dryerList as $d)<option value="{{ $d->id }}">{{ $d->dryer_code }}</option>@endforeach</select>
            </div>
            <div class="col-md-2 mb-1"><input type="date" id="fFrom" class="form-control form-control-sm" title="Loaded from"></div>
            <div class="col-md-2 mb-1"><input type="date" id="fTo" class="form-control form-control-sm" title="Loaded to"></div>
            <div class="col-md-1 mb-1"><button id="btnReset" class="btn btn-outline-secondary btn-sm w-100" title="Reset"><i class="fas fa-redo"></i></button></div>
        </div>
        <div class="table-responsive">
            <table id="runTable" class="table table-bordered table-striped table-hover table-sm nowrap w-100 mb-0" style="font-size:.85rem;">
                <thead class="thead-light">
                    <tr><th style="width:40px">#</th><th>DRYER</th><th>BATCH</th><th>PRODUCT</th><th>LOADED</th><th>UNLOADED</th><th class="text-right">IN (KG)</th><th class="text-right">DRIED (KG)</th><th>READINGS</th><th>STATUS</th></tr>
                </thead>
                <tbody></tbody>
            </table>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
$(function () {
    var table = $('#runTable').DataTable({
        processing: true, serverSide: true, ordering: false,
        ajax: {
            url: "{{ route('production.drying.data') }}", type: 'POST',
            headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') },
            data: function (d) { d.status = $('#fStatus').val(); d.dryer_id = $('#fDryer').val(); d.from = $('#fFrom').val(); d.to = $('#fTo').val(); }
        },
        columns: [
            { data: 'id' }, { data: 'dryer' }, { data: 'batch' }, { data: 'product' }, { data: 'loaded' }, { data: 'unloaded' },
            { data: 'loaded_qty', className: 'text-right' }, { data: 'dried', className: 'text-right' }, { data: 'readings' }, { data: 'status' }
        ]
    });
    $('#fStatus, #fDryer, #fFrom, #fTo').on('change', function () { table.draw(); });
    $('#btnReset').on('click', function () { $('#fStatus, #fDryer, #fFrom, #fTo').val(''); table.draw(); });
});
</script>
@endpush
