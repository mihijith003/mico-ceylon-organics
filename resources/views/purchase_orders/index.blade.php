@extends('layouts.app')
@section('title', 'Purchase Orders')

@section('content')
<div class="page-header d-flex align-items-center justify-content-between">
    <h1><i class="fas fa-file-invoice-dollar mr-2 text-info"></i>Purchase Orders</h1>
    <a href="{{ route('purchase-orders.create') }}" class="btn btn-info btn-sm px-3 font-weight-bold shadow-sm">
        <i class="fas fa-plus mr-1"></i> New Purchase Order
    </a>
</div>

<div class="row mb-3">
    <div class="col-6 col-lg-3 mb-2"><x-stat-card title="Total POs" :value="$stats['total']" icon="fas fa-file-invoice-dollar" color="info" /></div>
    <div class="col-6 col-lg-3 mb-2"><x-stat-card title="Draft" :value="$stats['draft']" icon="fas fa-pencil-alt" color="secondary" /></div>
    <div class="col-6 col-lg-3 mb-2"><x-stat-card title="Issued / Pending Delivery" :value="$stats['issued']" icon="fas fa-truck-loading" color="warning" /></div>
    <div class="col-6 col-lg-3 mb-2"><x-stat-card title="Received" :value="$stats['received']" icon="fas fa-check-double" color="success" /></div>
</div>

<div class="card shadow-sm border-0">
    <div class="card-body p-3">
        <div class="row mb-2">
            <div class="col-md-3">
                <select id="filterStatus" class="form-control form-control-sm">
                    <option value="">All Statuses</option>
                    <option value="draft">Draft</option>
                    <option value="issued">Issued</option>
                    <option value="partially_received">Partially Received</option>
                    <option value="received">Received</option>
                    <option value="cancelled">Cancelled</option>
                </select>
            </div>
            <div class="col-md-4">
                <select id="filterSupplier" class="form-control form-control-sm">
                    <option value="">All Suppliers</option>
                    @foreach($suppliers as $s)
                        <option value="{{ $s->id }}">{{ $s->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2">
                <button id="btnResetFilter" class="btn btn-outline-secondary btn-sm w-100"><i class="fas fa-redo mr-1"></i> Reset</button>
            </div>
        </div>
        <div class="table-responsive">
            <table id="poTable" class="table table-bordered table-striped table-hover table-sm nowrap w-100 mb-0" style="font-size:.875rem;">
                <thead class="thead-light">
                    <tr>
                        <th style="width:40px">#</th>
                        <th>PO NUMBER</th>
                        <th>ORDER DATE</th>
                        <th>SUPPLIER</th>
                        <th>EXPECTED DELIVERY</th>
                        <th class="text-right">GRAND TOTAL</th>
                        <th>STATUS</th>
                        <th>CREATED BY</th>
                        <th class="text-right" style="width:150px">ACTIONS</th>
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
    var csrf = $('meta[name="csrf-token"]').attr('content');
    var table = $('#poTable').DataTable({
        processing: true, serverSide: true,
        ajax: {
            url: "{{ route('purchase-orders.data') }}", type: 'POST',
            headers: { 'X-CSRF-TOKEN': csrf },
            data: function (d) { d.status = $('#filterStatus').val(); d.supplier_id = $('#filterSupplier').val(); }
        },
        columns: [
            { data: 'id', orderable: false, searchable: false },
            { data: 'po_number' }, { data: 'order_date' }, { data: 'supplier' },
            { data: 'expected_delivery_date' },
            { data: 'grand_total', className: 'text-right' },
            { data: 'status' }, { data: 'created_by' },
            { data: 'actions', orderable: false, searchable: false, className: 'text-right' }
        ],
        ordering: false
    });

    $('#filterStatus, #filterSupplier').on('change', function () { table.draw(); });
    $('#btnResetFilter').on('click', function () { $('#filterStatus, #filterSupplier').val(''); table.draw(); });

    function act(id, action, title, text, color) {
        Swal.fire({ title: title, text: text, icon: 'question', showCancelButton: true, confirmButtonColor: color, confirmButtonText: 'Yes' }).then(function (r) {
            if (!r.isConfirmed) return;
            $.ajax({
                url: "{{ url('purchase-orders') }}/" + id + '/' + action, type: 'POST',
                headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json' },
                success: function (res) {
                    Swal.fire({ icon: 'success', title: 'Done', text: res.message, timer: 1500, showConfirmButton: false });
                    table.draw(false);
                    setTimeout(function () { location.reload(); }, 1600);
                },
                error: function (xhr) {
                    Swal.fire({ icon: 'error', title: 'Not allowed', text: (xhr.responseJSON && xhr.responseJSON.message) || 'Request failed.' });
                }
            });
        });
    }

    $(document).on('click', '.btn-issue-po', function () {
        act($(this).data('id'), 'issue', 'Issue ' + $(this).data('number') + '?', 'It will be locked from editing.', '#28a745');
    });
    $(document).on('click', '.btn-cancel-po', function () {
        act($(this).data('id'), 'cancel', 'Cancel ' + $(this).data('number') + '?', 'This cannot be undone.', '#dc3545');
    });
});
</script>
@endpush