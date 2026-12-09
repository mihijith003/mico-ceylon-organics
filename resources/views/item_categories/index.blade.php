@extends('layouts.app')
@section('title', 'Item Categories — Master Files')

@section('content')
@include('layouts.master_navbar')

<div class="page-header d-flex align-items-center justify-content-between">
    <h1><i class="fas fa-tags mr-2 text-warning"></i>Item Categories</h1>
    <button class="btn btn-warning btn-sm px-3 font-weight-bold shadow-sm" id="btnAddCategory">
        <i class="fas fa-plus mr-1"></i> New Category
    </button>
</div>

<div class="card shadow-sm border-0">
    <div class="card-body p-3">
        <div class="table-responsive">
            <table id="categoriesTable" class="table table-bordered table-striped table-hover table-sm w-100 mb-0" style="font-size:.875rem;">
                <thead class="thead-light">
                    <tr>
                        <th style="width:40px">#</th>
                        <th style="width:120px">CODE</th>
                        <th>NAME</th>
                        <th style="width:90px" class="text-center">ITEMS</th>
                        <th style="width:90px">STATUS</th>
                        <th style="width:100px" class="text-right">ACTIONS</th>
                    </tr>
                </thead>
                <tbody></tbody>
            </table>
        </div>
    </div>
</div>

<div class="modal fade" id="modalCategory" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header py-2">
                <h5 class="modal-title font-weight-bold" id="modalCategoryTitle">New Category</h5>
                <button type="button" class="close" data-dismiss="modal"><span>&times;</span></button>
            </div>
            <div class="modal-body">
                <form id="categoryForm">
                    @csrf
                    <input type="hidden" id="categoryId" value="">
                    <div class="mb-3">
                        <label class="small font-weight-bold">Name <span class="text-danger">*</span></label>
                        <input type="text" class="form-control form-control-sm" id="catName" name="name" required maxlength="150">
                    </div>
                    <div class="mb-3">
                        <label class="small font-weight-bold">Description</label>
                        <textarea class="form-control form-control-sm" id="catDescription" name="description" rows="2"></textarea>
                    </div>
                    <div id="categoryFormErrors" class="alert alert-danger py-2 px-3 small d-none"></div>
                </form>
            </div>
            <div class="modal-footer py-2">
                <button type="button" class="btn btn-secondary btn-sm" data-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-warning btn-sm font-weight-bold px-4 text-dark" id="btnSaveCategory">
                    <i class="fas fa-save mr-1"></i> Save
                </button>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
$(document).ready(function () {
    var table = $('#categoriesTable').DataTable({
        processing: true, serverSide: true,
        ajax: { url: "{{ route('master.item-categories.data') }}", type: 'POST', headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') } },
        columns: [
            { data: 'id', orderable: false, searchable: false },
            { data: 'code' }, { data: 'name' },
            { data: 'items_count', className: 'text-center' },
            { data: 'status' },
            { data: 'actions', orderable: false, searchable: false, className: 'text-right' }
        ],
        order: [[0, 'desc']]
    });

    $('#btnAddCategory').on('click', function () { openModal(null); });
    $(document).on('click', '.btn-edit-category', function () { openModal($(this).data('id')); });

    function openModal(id) {
        $('#categoryForm')[0].reset(); $('#categoryFormErrors').addClass('d-none').html('');
        if (id) {
            $('#modalCategoryTitle').text('Edit Category'); $('#categoryId').val(id);
            $.get("{{ url('master/item-categories') }}/" + id + '/edit-data', function (c) { $('#catName').val(c.name); $('#catDescription').val(c.description); });
        } else { $('#modalCategoryTitle').text('New Category'); $('#categoryId').val(''); }
        $('#modalCategory').modal('show');
    }

    $('#btnSaveCategory').on('click', function () {
        var id = $('#categoryId').val();
        $.ajax({
            url: id ? "{{ url('master/item-categories') }}/" + id : "{{ route('master.item-categories.store') }}",
            type: id ? 'PUT' : 'POST',
            headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') },
            data: $('#categoryForm').serialize(),
            success: function (res) {
                if (res.success) { $('#modalCategory').modal('hide'); table.draw(false);
                    Swal.fire({ icon: 'success', title: 'Saved', text: res.message, timer: 1500, showConfirmButton: false }); }
            },
            error: function (xhr) {
                var e = xhr.responseJSON?.errors;
                $('#categoryFormErrors').html(e ? Object.values(e).map(x=>x[0]).join('<br>') : (xhr.responseJSON?.message || 'Error.')).removeClass('d-none');
            }
        });
    });

    $(document).on('click', '.btn-toggle-category', function () {
        var id = $(this).data('id');
        Swal.fire({ title: 'Change status?', icon: 'question', showCancelButton: true, confirmButtonColor: '#ffc107', confirmButtonText: 'Yes' }).then(function (r) {
            if (r.isConfirmed) {
                $.ajax({ url: "{{ url('master/item-categories') }}/" + id + '/toggle', type: 'POST',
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
