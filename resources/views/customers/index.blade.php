@extends('layouts.app')
@section('title', 'Customers — Master Files')

@section('content')
@include('layouts.master_navbar')

<div class="page-header d-flex align-items-center justify-content-between">
    <h1><i class="fas fa-users mr-2 text-primary"></i>Customers</h1>
    <button class="btn btn-primary btn-sm px-3 font-weight-bold shadow-sm" id="btnAddCustomer">
        <i class="fas fa-plus mr-1"></i> New Customer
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
            <table id="customersTable" class="table table-bordered table-striped table-hover table-sm nowrap w-100 mb-0" style="font-size:.875rem;">
                <thead class="thead-light">
                    <tr>
                        <th style="width:40px">#</th>
                        <th style="width:120px">CODE</th>
                        <th>NAME</th>
                        <th style="width:110px">TYPE</th>
                        <th>CONTACT</th>
                        <th>EMAIL</th>
                        <th style="width:90px">CITY</th>
                        <th style="width:120px" class="text-right">CREDIT LIMIT</th>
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
<div class="modal fade" id="modalViewCustomer" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header py-2">
                <h5 class="modal-title font-weight-bold"><i class="fas fa-users text-primary mr-2"></i>Customer Details</h5>
                <button type="button" class="close" data-dismiss="modal"><span>&times;</span></button>
            </div>
            <div class="modal-body" id="viewCustomerBody">
                <div class="text-center py-4"><i class="fas fa-spinner fa-spin fa-2x text-muted"></i></div>
            </div>
        </div>
    </div>
</div>

