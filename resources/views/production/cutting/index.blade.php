@extends('layouts.app')
@section('title', 'Cutting Logs')

@section('content')
@include('layouts.production_navbar')

@php
    $employees = \App\Models\Employee::orderBy('name')->get(['id', 'name']);
    $shapes = \App\Models\CutShape::orderBy('name')->get(['id', 'name']);
@endphp

<div class="page-header d-flex align-items-center justify-content-between">
    <h1><i class="fas fa-cut mr-2 text-primary"></i>Cutting Logs</h1>
    <small class="text-muted">Start and finish cutting from the batch page.</small>
</div>

<div class="row mb-3">
    <div class="col-6 col-lg-4 mb-2"><x-stat-card title="Cutting now" :value="$stats['open']" icon="fas fa-cut" color="warning" /></div>
    <div class="col-6 col-lg-4 mb-2"><x-stat-card title="Started today" :value="$stats['today']" icon="fas fa-play" color="primary" /></div>
    <div class="col-6 col-lg-4 mb-2"><x-stat-card title="Cut today (kg)" :value="number_format($stats['out_today'], 3)" icon="fas fa-weight" color="success" /></div>
</div>

<div class="card shadow-sm border-0">
    <div class="card-body p-3">
        <div class="row mb-2">
            <div class="col-md-2 mb-1">
                <select id="fState" class="form-control form-control-sm">
                    <option value="">All</option><option value="open">Still cutting</option><option value="finished">Finished</option>
                </select>
            </div>
            <div class="col-md-2 mb-1">
                <select id="fShape" class="form-control form-control-sm"><option value="">All Shapes</option>@foreach($shapes as $s)<option value="{{ $s->id }}">{{ $s->name }}</option>@endforeach</select>
            </div>
            <div class="col-md-3 mb-1">
                <select id="fEmployee" class="form-control form-control-sm"><option value="">All Employees</option>@foreach($employees as $e)<option value="{{ $e->id }}">{{ $e->name }}</option>@endforeach</select>
            </div>
            <div class="col-md-2 mb-1"><input type="date" id="fFrom" class="form-control form-control-sm" title="Started from"></div>
            <div class="col-md-2 mb-1"><input type="date" id="fTo" class="form-control form-control-sm" title="Started to"></div>
            <div class="col-md-1 mb-1"><button id="btnReset" class="btn btn-outline-secondary btn-sm w-100" title="Reset"><i class="fas fa-redo"></i></button></div>
        </div>
        <div class="table-responsive">
            <table id="cutTable" class="table table-bordered table-striped table-hover table-sm nowrap w-100 mb-0" style="font-size:.85rem;">
                <thead class="thead-light">
                    <tr>
                        <th style="width:40px">#</th><th>BATCH</th><th>PRODUCT</th><th>SHAPE</th><th>CUTTER</th><th>PEELER</th><th>STARTED</th><th>ENDED</th>
                        <th class="text-right">IN (KG)</th><th class="text-right">CUT (KG)</th><th class="text-right">WASTE (KG)</th>
                    </tr>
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
    var table = $('#cutTable').DataTable({
        processing: true, serverSide: true, ordering: false,
        ajax: {
            url: "{{ route('production.cutting.data') }}", type: 'POST',
            headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') },
            data: function (d) {
                d.state = $('#fState').val(); d.cut_shape_id = $('#fShape').val(); d.employee_id = $('#fEmployee').val();
                d.from = $('#fFrom').val(); d.to = $('#fTo').val();
            }
        },
        columns: [
            { data: 'id' }, { data: 'batch' }, { data: 'product' }, { data: 'shape' }, { data: 'cutter' }, { data: 'peeler' }, { data: 'started' }, { data: 'ended' },
            { data: 'qty_in', className: 'text-right' }, { data: 'qty_out', className: 'text-right' }, { data: 'waste', className: 'text-right' }
        ]
    });
    $('#fState, #fShape, #fEmployee, #fFrom, #fTo').on('change', function () { table.draw(); });
    $('#btnReset').on('click', function () { $('#fState, #fShape, #fEmployee, #fFrom, #fTo').val(''); table.draw(); });
});
</script>
@endpush
