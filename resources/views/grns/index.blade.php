@extends('layouts.app')
@section('title', 'Goods Received Notes')

@section('content')
<div class="page-header d-flex align-items-center justify-content-between">
    <h1><i class="fas fa-truck-loading mr-2 text-info"></i>Goods Received Notes</h1>
    <a href="{{ route('grns.create') }}" class="btn btn-info btn-sm px-3 font-weight-bold shadow-sm">
        <i class="fas fa-plus mr-1"></i> New GRN
    </a>
</div>

<div class="row mb-3">
    <div class="col-6 col-lg-3 mb-2"><x-stat-card title="Total GRNs" :value="$stats['total']" icon="fas fa-clipboard-list" color="info" /></div>
    <div class="col-6 col-lg-3 mb-2"><x-stat-card title="Draft GRNs" :value="$stats['draft']" icon="fas fa-pencil-alt" color="secondary" /></div>
    <div class="col-6 col-lg-3 mb-2"><x-stat-card title="Completed Today" :value="$stats['today']" icon="fas fa-calendar-day" color="success" /></div>
    <div class="col-6 col-lg-3 mb-2"><x-stat-card title="Completed This Month" :value="$stats['this_month']" icon="fas fa-calendar-check" color="primary" /></div>
</div>

<div class="card shadow-sm border-0">
    <div class="card-body p-3">
        <div class="row mb-2">
            <div class="col-md-3">
                <select id="filterStatus" class="form-control form-control-sm">
                    <option value="">All Statuses</option>
                    <option value="draft">Draft</option>
                    <option value="completed">Completed</option>
                </select>
            </div>
            <div class="col-md-3">
                <select id="filterSupplier" class="form-control form-control-sm">
                    <option value="">All Suppliers</option>
                    @foreach($suppliers as $s)<option value="{{ $s->id }}">{{ $s->name }}</option>@endforeach
                </select>
            </div>
            <div class="col-md-3">
                <select id="filterLocation" class="form-control form-control-sm">
                    <option value="">All Locations</option>
                    @foreach($locations as $l)<option value="{{ $l->id }}">{{ $l->name }}</option>@endforeach
                </select>
            </div>
            <div class="col-md-2">
                <button id="btnResetFilter" class="btn btn-outline-secondary btn-sm w-100"><i class="fas fa-redo mr-1"></i> Reset</button>
            </div>
        </div>
        <div class="table-responsive">
            <table id="grnTable" class="table table-bordered table-striped table-hover table-sm nowrap w-100 mb-0" style="font-size:.875rem;">
                <thead class="thead-light">
                    <tr>
                        <th style="width:40px">#</th>
                        <th>GRN NUMBER</th>
                        <th>RECEIVED DATE</th>
                        <th>PO NUMBER</th>
                        <th>SUPPLIER</th>
                        <th>STORAGE LOCATION</th>
                        <th>STATUS</th>
                        <th>RECEIVED BY</th>
                        <th class="text-right" style="width:160px">ACTIONS</th>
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
    var table = $('#grnTable').DataTable({
        processing: true, serverSide: true, ordering: false,
        ajax: {
            url: "{{ route('grns.data') }}", type: 'POST', headers: { 'X-CSRF-TOKEN': csrf },
            data: function (d) { d.status = $('#filterStatus').val(); d.supplier_id = $('#filterSupplier').val(); d.storage_location_id = $('#filterLocation').val(); }
        },
        columns: [
            { data: 'id' }, { data: 'grn_number' }, { data: 'received_date' }, { data: 'po_number' },
            { data: 'supplier' }, { data: 'storage_location' }, { data: 'status' }, { data: 'received_by' },
            { data: 'actions', className: 'text-right' }
        ]
    });

    $('#filterStatus, #filterSupplier, #filterLocation').on('change', function () { table.draw(); });
    $('#btnResetFilter').on('click', function () { $('#filterStatus, #filterSupplier, #filterLocation').val(''); table.draw(); });

    function act(id, method, url, title, text, color) {
        Swal.fire({ title: title, text: text, icon: 'question', showCancelButton: true, confirmButtonColor: color, confirmButtonText: 'Yes' }).then(function (r) {
            if (!r.isConfirmed) return;
            $.ajax({
                url: url, type: 'POST', data: { _method: method },
                headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json' },
                success: function (res) {
                    Swal.fire({ icon: 'success', title: 'Done', text: res.message, timer: 1500, showConfirmButton: false });
                    setTimeout(function () { location.reload(); }, 1600);
                },
                error: function (xhr) {
                    Swal.fire({ icon: 'error', title: 'Not allowed', text: (xhr.responseJSON && xhr.responseJSON.message) || 'Request failed.' });
                }
            });
        });
    }

    $(document).on('click', '.btn-complete-grn', function () {
        var id = $(this).data('id');
        act(id, 'POST', "{{ url('grns') }}/" + id + '/complete', 'Complete ' + $(this).data('number') + '?', 'Stock batches will be created and the PO updated. This cannot be undone.', '#28a745');
    });
    $(document).on('click', '.btn-delete-grn', function () {
        var id = $(this).data('id');
        act(id, 'DELETE', "{{ url('grns') }}/" + id, 'Delete ' + $(this).data('number') + '?', 'The draft GRN will be removed.', '#dc3545');
    });
});
</script>
@endpush