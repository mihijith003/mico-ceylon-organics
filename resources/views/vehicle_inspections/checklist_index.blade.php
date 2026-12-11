@extends('layouts.app')
@section('title', 'Inspection Checklist — Master Files')

@section('content')
@include('layouts.master_navbar')

<div class="page-header d-flex align-items-center justify-content-between">
    <h1><i class="fas fa-tasks mr-2 text-info"></i>Vehicle Inspection Checklist Items</h1>
    <button class="btn btn-info btn-sm px-3 font-weight-bold shadow-sm" id="btnAddChk">
        <i class="fas fa-plus mr-1"></i> New Checklist Item
    </button>
</div>

<div class="card shadow-sm border-0">
    <div class="card-body p-3">
        <div class="table-responsive">
            <table id="chkTable" class="table table-bordered table-striped table-hover table-sm nowrap w-100 mb-0" style="font-size:.875rem;">
                <thead class="thead-light">
                    <tr>
                        <th style="width:60px">ORDER</th>
                        <th>CHECKLIST ITEM</th>
                        <th>DESCRIPTION</th>
                        <th style="width:100px">SEVERITY</th>
                        <th style="width:90px">STATUS</th>
                        <th style="width:100px" class="text-right">ACTIONS</th>
                    </tr>
                </thead>
                <tbody></tbody>
            </table>
        </div>
    </div>
</div>

<div class="modal fade" id="modalChk" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" role="document">
        <div class="modal-content">
            <div class="modal-header py-2 bg-light">
                <h6 class="modal-title font-weight-bold" id="modalChkTitle">New Checklist Item</h6>
                <button type="button" class="close" data-dismiss="modal"><span>&times;</span></button>
            </div>
            <form id="chkForm">
                <input type="hidden" id="chkId">
                <div class="modal-body small">
                    <div class="row">
                        <div class="col-md-4 form-group mb-2">
                            <label class="font-weight-bold">Sort Order <span class="text-danger">*</span></label>
                            <input type="number" min="0" name="sort_order" id="cOrder" class="form-control form-control-sm" value="1" required>
                        </div>
                        <div class="col-md-8 form-group mb-2">
                            <label class="font-weight-bold">Item Name <span class="text-danger">*</span></label>
                            <input type="text" name="name" id="cName" class="form-control form-control-sm" required maxlength="200">
                        </div>
                    </div>
                    <div class="form-group mb-2">
                        <label class="font-weight-bold">Description</label>
                        <textarea name="description" id="cDesc" rows="2" class="form-control form-control-sm"></textarea>
                    </div>
                    <div class="custom-control custom-checkbox">
                        <input type="checkbox" class="custom-control-input" id="cCritical" name="is_critical" value="1">
                        <label class="custom-control-label" for="cCritical">Critical (require comment if marked No)</label>
                    </div>
                </div>
                <div class="modal-footer py-2">
                    <button type="button" class="btn btn-secondary btn-sm" data-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-info btn-sm font-weight-bold px-4">Save</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
$(document).ready(function () {
    var csrf = $('meta[name="csrf-token"]').attr('content');
    var table = $('#chkTable').DataTable({
        processing: true, serverSide: true, ordering: false,
        ajax: { url: "{{ route('master.inspection-checklist.data') }}", type: 'POST', headers: { 'X-CSRF-TOKEN': csrf } },
        columns: [
            { data: 'sort_order' }, { data: 'name' }, { data: 'description' },
            { data: 'is_critical' }, { data: 'status' }, { data: 'actions', className: 'text-right' }
        ]
    });

    function openModal(id) {
        $('#chkForm')[0].reset();
        if (id) {
            $('#modalChkTitle').text('Edit Checklist Item'); $('#chkId').val(id);
            $.get("{{ url('master/inspection-checklist') }}/" + id + '/edit-data', function (c) {
                $('#cOrder').val(c.sort_order); $('#cName').val(c.name);
                $('#cDesc').val(c.description); $('#cCritical').prop('checked', !!c.is_critical);
                $('#modalChk').modal('show');
            });
        } else {
            $('#modalChkTitle').text('New Checklist Item'); $('#chkId').val('');
            $('#modalChk').modal('show');
        }
    }

    $('#btnAddChk').on('click', function () { openModal(null); });
    $(document).on('click', '.btn-edit-chk', function () { openModal($(this).data('id')); });

    $('#chkForm').on('submit', function (e) {
        e.preventDefault();
        var id = $('#chkId').val();
        var data = $(this).serializeArray();
        if (id) data.push({ name: '_method', value: 'PUT' });
        $.ajax({
            url: id ? "{{ url('master/inspection-checklist') }}/" + id : "{{ route('master.inspection-checklist.store') }}",
            type: 'POST', data: $.param(data), headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json' },
            success: function (res) {
                $('#modalChk').modal('hide'); table.draw(false);
                Swal.fire({ icon: 'success', title: 'Saved', text: res.message, timer: 1400, showConfirmButton: false });
            },
            error: function (xhr) { Swal.fire({ icon: 'error', title: 'Error', text: (xhr.responseJSON && xhr.responseJSON.message) || 'Save failed.' }); }
        });
    });

    $(document).on('click', '.btn-toggle-chk', function () {
        var id = $(this).data('id');
        Swal.fire({ title: 'Change status?', icon: 'question', showCancelButton: true, confirmButtonColor: '#17a2b8', confirmButtonText: 'Yes' }).then(function (r) {
            if (!r.isConfirmed) return;
            $.post("{{ url('master/inspection-checklist') }}/" + id + '/toggle', { _token: csrf }, function (res) {
                Swal.fire({ icon: 'success', title: 'Done', text: res.message, timer: 1400, showConfirmButton: false });
                table.draw(false);
            });
        });
    });
});
</script>
@endpush
