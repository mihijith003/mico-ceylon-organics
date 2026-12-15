@extends('layouts.app')
@section('title', 'Users — Master Files')

@section('content')
@include('layouts.master_navbar')

<div class="page-header d-flex align-items-center justify-content-between">
    <h1><i class="fas fa-user-cog mr-2 text-dark"></i>Users</h1>
    <a href="{{ route('master.users.create') }}" class="btn btn-dark btn-sm px-3 font-weight-bold shadow-sm">
        <i class="fas fa-plus mr-1"></i> New User
    </a>
</div>

<div class="card shadow-sm border-0">
    <div class="card-body p-3">
        <div class="row mb-2">
            <div class="col-md-4">
                <select id="filterRole" class="form-control form-control-sm">
                    <option value="">All Roles</option>
                    <option value="Admin">Admin</option>
                    <option value="Supplier">Supplier</option>
                    <option value="Customer">Customer</option>
                    <option value="Production Staff">Production Staff</option>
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
            <table id="usersTable" class="table table-bordered table-striped table-hover table-sm w-100 mb-0" style="font-size:.875rem;">
                <thead class="thead-light">
                    <tr>
                        <th style="width:40px">#</th>
                        <th>NAME</th>
                        <th>EMAIL</th>
                        <th style="width:100px">ROLE</th>
                        <th style="width:160px">LINKED TO</th>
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
    var table = $('#usersTable').DataTable({
        processing: true, serverSide: true,
        ajax: {
            url: "{{ route('master.users.data') }}", type: 'POST',
            headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') },
            data: function (d) { d.role = $('#filterRole').val(); d.status = $('#filterStatus').val(); }
        },
        columns: [
            { data: 'id', orderable: false, searchable: false },
            { data: 'name' }, { data: 'email' }, { data: 'role' }, { data: 'linked_to' }, { data: 'status' },
            { data: 'actions', orderable: false, searchable: false, className: 'text-right' }
        ],
        order: [[0, 'desc']]
    });

    $('#filterRole, #filterStatus').on('change', function () { table.draw(); });
    $('#btnResetFilter').on('click', function () { $('#filterRole, #filterStatus').val(''); table.draw(); });

    $(document).on('click', '.btn-toggle-user', function () {
        var id = $(this).data('id');
        Swal.fire({ title: 'Change status?', icon: 'question', showCancelButton: true, confirmButtonColor: '#343a40', confirmButtonText: 'Yes' }).then(function (r) {
            if (r.isConfirmed) {
                $.ajax({ url: "{{ url('master/users') }}/" + id + '/toggle', type: 'POST',
                    headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') },
                    success: function (res) {
                        Swal.fire({ icon: res.success ? 'success' : 'error', title: res.success ? 'Done' : 'Cannot deactivate', text: res.message, timer: res.success ? 1500 : undefined, showConfirmButton: !res.success });
                        if (res.success) table.draw(false);
                    },
                    error: function (xhr) {
                        Swal.fire({ icon: 'error', title: 'Cannot deactivate', text: (xhr.responseJSON && xhr.responseJSON.message) || 'Request failed.' });
                    }
                });
            }
        });
    });
});
</script>
@endpush
