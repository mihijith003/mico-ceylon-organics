@extends('layouts.app')
@section('title', 'Suppliers — Master Files')

@section('content')
@include('layouts.master_navbar')

<div class="page-header d-flex align-items-center justify-content-between">
    <h1><i class="fas fa-truck mr-2 text-success"></i>Suppliers</h1>
    <button class="btn btn-success btn-sm px-3 font-weight-bold shadow-sm" id="btnAddSupplier">
        <i class="fas fa-plus mr-1"></i> New Supplier
    </button>
</div>

<div class="card shadow-sm border-0">
    <div class="card-body p-3">
        <div class="row mb-2">
            <div class="col-md-4">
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
            <table id="suppliersTable" class="table table-bordered table-striped table-hover table-sm nowrap w-100 mb-0" style="font-size: .875rem;">
                <thead class="thead-light">
                    <tr>
                        <th style="width:40px">#</th>
                        <th style="width:120px">CODE</th>
                        <th>NAME</th>
                        <th>CONTACT</th>
                        <th>EMAIL</th>
                        <th>PHONE</th>
                        <th style="width:90px">CITY</th>
                        <th style="width:90px">STATUS</th>
                        <th style="width:120px" class="text-right">ACTIONS</th>
                    </tr>
                </thead>
                <tbody></tbody>
            </table>
        </div>
    </div>
</div>

{{-- View Modal --}}
<div class="modal fade" id="modalViewSupplier" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header py-2">
                <h5 class="modal-title font-weight-bold"><i class="fas fa-truck text-success mr-2"></i>Supplier Details</h5>
                <button type="button" class="close" data-dismiss="modal"><span>&times;</span></button>
            </div>
            <div class="modal-body" id="viewSupplierBody">
                <div class="text-center py-4"><i class="fas fa-spinner fa-spin fa-2x text-muted"></i></div>
            </div>
        </div>
    </div>
</div>

