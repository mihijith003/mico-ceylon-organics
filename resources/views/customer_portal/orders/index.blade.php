@extends('layouts.app')
@section('title', 'My Orders')

@section('content')
<div class="page-header d-flex align-items-center justify-content-between">
    <h1><i class="fas fa-clipboard-list mr-2 text-primary"></i>My Orders</h1>
    @if($canOrder)
        <a href="{{ route('customer.orders.create') }}" class="btn btn-success btn-sm px-3 font-weight-bold shadow-sm"><i class="fas fa-plus mr-1"></i> Place an Order</a>
    @endif
</div>

<div class="row mb-3">
    <div class="col-md-4 mb-2"><x-stat-card title="Open Orders" :value="$stats['open']" icon="fas fa-clipboard-list" color="info" /></div>
    <div class="col-md-4 mb-2"><x-stat-card title="In Production" :value="$stats['in_production']" icon="fas fa-industry" color="warning" /></div>
    <div class="col-md-4 mb-2"><x-stat-card title="Completed" :value="$stats['completed']" icon="fas fa-flag-checkered" color="success" /></div>
</div>

<div class="card shadow-sm border-0">
    <div class="card-body p-3">
        <div class="row mb-2">
            <div class="col-md-3">
                <select id="fStatus" class="form-control form-control-sm">
                    <option value="">All Statuses</option>
                    @foreach(\App\Models\SalesOrder::STATUS_LABELS as $value => $label)
                        <option value="{{ $value }}">{{ $label[0] }}</option>
                    @endforeach
                </select>
            </div>
        </div>
        <div class="table-responsive">
            <table id="ordersTable" class="table table-bordered table-striped table-hover table-sm nowrap w-100 mb-0" style="font-size:.9rem;">
                <thead class="thead-light">
                    <tr><th style="width:40px">#</th><th>ORDER</th><th>ORDER DATE</th><th>REQUIRED</th><th class="text-right">QTY</th><th>PROGRESS</th><th>STATUS</th><th class="text-right">ACTIONS</th></tr>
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
    var table = $('#ordersTable').DataTable({
        processing: true, serverSide: true, ordering: false,
        ajax: {
            url: "{{ route('customer.orders.data') }}", type: 'POST',
            headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') },
            data: function (d) { d.status = $('#fStatus').val(); }
        },
        columns: [
            { data: 'id' }, { data: 'so_number' }, { data: 'order_date' }, { data: 'required_date' },
            { data: 'quantity', className: 'text-right' }, { data: 'progress' }, { data: 'status' }, { data: 'actions', className: 'text-right' }
        ]
    });
    $('#fStatus').on('change', function () { table.draw(); });
});
</script>
@endpush
