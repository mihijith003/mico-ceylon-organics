@extends('layouts.app')
@section('title', 'Storage Locations — Master Files')

@section('content')
@include('layouts.master_navbar')

<div class="page-header d-flex align-items-center justify-content-between">
    <h1><i class="fas fa-warehouse mr-2 text-secondary"></i>Storage Locations</h1>
    <button class="btn btn-secondary btn-sm px-3 font-weight-bold shadow-sm" id="btnAddLocation">
        <i class="fas fa-plus mr-1"></i> New Location
    </button>
</div>

<div class="card shadow-sm border-0">
    <div class="card-body p-3">
        <div class="table-responsive">
            <table id="locationsTable" class="table table-bordered table-striped table-hover table-sm nowrap w-100 mb-0" style="font-size:.875rem;">
                <thead class="thead-light">
                    <tr>
                        <th style="width:40px">#</th>
                        <th style="width:120px">CODE</th>
                        <th>NAME</th>
                        <th style="width:160px">TYPE</th>
                        <th>DESCRIPTION</th>
                        <th style="width:90px">STATUS</th>
                        <th style="width:100px" class="text-right">ACTIONS</th>
                    </tr>
                </thead>
                <tbody></tbody>
            </table>
        </div>
    </div>
</div>

<div class="modal fade" id="modalLocation" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header py-2">
                <h5 class="modal-title font-weight-bold" id="modalLocationTitle">New Storage Location</h5>
                <button type="button" class="close" data-dismiss="modal"><span>&times;</span></button>
            </div>
            <div class="modal-body">
                <form id="locationForm">
                    @csrf
                    <input type="hidden" id="locationId" value="">
                    <div class="mb-3">
                        <label class="small font-weight-bold">Name <span class="text-danger">*</span></label>
                        <input type="text" class="form-control form-control-sm" id="lName" name="name" required maxlength="150">
                    </div>
                    <div class="mb-3">
                        <label class="small font-weight-bold">Type <span class="text-danger">*</span></label>
                        <select class="form-control form-control-sm" id="lType" name="type" required>
                            <option value="">— Select Type —</option>
                            <option value="cold_room">Cold Room</option>
                            <option value="dry_store">Dry Store</option>
                            <option value="finished_goods">Finished Goods</option>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="small font-weight-bold">Description</label>
                        <textarea class="form-control form-control-sm" id="lDescription" name="description" rows="2"></textarea>
                    </div>
                    <div id="locationFormErrors" class="alert alert-danger py-2 px-3 small d-none"></div>
                </form>
            </div>
            <div class="modal-footer py-2">
                <button type="button" class="btn btn-secondary btn-sm" data-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-secondary btn-sm font-weight-bold px-4" id="btnSaveLocation">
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
    var table = $('#locationsTable').DataTable({
        processing: true, serverSide: true,
        ajax: { url: "{{ route('master.storage-locations.data') }}", type: 'POST', headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') } },
        columns: [
            { data: 'id', orderable: false, searchable: false },
            { data: 'location_code' }, { data: 'name' }, { data: 'type' }, { data: 'description' }, { data: 'status' },
            { data: 'actions', orderable: false, searchable: false, className: 'text-right' }
        ],
        order: [[0, 'desc']]
    });

    $('#btnAddLocation').on('click', function () { openModal(null); });
    $(document).on('click', '.btn-edit-location', function () { openModal($(this).data('id')); });

    function openModal(id) {
        $('#locationForm')[0].reset(); $('#locationFormErrors').addClass('d-none').html('');
        if (id) {
            $('#modalLocationTitle').text('Edit Location'); $('#locationId').val(id);
            $.get("{{ url('master/storage-locations') }}/" + id + '/edit-data', function (l) {
                $('#lName').val(l.name); $('#lType').val(l.type); $('#lDescription').val(l.description);
            });
        } else { $('#modalLocationTitle').text('New Storage Location'); $('#locationId').val(''); }
        $('#modalLocation').modal('show');
    }

    $('#btnSaveLocation').on('click', function () {
        var id = $('#locationId').val();
        $.ajax({
            url: id ? "{{ url('master/storage-locations') }}/" + id : "{{ route('master.storage-locations.store') }}",
            type: id ? 'PUT' : 'POST',
            headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') },
            data: $('#locationForm').serialize(),
            success: function (res) {
                if (res.success) { $('#modalLocation').modal('hide'); table.draw(false);
                    Swal.fire({ icon: 'success', title: 'Saved', text: res.message, timer: 1500, showConfirmButton: false }); }
            },
            error: function (xhr) {
                var e = xhr.responseJSON?.errors;
                $('#locationFormErrors').html(e ? Object.values(e).map(x=>x[0]).join('<br>') : (xhr.responseJSON?.message || 'Error.')).removeClass('d-none');
            }
        });
    });

    $(document).on('click', '.btn-toggle-location', function () {
        var id = $(this).data('id');
        Swal.fire({ title: 'Change status?', icon: 'question', showCancelButton: true, confirmButtonColor: '#6c757d', confirmButtonText: 'Yes' }).then(function (r) {
            if (r.isConfirmed) {
                $.ajax({ url: "{{ url('master/storage-locations') }}/" + id + '/toggle', type: 'POST',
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
