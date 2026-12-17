@extends('layouts.app')
@section('title', 'Current Stock')

@section('content')
@include('layouts.stock_navbar')

<div class="page-header d-flex align-items-center justify-content-between">
    <h1><i class="fas fa-boxes mr-2 text-info"></i>Current Stock</h1>
    <div>
        <a href="{{ route('stock.batches.index') }}" class="btn btn-outline-info btn-sm mr-1">
            <i class="fas fa-layer-group mr-1"></i> Stock Batches
        </a>
        <a href="{{ route('stock.transactions.index') }}" class="btn btn-outline-secondary btn-sm">
            <i class="fas fa-history mr-1"></i> Stock Ledger
        </a>
    </div>
</div>

<div class="row mb-3">
    <div class="col-6 col-lg-3 mb-2"><x-stat-card title="Active SKUs in Stock" :value="$stats['active_skus']" icon="fas fa-boxes" color="info" /></div>
    <div class="col-6 col-lg-3 mb-2"><x-stat-card title="Total Stock Valuation (Rs.)" :value="number_format($stats['total_valuation'], 2)" icon="fas fa-coins" color="success" /></div>
    <div class="col-6 col-lg-3 mb-2"><x-stat-card title="Low-Stock Items" :value="$stats['low_stock']" icon="fas fa-exclamation-triangle" color="danger" /></div>
    <div class="col-6 col-lg-3 mb-2"><x-stat-card title="Expiring Within 30 Days" :value="$stats['expiring_soon']" icon="fas fa-clock" color="warning" /></div>
</div>

<div class="card shadow-sm border-0">
    <div class="card-body p-3">
        <div class="row mb-2">
            <div class="col-md-2 mb-1">
                <select id="filterType" class="form-control form-control-sm">
                    <option value="">All Types</option>
                    <option value="raw_fruit">Raw Fruit</option>
                    <option value="finished_product">Finished Product</option>
                    <option value="packaging">Packaging</option>
                </select>
            </div>
            <div class="col-md-2 mb-1">
                <select id="filterCategory" class="form-control form-control-sm">
                    <option value="">All Categories</option>
                    @foreach($categories as $c)
                        <option value="{{ $c->id }}">{{ $c->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-3 mb-1">
                <select id="filterLocation" class="form-control form-control-sm">
                    <option value="">All Locations</option>
                    @foreach($locations as $l)
                        <option value="{{ $l->id }}">{{ $l->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2 mb-1">
                <select id="filterHealth" class="form-control form-control-sm">
                    <option value="">All Stock Status</option>
                    <option value="in_stock">In Stock</option>
                    <option value="low_stock">Low Stock</option>
                    <option value="out_of_stock">Out of Stock</option>
                </select>
            </div>
            <div class="col-md-3 mb-1 d-flex">
                <button id="btnResetFilter" class="btn btn-outline-secondary btn-sm flex-fill mr-1"><i class="fas fa-redo mr-1"></i> Reset</button>
             <button id="btnPrintSummary" class="btn btn-outline-success btn-sm flex-fill">
                    <i class="fas fa-print mr-1"></i> Print Summary
                </button>
            </div>
        </div>
        <div class="table-responsive">
            <table id="stockTable" class="table table-bordered table-striped table-hover table-sm nowrap w-100 mb-0" style="font-size:.875rem;">
                <thead class="thead-light">
                    <tr>
                        <th style="width:40px">#</th>
                        <th>ITEM CODE</th>
                        <th>ITEM NAME</th>
                        <th>TYPE</th>
                        <th>CATEGORY</th>
                        <th>UOM</th>
                        <th class="text-right">QTY ON HAND</th>
                        <th class="text-right">REORDER LEVEL</th>
                        <th class="text-right">STOCK VALUE</th>
                        <th>STOCK HEALTH</th>
                        <th class="text-right" style="width:80px">ACTIONS</th>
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
    var table = $('#stockTable').DataTable({
        processing: true, serverSide: true, ordering: false,
        ajax: {
            url: "{{ route('stock.data') }}", type: 'POST',
            headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') },
            data: function (d) {
                d.item_type = $('#filterType').val();
                d.item_category_id = $('#filterCategory').val();
                d.storage_location_id = $('#filterLocation').val();
                d.stock_status = $('#filterHealth').val();
            }
        },
        columns: [
            { data: 'id' }, { data: 'item_code' }, { data: 'name' }, { data: 'item_type' },
            { data: 'category' }, { data: 'uom' },
            { data: 'qty_on_hand', className: 'text-right font-weight-bold' },
            { data: 'reorder_level', className: 'text-right' },
            { data: 'stock_valuation', className: 'text-right' },
            { data: 'health' },
            { data: 'actions', className: 'text-right' }
        ]
    });

    $('#filterType, #filterCategory, #filterLocation, #filterHealth').on('change', function () { table.draw(); });
    $('#btnResetFilter').on('click', function () {
        $('#filterType, #filterCategory, #filterLocation, #filterHealth').val('');
        table.draw();
    });
    $('#btnPrintSummary').on('click', function () {
        var params = $.param({
            item_type:           $('#filterType').val(),
            item_category_id:    $('#filterCategory').val(),
            storage_location_id: $('#filterLocation').val(),
            stock_status:        $('#filterHealth').val(),
            search:              { value: table.search() }
        });
     window.open("{{ route('stock.print-summary') }}?" + params, '_blank');
    });
});
</script>
@endpush
