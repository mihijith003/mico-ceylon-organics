@extends('layouts.app')
@section('title', 'Sales Orders')

@section('content')
@include('layouts.production_navbar')

<div class="page-header d-flex align-items-center justify-content-between">
    <h1><i class="fas fa-file-signature mr-2 text-info"></i>Sales Orders</h1>
    <a href="{{ route('sales-orders.create') }}" class="btn btn-info btn-sm px-3 font-weight-bold shadow-sm"><i class="fas fa-plus mr-1"></i> New Sales Order</a>
</div>

<div class="row mb-3">
    <div class="col-6 col-lg-3 mb-2"><x-stat-card title="Awaiting Approval" :value="$stats['awaiting']" icon="fas fa-hourglass-half" color="info" /></div>
    <div class="col-6 col-lg-3 mb-2"><x-stat-card title="Approved" :value="$stats['approved']" icon="fas fa-check" color="primary" /></div>
    <div class="col-6 col-lg-3 mb-2"><x-stat-card title="In Production" :value="$stats['in_production']" icon="fas fa-industry" color="warning" /></div>
    <div class="col-6 col-lg-3 mb-2"><x-stat-card title="Completed" :value="$stats['completed']" icon="fas fa-flag-checkered" color="success" /></div>
</div>

<div class="card shadow-sm border-0">
    <div class="card-body p-3">
        <div class="row mb-2">
            <div class="col-md-2 mb-1">
                <select id="fStatus" class="form-control form-control-sm">
                    <option value="">All Statuses</option>
                    @foreach(\App\Models\SalesOrder::STATUS_LABELS as $value => $label)
                        <option value="{{ $value }}">{{ $label[0] }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-3 mb-1">
                <select id="fCustomer" class="form-control form-control-sm">
                    <option value="">All Customers</option>
                    @foreach($customers as $c)<option value="{{ $c->id }}">{{ $c->name }}</option>@endforeach
                </select>
            </div>
            <div class="col-md-2 mb-1">
                <select id="fSource" class="form-control form-control-sm">
                    <option value="">All Sources</option>
                    <option value="admin">Admin</option>
                    <option value="customer_portal">Customer Portal</option>
                </select>
            </div>
            <div class="col-md-2 mb-1"><input type="date" id="fFrom" class="form-control form-control-sm" title="Order date from"></div>
            <div class="col-md-2 mb-1"><input type="date" id="fTo" class="form-control form-control-sm" title="Order date to"></div>
            <div class="col-md-1 mb-1"><button id="btnReset" class="btn btn-outline-secondary btn-sm w-100" title="Reset"><i class="fas fa-redo"></i></button></div>
        </div>
        <div class="table-responsive">
            <table id="soTable" class="table table-bordered table-striped table-hover table-sm nowrap w-100 mb-0" style="font-size:.85rem;">
                <thead class="thead-light">
                    <tr>
                        <th style="width:40px">#</th><th>SO #</th><th>CUSTOMER</th><th>ORDER DATE</th><th>REQUIRED</th><th>SOURCE</th>
                        <th class="text-right">LINES</th><th class="text-right">QTY (KG)</th><th>PROGRESS</th><th>STATUS</th><th class="text-right">ACTIONS</th>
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
    var table = $('#soTable').DataTable({
        processing: true, serverSide: true, ordering: false,
        ajax: {
            url: "{{ route('sales-orders.data') }}", type: 'POST',
            headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') },
            data: function (d) {
                d.status = $('#fStatus').val(); d.customer_id = $('#fCustomer').val(); d.source = $('#fSource').val();
                d.from = $('#fFrom').val(); d.to = $('#fTo').val();
            }
        },
        columns: [
            { data: 'id' }, { data: 'so_number' }, { data: 'customer' }, { data: 'order_date' }, { data: 'required_date' }, { data: 'source' },
            { data: 'lines', className: 'text-right' }, { data: 'quantity', className: 'text-right' },
            { data: 'progress' }, { data: 'status' }, { data: 'actions', className: 'text-right' }
        ]
    });
    $('#fStatus, #fCustomer, #fSource, #fFrom, #fTo').on('change', function () { table.draw(); });
    $('#btnReset').on('click', function () { $('#fStatus, #fCustomer, #fSource, #fFrom, #fTo').val(''); table.draw(); });
});
</script>
@endpush
