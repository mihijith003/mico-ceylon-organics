@extends('layouts.app')
@section('title', 'Production Batches')

@section('content')
@include('layouts.production_navbar')

<div class="page-header d-flex align-items-center justify-content-between">
    <h1><i class="fas fa-boxes mr-2 text-primary"></i>Production Batches</h1>
</div>

<div class="row mb-3">
    <div class="col-6 col-lg-3 mb-2"><x-stat-card title="Waiting for raw fruit" :value="$stats['planned']" icon="fas fa-clipboard-list" color="secondary" /></div>
    <div class="col-6 col-lg-3 mb-2"><x-stat-card title="Raw issued / cutting" :value="$stats['floor']" icon="fas fa-cut" color="primary" /></div>
    <div class="col-6 col-lg-3 mb-2"><x-stat-card title="Drying" :value="$stats['drying']" icon="fas fa-fire" color="warning" /></div>
    <div class="col-6 col-lg-3 mb-2"><x-stat-card title="Completed" :value="$stats['done']" icon="fas fa-check" color="success" /></div>
</div>

<div class="card shadow-sm border-0">
    <div class="card-body p-3">
        <div class="row mb-2">
            <div class="col-md-3 mb-1">
                <select id="fStatus" class="form-control form-control-sm">
                    <option value="">All Statuses</option>
                    @foreach(\App\Models\ProductionBatch::STATUS_LABELS as $value => $label)
                        <option value="{{ $value }}">{{ $label[0] }}</option>
                    @endforeach
                </select>
            </div>
        </div>
        <div class="table-responsive">
            <table id="batchTable" class="table table-bordered table-striped table-hover table-sm nowrap w-100 mb-0" style="font-size:.85rem;">
                <thead class="thead-light">
                    <tr>
                        <th style="width:40px">#</th><th>BATCH</th><th>PRD</th><th>PRODUCT</th><th>CUSTOMER</th><th>DATE</th>
                        <th class="text-right">PLANNED (KG)</th><th class="text-right">RAW ISSUED (KG)</th><th class="text-right">ACTUAL (KG)</th><th>STATUS</th><th class="text-right">ACTIONS</th>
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
    var table = $('#batchTable').DataTable({
        processing: true, serverSide: true, ordering: false,
        ajax: {
            url: "{{ route('production.batches.data') }}", type: 'POST',
            headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') },
            data: function (d) { d.status = $('#fStatus').val(); }
        },
        columns: [
            { data: 'id' }, { data: 'batch' }, { data: 'prd' }, { data: 'product' }, { data: 'customer' }, { data: 'date' },
            { data: 'planned', className: 'text-right' }, { data: 'raw', className: 'text-right' }, { data: 'actual', className: 'text-right' },
            { data: 'status' }, { data: 'actions', className: 'text-right' }
        ]
    });
    $('#fStatus').on('change', function () { table.draw(); });
});
</script>
@endpush
