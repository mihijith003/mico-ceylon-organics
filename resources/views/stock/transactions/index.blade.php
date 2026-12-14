@extends('layouts.app')
@section('title', 'Stock Transaction Ledger')

@section('content')
@include('layouts.stock_navbar')

<div class="page-header d-flex align-items-center justify-content-between">
    <h1><i class="fas fa-history mr-2 text-info"></i>Stock Transaction Ledger</h1>
    <a href="{{ route('stock.index') }}" class="btn btn-outline-secondary btn-sm"><i class="fas fa-boxes mr-1"></i> Current Stock</a>
</div>

<div class="card shadow-sm border-0">
    <div class="card-body p-3">
        <div class="row mb-2">
            <div class="col-md-2 mb-1">
                <select id="filterType" class="form-control form-control-sm">
                    <option value="">All Types</option>
                    @foreach($types as $key => [$label, $color])
                        <option value="{{ $key }}">{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-3 mb-1">
                <select id="filterItem" class="form-control form-control-sm">
                    <option value="">All Items</option>
                    @foreach($items as $it)<option value="{{ $it->id }}">{{ $it->item_code }} — {{ $it->name }}</option>@endforeach
                </select>
            </div>
            <div class="col-md-2 mb-1">
                <select id="filterLocation" class="form-control form-control-sm">
                    <option value="">All Locations</option>
                    @foreach($locations as $l)<option value="{{ $l->id }}">{{ $l->name }}</option>@endforeach
                </select>
            </div>
            <div class="col-md-2 mb-1">
                <input type="date" id="filterFrom" class="form-control form-control-sm" title="From Date">
            </div>
            <div class="col-md-2 mb-1">
                <input type="date" id="filterTo" class="form-control form-control-sm" title="To Date">
            </div>
            <div class="col-md-1 mb-1">
                <button id="btnResetFilter" class="btn btn-outline-secondary btn-sm w-100" title="Reset"><i class="fas fa-redo"></i></button>
            </div>
        </div>
        <div class="table-responsive">
            <table id="ledgerTable" class="table table-bordered table-striped table-hover table-sm nowrap w-100 mb-0" style="font-size:.85rem;">
                <thead class="thead-light">
                    <tr>
                        <th style="width:40px">#</th>
                        <th>DATE</th>
                        <th>TYPE</th>
                        <th>REFERENCE</th>
                        <th>ITEM</th>
                        <th>BATCH</th>
                        <th>LOCATION</th>
                        <th class="text-right">QTY IN</th>
                        <th class="text-right">QTY OUT</th>
                        <th class="text-right">BALANCE AFTER</th>
                        <th>NOTES</th>
                        <th>BY</th>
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
    var table = $('#ledgerTable').DataTable({
        processing: true, serverSide: true, ordering: false,
        ajax: {
            url: "{{ route('stock.transactions.data') }}", type: 'POST',
            headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') },
            data: function (d) {
                d.transaction_type = $('#filterType').val();
                d.item_id = $('#filterItem').val();
                d.storage_location_id = $('#filterLocation').val();
                d.date_from = $('#filterFrom').val();
                d.date_to = $('#filterTo').val();
            }
        },
        columns: [
            { data: 'id' }, { data: 'date' }, { data: 'type' }, { data: 'reference' },
            { data: 'item' }, { data: 'batch' }, { data: 'location' },
            { data: 'qty_in', className: 'text-right' },
            { data: 'qty_out', className: 'text-right' },
            { data: 'balance_after', className: 'text-right font-weight-bold' },
            { data: 'notes' }, { data: 'created_by' }
        ]
    });

    $('#filterType, #filterItem, #filterLocation, #filterFrom, #filterTo').on('change', function () { table.draw(); });
    $('#btnResetFilter').on('click', function () {
        $('#filterType, #filterItem, #filterLocation, #filterFrom, #filterTo').val('');
        table.draw();
    });
});
</script>
@endpush