{{-- Add / Edit Modal --}}
<div class="modal fade" id="modalCustomer" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header py-2">
                <h5 class="modal-title font-weight-bold" id="modalCustomerTitle">New Customer</h5>
                <button type="button" class="close" data-dismiss="modal"><span>&times;</span></button>
            </div>
            <div class="modal-body">
                <form id="customerForm">
                    @csrf
                    <input type="hidden" id="customerId" value="">
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="small font-weight-bold">Name <span class="text-danger">*</span></label>
                            <input type="text" class="form-control form-control-sm" id="cName" name="name" required maxlength="200">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="small font-weight-bold">Customer Type</label>
                            <input type="text" class="form-control form-control-sm" id="cType" name="customer_type" placeholder="e.g. Wholesale, Retail, Export" maxlength="100">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="small font-weight-bold">Contact Person</label>
                            <input type="text" class="form-control form-control-sm" id="cContactPerson" name="contact_person" maxlength="150">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="small font-weight-bold">Email</label>
                            <input type="email" class="form-control form-control-sm" id="cEmail" name="email" maxlength="200">
                        </div>
                        <div class="col-md-3 mb-3">
                            <label class="small font-weight-bold">Phone</label>
                            <input type="text" class="form-control form-control-sm" id="cPhone" name="phone" maxlength="30">
                        </div>
                        <div class="col-md-3 mb-3">
                            <label class="small font-weight-bold">Mobile</label>
                            <input type="text" class="form-control form-control-sm" id="cMobile" name="mobile" maxlength="30">
                        </div>
                        <div class="col-md-4 mb-3">
                            <label class="small font-weight-bold">City</label>
                            <input type="text" class="form-control form-control-sm" id="cCity" name="city" maxlength="100">
                        </div>
                        <div class="col-md-4 mb-3">
                            <label class="small font-weight-bold">Tax Number</label>
                            <input type="text" class="form-control form-control-sm" id="cTaxNumber" name="tax_number" maxlength="50">
                        </div>
                        <div class="col-md-4 mb-3">
                            <label class="small font-weight-bold">Credit Limit (Rs.)</label>
                            <input type="number" step="0.01" min="0" class="form-control form-control-sm" id="cCreditLimit" name="credit_limit" value="0">
                        </div>
                        <div class="col-md-12 mb-3">
                            <label class="small font-weight-bold">Credit Terms</label>
                            <input type="text" class="form-control form-control-sm" id="cCreditTerms" name="credit_terms" placeholder="e.g. Net 60 Days" maxlength="255">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="small font-weight-bold">Billing Address</label>
                            <textarea class="form-control form-control-sm" id="cBillingAddress" name="billing_address" rows="2"></textarea>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="small font-weight-bold">Delivery Address</label>
                            <textarea class="form-control form-control-sm" id="cDeliveryAddress" name="delivery_address" rows="2"></textarea>
                        </div>
                        <div class="col-12 mb-3">
                            <label class="small font-weight-bold">Notes</label>
                            <textarea class="form-control form-control-sm" id="cNotes" name="notes" rows="2"></textarea>
                        </div>
                    </div>
                    <div id="customerFormErrors" class="alert alert-danger py-2 px-3 small d-none"></div>
                </form>
            </div>
            <div class="modal-footer py-2">
                <button type="button" class="btn btn-secondary btn-sm" data-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-primary btn-sm font-weight-bold px-4" id="btnSaveCustomer">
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
    var table = $('#customersTable').DataTable({
        processing: true, serverSide: true,
        ajax: {
            url: "{{ route('master.customers.data') }}", type: 'POST',
            headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') },
            data: function (d) { d.status = $('#filterStatus').val(); }
        },
        columns: [
            { data: 'id', orderable: false, searchable: false },
            { data: 'customer_code' }, { data: 'name' }, { data: 'customer_type' },
            { data: 'contact_person' }, { data: 'email' }, { data: 'city' },
            { data: 'credit_limit', className: 'text-right' },
            { data: 'status' },
            { data: 'actions', orderable: false, searchable: false, className: 'text-right' }
        ],
        order: [[0, 'desc']]
    });

    $('#filterStatus').on('change', function () { table.draw(); });
    $('#btnResetFilter').on('click', function () { $('#filterStatus').val(''); table.draw(); });

    function row(label, val) {
        return '<div class="col-md-6 mb-2"><small class="text-muted d-block">' + label + '</small><span>' + (val || '—') + '</span></div>';
    }

    $(document).on('click', '.btn-view-customer', function () {
        $('#viewCustomerBody').html('<div class="text-center py-4"><i class="fas fa-spinner fa-spin fa-2x text-muted"></i></div>');
        $('#modalViewCustomer').modal('show');
        $.get("{{ url('master/customers') }}/" + $(this).data('id'), function (c) {
            $('#viewCustomerBody').html('<div class="row">'
                + row('Code', c.customer_code) + row('Name', c.name)
                + row('Type', c.customer_type) + row('Contact', c.contact_person)
                + row('Email', c.email) + row('Phone', c.phone)
                + row('City', c.city) + row('Tax Number', c.tax_number)
                + row('Credit Terms', c.credit_terms) + row('Credit Limit', 'Rs. ' + parseFloat(c.credit_limit).toLocaleString('en-US', {minimumFractionDigits:2}))
                + row('Billing Address', c.billing_address) + row('Delivery Address', c.delivery_address)
                + row('Notes', c.notes) + '</div>');
        });
    });

    $('#btnAddCustomer').on('click', function () { openModal(null); });
    $(document).on('click', '.btn-edit-customer', function () { openModal($(this).data('id')); });

    function openModal(id) {
        $('#customerForm')[0].reset();
        $('#customerFormErrors').addClass('d-none').html('');
        $('#cCreditLimit').val('0');
        if (id) {
            $('#modalCustomerTitle').text('Edit Customer'); $('#customerId').val(id);
            $.get("{{ url('master/customers') }}/" + id + '/edit-data', function (c) {
                $('#cName').val(c.name); $('#cType').val(c.customer_type);
                $('#cContactPerson').val(c.contact_person); $('#cEmail').val(c.email);
                $('#cPhone').val(c.phone); $('#cMobile').val(c.mobile);
                $('#cCity').val(c.city); $('#cTaxNumber').val(c.tax_number);
                $('#cCreditTerms').val(c.credit_terms); $('#cCreditLimit').val(c.credit_limit);
                $('#cBillingAddress').val(c.billing_address); $('#cDeliveryAddress').val(c.delivery_address);
                $('#cNotes').val(c.notes);
            });
        } else {
            $('#modalCustomerTitle').text('New Customer'); $('#customerId').val('');
        }
        $('#modalCustomer').modal('show');
    }

    $('#btnSaveCustomer').on('click', function () {
        var id = $('#customerId').val();
        $.ajax({
            url: id ? "{{ url('master/customers') }}/" + id : "{{ route('master.customers.store') }}",
            type: id ? 'PUT' : 'POST',
            headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') },
            data: $('#customerForm').serialize(),
            success: function (res) {
                if (res.success) { $('#modalCustomer').modal('hide'); table.draw(false);
                    Swal.fire({ icon: 'success', title: 'Saved', text: res.message, timer: 1500, showConfirmButton: false }); }
            },
            error: function (xhr) {
                var e = xhr.responseJSON?.errors;
                $('#customerFormErrors').html(e ? Object.values(e).map(x=>x[0]).join('<br>') : (xhr.responseJSON?.message || 'Error.')).removeClass('d-none');
            }
        });
    });

    $(document).on('click', '.btn-toggle-customer', function () {
        var id = $(this).data('id');
        Swal.fire({ title: 'Change status?', icon: 'question', showCancelButton: true, confirmButtonColor: '#007bff', confirmButtonText: 'Yes' }).then(function (r) {
            if (r.isConfirmed) {
                $.ajax({ url: "{{ url('master/customers') }}/" + id + '/toggle', type: 'POST',
                    headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') },
                    success: function (res) {
                        if (res.success) { Swal.fire({ icon: 'success', title: 'Done', text: res.message, timer: 1500, showConfirmButton: false }); table.draw(false); }
                        else { Swal.fire({ icon: 'error', title: 'Cannot deactivate', text: res.message }); }
                    }
                });
            }
        });
    });
});
</script>
@endpush