{{-- Add / Edit Modal --}}
<div class="modal fade" id="modalSupplier" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header py-2">
                <h5 class="modal-title font-weight-bold" id="modalSupplierTitle">New Supplier</h5>
                <button type="button" class="close" data-dismiss="modal"><span>&times;</span></button>
            </div>
            <div class="modal-body">
                <form id="supplierForm">
                    @csrf
                    <input type="hidden" id="supplierId" value="">
                    <input type="hidden" id="supplierMethod" value="POST">
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="small font-weight-bold">Name <span class="text-danger">*</span></label>
                            <input type="text" class="form-control form-control-sm" id="sName" name="name" required maxlength="200">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="small font-weight-bold">Contact Person</label>
                            <input type="text" class="form-control form-control-sm" id="sContactPerson" name="contact_person" maxlength="150">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="small font-weight-bold">Email</label>
                            <input type="email" class="form-control form-control-sm" id="sEmail" name="email" maxlength="200">
                        </div>
                        <div class="col-md-3 mb-3">
                            <label class="small font-weight-bold">Phone</label>
                            <input type="text" class="form-control form-control-sm" id="sPhone" name="phone" maxlength="30">
                        </div>
                        <div class="col-md-3 mb-3">
                            <label class="small font-weight-bold">Mobile</label>
                            <input type="text" class="form-control form-control-sm" id="sMobile" name="mobile" maxlength="30">
                        </div>
                        <div class="col-md-8 mb-3">
                            <label class="small font-weight-bold">Address</label>
                            <textarea class="form-control form-control-sm" id="sAddress" name="address" rows="2"></textarea>
                        </div>
                        <div class="col-md-4 mb-3">
                            <label class="small font-weight-bold">City</label>
                            <input type="text" class="form-control form-control-sm" id="sCity" name="city" maxlength="100">
                        </div>
                        <div class="col-md-4 mb-3">
                            <label class="small font-weight-bold">Tax Number</label>
                            <input type="text" class="form-control form-control-sm" id="sTaxNumber" name="tax_number" maxlength="50">
                        </div>
                        <div class="col-md-8 mb-3">
                            <label class="small font-weight-bold">Payment Terms</label>
                            <input type="text" class="form-control form-control-sm" id="sPaymentTerms" name="payment_terms" placeholder="e.g. Net 30 Days, COD" maxlength="255">
                        </div>
                        <div class="col-12 mb-3">
                            <label class="small font-weight-bold">Notes</label>
                            <textarea class="form-control form-control-sm" id="sNotes" name="notes" rows="2"></textarea>
                        </div>
                    </div>
                    <div id="supplierFormErrors" class="alert alert-danger py-2 px-3 small d-none"></div>
                </form>
            </div>
            <div class="modal-footer py-2">
                <button type="button" class="btn btn-secondary btn-sm" data-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-success btn-sm font-weight-bold px-4" id="btnSaveSupplier">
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
    var table = $('#suppliersTable').DataTable({
        processing: true, serverSide: true,
        ajax: {
            url: "{{ route('master.suppliers.data') }}", type: 'POST',
            headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') },
            data: function (d) { d.status = $('#filterStatus').val(); }
        },
        columns: [
            { data: 'id', orderable: false, searchable: false },
            { data: 'supplier_code' },
            { data: 'name' },
            { data: 'contact_person' },
            { data: 'email' },
            { data: 'phone' },
            { data: 'city' },
            { data: 'status' },
            { data: 'actions', orderable: false, searchable: false, className: 'text-right' }
        ],
        order: [[0, 'desc']]
    });

    $('#filterStatus').on('change', function () { table.draw(); });
    $('#btnResetFilter').on('click', function () { $('#filterStatus').val(''); table.draw(); });

    // View
    $(document).on('click', '.btn-view-supplier', function () {
        var id = $(this).data('id');
        $('#viewSupplierBody').html('<div class="text-center py-4"><i class="fas fa-spinner fa-spin fa-2x text-muted"></i></div>');
        $('#modalViewSupplier').modal('show');
        $.get("{{ url('master/suppliers') }}/" + id, function (s) {
            var html = '<div class="row">'
                + row('Code', s.supplier_code) + row('Name', s.name)
                + row('Contact Person', s.contact_person) + row('Email', s.email)
                + row('Phone', s.phone) + row('Mobile', s.mobile)
                + row('City', s.city) + row('Tax Number', s.tax_number)
                + row('Payment Terms', s.payment_terms) + row('Notes', s.notes)
                + row('Status', s.status ? '<span class="badge badge-success">Active</span>' : '<span class="badge badge-secondary">Inactive</span>')
                + '</div>';
            $('#viewSupplierBody').html(html);
        });
    });

    function row(label, value) {
        return '<div class="col-md-6 mb-2"><small class="text-muted d-block">' + label + '</small><span class="font-weight-500">' + (value || '—') + '</span></div>';
    }

    // Open Add modal
    $('#btnAddSupplier').on('click', function () {
        openModal(null);
    });

    // Open Edit modal
    $(document).on('click', '.btn-edit-supplier', function () {
        openModal($(this).data('id'));
    });

    function openModal(id) {
        $('#supplierForm')[0].reset();
        $('#supplierFormErrors').addClass('d-none').html('');
        if (id) {
            $('#modalSupplierTitle').text('Edit Supplier');
            $('#supplierId').val(id);
            $('#supplierMethod').val('PUT');
            $.get("{{ url('master/suppliers') }}/" + id + '/edit-data', function (s) {
                $('#sName').val(s.name);
                $('#sContactPerson').val(s.contact_person);
                $('#sEmail').val(s.email);
                $('#sPhone').val(s.phone);
                $('#sMobile').val(s.mobile);
                $('#sAddress').val(s.address);
                $('#sCity').val(s.city);
                $('#sTaxNumber').val(s.tax_number);
                $('#sPaymentTerms').val(s.payment_terms);
                $('#sNotes').val(s.notes);
            });
        } else {
            $('#modalSupplierTitle').text('New Supplier');
            $('#supplierId').val('');
            $('#supplierMethod').val('POST');
        }
        $('#modalSupplier').modal('show');
    }

    // Save
    $('#btnSaveSupplier').on('click', function () {
        var id     = $('#supplierId').val();
        var method = id ? 'PUT' : 'POST';
        var url    = id ? "{{ url('master/suppliers') }}/" + id : "{{ route('master.suppliers.store') }}";

        $.ajax({
            url: url, type: method,
            headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') },
            data: $('#supplierForm').serialize(),
            success: function (res) {
                if (res.success) {
                    $('#modalSupplier').modal('hide');
                    table.draw(false);
                    Swal.fire({ icon: 'success', title: 'Saved', text: res.message, timer: 1500, showConfirmButton: false });
                }
            },
            error: function (xhr) {
                var errors = xhr.responseJSON?.errors;
                if (errors) {
                    var msg = Object.values(errors).map(e => e[0]).join('<br>');
                    $('#supplierFormErrors').html(msg).removeClass('d-none');
                } else {
                    $('#supplierFormErrors').html(xhr.responseJSON?.message || 'An error occurred.').removeClass('d-none');
                }
            }
        });
    });

    // Toggle status
    $(document).on('click', '.btn-toggle-supplier', function () {
        var id = $(this).data('id');
        Swal.fire({
            title: 'Change status?', text: 'Toggle the active/inactive status of this supplier.',
            icon: 'question', showCancelButton: true,
            confirmButtonColor: '#2e7d32', confirmButtonText: 'Yes, change it'
        }).then(function (result) {
            if (result.isConfirmed) {
                $.ajax({
                    url: "{{ url('master/suppliers') }}/" + id + '/toggle', type: 'POST',
                    headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') },
                    success: function (res) {
                        if (res.success) {
                            Swal.fire({ icon: 'success', title: 'Done', text: res.message, timer: 1500, showConfirmButton: false });
                            table.draw(false);
                        } else {
                            Swal.fire({ icon: 'error', title: 'Cannot deactivate', text: res.message });
                        }
                    },
                    error: function (xhr) {
                        Swal.fire({ icon: 'error', title: 'Error', text: xhr.responseJSON?.message || 'Failed.' });
                    }
                });
            }
        });
    });
});
</script>
@endpush
