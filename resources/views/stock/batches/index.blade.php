@extends('layouts.app')
@section('title', 'Stock Batches')

@section('content')
@include('layouts.stock_navbar')

<div class="page-header d-flex align-items-center justify-content-between">
    <h1><i class="fas fa-layer-group mr-2 text-info"></i>Stock Batches</h1>
    <a href="{{ route('stock.index') }}" class="btn btn-outline-secondary btn-sm"><i class="fas fa-boxes mr-1"></i> Current Stock</a>
</div>

<div class="row mb-3">
    <div class="col-6 col-lg-3 mb-2"><x-stat-card title="Active Batches" :value="$stats['active']" icon="fas fa-check-circle" color="success" /></div>
    <div class="col-6 col-lg-3 mb-2"><x-stat-card title="Exhausted Batches" :value="$stats['exhausted']" icon="fas fa-archive" color="secondary" /></div>
    <div class="col-6 col-lg-3 mb-2"><x-stat-card title="Expiring Within 30d" :value="$stats['expiring_soon']" icon="fas fa-clock" color="warning" /></div>
    <div class="col-6 col-lg-3 mb-2"><x-stat-card title="Expired (Active)" :value="$stats['expired']" icon="fas fa-exclamation-circle" color="danger" /></div>
</div>

<div class="card shadow-sm border-0">
    <div class="card-body p-3">
        <div class="row mb-2">
            <div class="col-md-2 mb-1">
                <select id="filterStatus" class="form-control form-control-sm">
                    <option value="">All Statuses</option>
                    <option value="active" selected>Active</option>
                    <option value="exhausted">Exhausted</option>
                </select>
            </div>
            <div class="col-md-3 mb-1">
                <select id="filterItem" class="form-control form-control-sm">
                    <option value="">All Items</option>
                    @foreach($items as $it)<option value="{{ $it->id }}">{{ $it->item_code }} — {{ $it->name }}</option>@endforeach
                </select>
            </div>
            <div class="col-md-3 mb-1">
                <select id="filterLocation" class="form-control form-control-sm">
                    <option value="">All Locations</option>
                    @foreach($locations as $l)<option value="{{ $l->id }}">{{ $l->name }}</option>@endforeach
                </select>
            </div>
            <div class="col-md-2 mb-1">
                <select id="filterExpiry" class="form-control form-control-sm">
                    <option value="">Any Expiry</option>
                    <option value="expiring_soon">Expiring Soon (30d)</option>
                    <option value="expired">Expired</option>
                </select>
            </div>
            <div class="col-md-2 mb-1">
                <button id="btnResetFilter" class="btn btn-outline-secondary btn-sm w-100"><i class="fas fa-redo mr-1"></i> Reset</button>
            </div>
        </div>
        <div class="table-responsive">
            <table id="batchesTable" class="table table-bordered table-striped table-hover table-sm nowrap w-100 mb-0" style="font-size:.875rem;">
                <thead class="thead-light">
                    <tr>
                        <th style="width:40px">#</th>
                        <th>BATCH NO</th>
                        <th>ITEM</th>
                        <th>LOCATION</th>
                        <th>SOURCE GRN</th>
                        <th class="text-right">QTY ON HAND</th>
                        <th class="text-right">UNIT COST</th>
                        <th>EXPIRY DATE</th>
                        <th>STATUS</th>
                        <th class="text-right" style="width:70px">ACTIONS</th>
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
$(document).ready(function () {
    var table = $('#batchesTable').DataTable({
        processing: true, serverSide: true, ordering: false,
        ajax: {
            url: "{{ route('stock.batches.data') }}", type: 'POST',
            headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') },
            data: function (d) {
                d.status = $('#filterStatus').val();
                d.item_id = $('#filterItem').val();
                d.storage_location_id = $('#filterLocation').val();
                d.expiry_filter = $('#filterExpiry').val();
            }
        },
        columns: [
            { data: 'id' }, { data: 'batch_no' }, { data: 'item' }, { data: 'location' }, { data: 'grn' },
            { data: 'qty_on_hand', className: 'text-right font-weight-bold' },
            { data: 'unit_cost', className: 'text-right' },
            { data: 'expiry_date' }, { data: 'status' },
            { data: 'actions', className: 'text-right' }
        ]
    });

    $('#filterStatus, #filterItem, #filterLocation, #filterExpiry').on('change', function () { table.draw(); });
    $('#btnResetFilter').on('click', function () {
        $('#filterStatus, #filterItem, #filterLocation, #filterExpiry').val('');
        table.draw();
    });
});
</script>
@endpush
