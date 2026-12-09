@extends('layouts.app')
@section('title', 'Units of Measure — Master Files')

@section('content')
@include('layouts.master_navbar')

<div class="page-header d-flex align-items-center justify-content-between">
    <h1><i class="fas fa-ruler mr-2 text-info"></i>Units of Measure</h1>
    <button class="btn btn-info btn-sm px-3 font-weight-bold shadow-sm" id="btnAddUom">
        <i class="fas fa-plus mr-1"></i> New UOM
    </button>
</div>

<div class="card shadow-sm border-0">
    <div class="card-body p-3">
        <div class="table-responsive">
            <table id="uomsTable" class="table table-bordered table-striped table-hover table-sm w-100 mb-0" style="font-size:.875rem;">
                <thead class="thead-light">
                    <tr>
                        <th style="width:40px">#</th>
                        <th style="width:120px">CODE</th>
                        <th>NAME</th>
                        <th style="width:100px">STATUS</th>
                        <th style="width:100px" class="text-right">ACTIONS</th>
                    </tr>
                </thead>
                <tbody></tbody>
            </table>
        </div>
    </div>
</div>

<div class="modal fade" id="modalUom" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header py-2">
                <h5 class="modal-title font-weight-bold" id="modalUomTitle">New UOM</h5>
                <button type="button" class="close" data-dismiss="modal"><span>&times;</span></button>
            </div>
            <div class="modal-body">
                <form id="uomForm">
                    @csrf
                    <input type="hidden" id="uomId" value="">
                    <div class="mb-3">
                        <label class="small font-weight-bold">Code <span class="text-danger">*</span></label>
                        <input type="text" class="form-control form-control-sm text-uppercase" id="uCode" name="code" required maxlength="10" placeholder="KG, PCS, G">
                    </div>
                    <div class="mb-3">
                        <label class="small font-weight-bold">Name <span class="text-danger">*</span></label>
                        <input type="text" class="form-control form-control-sm" id="uName" name="name" required maxlength="100" placeholder="Kilogram">
                    </div>
                    <div id="uomFormErrors" class="alert alert-danger py-2 px-3 small d-none"></div>
                </form>
            </div>
            <div class="modal-footer py-2">
                <button type="button" class="btn btn-secondary btn-sm" data-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-info btn-sm font-weight-bold px-4" id="btnSaveUom">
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
    var table = $('#uomsTable').DataTable({
        processing: true, serverSide: true,
        ajax: { url: "{{ route('master.uoms.data') }}", type: 'POST', headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') } },
        columns: [
            { data: 'id', orderable: false, searchable: false },
            { data: 'code' }, { data: 'name' }, { data: 'status' },
            { data: 'actions', orderable: false, searchable: false, className: 'text-right' }
        ],
        order: [[0, 'desc']]
    });

    $('#btnAddUom').on('click', function () { openModal(null); });
    $(document).on('click', '.btn-edit-uom', function () { openModal($(this).data('id')); });

    function openModal(id) {
        $('#uomForm')[0].reset(); $('#uomFormErrors').addClass('d-none').html('');
        if (id) {
            $('#modalUomTitle').text('Edit UOM'); $('#uomId').val(id);
            $.get("{{ url('master/uoms') }}/" + id + '/edit-data', function (u) { $('#uCode').val(u.code); $('#uName').val(u.name); });
        } else { $('#modalUomTitle').text('New UOM'); $('#uomId').val(''); }
        $('#modalUom').modal('show');
    }

    $('#btnSaveUom').on('click', function () {
        var id = $('#uomId').val();
        $.ajax({
            url: id ? "{{ url('master/uoms') }}/" + id : "{{ route('master.uoms.store') }}",
            type: id ? 'PUT' : 'POST',
            headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') },
            data: $('#uomForm').serialize(),
            success: function (res) {
                if (res.success) { $('#modalUom').modal('hide'); table.draw(false);
                    Swal.fire({ icon: 'success', title: 'Saved', text: res.message, timer: 1500, showConfirmButton: false }); }
            },
            error: function (xhr) {
                var e = xhr.responseJSON?.errors;
                $('#uomFormErrors').html(e ? Object.values(e).map(x=>x[0]).join('<br>') : (xhr.responseJSON?.message || 'Error.')).removeClass('d-none');
            }
        });
    });

    $(document).on('click', '.btn-toggle-uom', function () {
        var id = $(this).data('id');
        Swal.fire({ title: 'Change status?', icon: 'question', showCancelButton: true, confirmButtonColor: '#17a2b8', confirmButtonText: 'Yes' }).then(function (r) {
            if (r.isConfirmed) {
                $.ajax({ url: "{{ url('master/uoms') }}/" + id + '/toggle', type: 'POST',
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
