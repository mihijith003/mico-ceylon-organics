@extends('layouts.app')
@section('title', 'Items — Master Files')

@section('content')
@include('layouts.master_navbar')

<div class="page-header d-flex align-items-center justify-content-between">
    <h1><i class="fas fa-boxes mr-2 text-info"></i>Items</h1>
    <a href="{{ route('master.items.create') }}" class="btn btn-info btn-sm px-3 font-weight-bold shadow-sm">
        <i class="fas fa-plus mr-1"></i> New Item
    </a>
</div>

<div class="card shadow-sm border-0">
    <div class="card-body p-3">
        <div class="row mb-2">
            <div class="col-md-4">
                <select id="filterType" class="form-control form-control-sm">
                    <option value="">All Types</option>
                    <option value="raw_fruit">Raw Fruit</option>
                    <option value="finished_product">Finished Product</option>
                    <option value="packaging">Packaging</option>
                </select>
            </div>
            <div class="col-md-3">
                <select id="filterStatus" class="form-control form-control-sm">
                    <option value="">All Statuses</option>
                    <option value="1">Active</option>
                    <option value="0">Inactive</option>
                </select>
            </div>
            <div class="col-md-2">
                <button id="btnResetFilter" class="btn btn-outline-secondary btn-sm w-100">
                    <i class="fas fa-redo mr-1"></i> Reset
                </button>
            </div>
        </div>
        <div class="table-responsive">
            <table id="itemsTable" class="table table-bordered table-striped table-hover table-sm nowrap w-100 mb-0" style="font-size:.875rem;">
                <thead class="thead-light">
                    <tr>
                        <th style="width:40px">#</th>
                        <th style="width:110px">CODE</th>
                        <th>NAME</th>
                        <th style="width:160px">TYPE</th>
                        <th style="width:130px">CATEGORY</th>
                        <th style="width:60px">UOM</th>
                        <th style="width:130px">VARIETY</th>
                        <th style="width:90px">STATUS</th>
                        <th style="width:120px" class="text-right">ACTIONS</th>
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
    var table = $('#itemsTable').DataTable({
        processing: true, serverSide: true,
        ajax: {
            url: "{{ route('master.items.data') }}", type: 'POST',
            headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') },
            data: function (d) { d.item_type = $('#filterType').val(); d.status = $('#filterStatus').val(); }
        },
        columns: [
            { data: 'id', orderable: false, searchable: false },
            { data: 'item_code' }, { data: 'name' }, { data: 'item_type' },
            { data: 'category' }, { data: 'uom' }, { data: 'fruit_variety' }, { data: 'status' },
            { data: 'actions', orderable: false, searchable: false, className: 'text-right' }
        ],
        order: [[0, 'desc']]
    });

    $('#filterType, #filterStatus').on('change', function () { table.draw(); });
    $('#btnResetFilter').on('click', function () { $('#filterType, #filterStatus').val(''); table.draw(); });

    $(document).on('click', '.btn-toggle-item', function () {
        var id = $(this).data('id');
        Swal.fire({ title: 'Change status?', icon: 'question', showCancelButton: true, confirmButtonColor: '#17a2b8', confirmButtonText: 'Yes' }).then(function (r) {
            if (r.isConfirmed) {
                $.ajax({ url: "{{ url('master/items') }}/" + id + '/toggle', type: 'POST',
                    headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') },
                    success: function (res) {
                        Swal.fire({ icon: res.success ? 'success' : 'error', title: res.success ? 'Done' : 'Cannot deactivate', text: res.message, timer: res.success ? 1500 : undefined, showConfirmButton: !res.success });
                        if (res.success) table.draw(false);
                    }
                });
            }
        });
    });
});
</script>
@endpush
