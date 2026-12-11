@extends('layouts.app')
@section('title', 'Vehicle Inspections')

@section('content')
<div class="page-header d-flex align-items-center justify-content-between">
    <h1><i class="fas fa-clipboard-list mr-2 text-info"></i>Vehicle Inspections</h1>
    <a href="{{ route('vehicle-inspections.create') }}" class="btn btn-info btn-sm px-3 font-weight-bold shadow-sm">
        <i class="fas fa-plus mr-1"></i> New Inspection
    </a>
</div>

<div class="row mb-3">
    <div class="col-6 col-lg-3 mb-2"><x-stat-card title="Total Inspections" :value="$stats['total']" icon="fas fa-clipboard-list" color="info" /></div>
    <div class="col-6 col-lg-3 mb-2"><x-stat-card title="Accepted (Passed)" :value="$stats['passed']" icon="fas fa-check-circle" color="success" /></div>
    <div class="col-6 col-lg-3 mb-2"><x-stat-card title="Accepted w/ Remarks" :value="$stats['conditional']" icon="fas fa-exclamation-circle" color="warning" /></div>
    <div class="col-6 col-lg-3 mb-2"><x-stat-card title="Rejected" :value="$stats['rejected']" icon="fas fa-times-circle" color="danger" /></div>
</div>

<div class="card shadow-sm border-0">
    <div class="card-body p-3">
        <div class="row mb-2">
            <div class="col-md-2 mb-1">
                <select id="filterResult" class="form-control form-control-sm">
                    <option value="">All Outcomes</option>
                    <option value="passed">Accepted</option>
                    <option value="conditional">Accepted with Remarks</option>
                    <option value="rejected">Rejected</option>
                </select>
            </div>
            <div class="col-md-3 mb-1">
                <select id="filterSupplier" class="form-control form-control-sm">
                    <option value="">All Suppliers</option>
                    @foreach($suppliers as $s)<option value="{{ $s->id }}">{{ $s->name }}</option>@endforeach
                </select>
            </div>
            <div class="col-md-2 mb-1"><input type="date" id="filterFrom" class="form-control form-control-sm" title="From Date"></div>
            <div class="col-md-2 mb-1"><input type="date" id="filterTo" class="form-control form-control-sm" title="To Date"></div>
            <div class="col-md-2 mb-1"><button id="btnResetFilter" class="btn btn-outline-secondary btn-sm w-100"><i class="fas fa-redo mr-1"></i> Reset</button></div>
        </div>
        <div class="table-responsive">
            <table id="viTable" class="table table-bordered table-striped table-hover table-sm nowrap w-100 mb-0" style="font-size:.875rem;">
                <thead class="thead-light">
                    <tr>
                        <th style="width:40px">#</th>
                        <th>INSPECTION #</th>
                        <th>DATE</th>
                        <th>VEHICLE NO</th>
                        <th>SUPPLIER</th>
                        <th>PO / GRN REF</th>
                        <th>COMPLIANCE</th>
                        <th>RESULT</th>
                        <th>INSPECTED BY</th>
                        <th class="text-right" style="width:120px">ACTIONS</th>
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
    var table = $('#viTable').DataTable({
        processing: true, serverSide: true, ordering: false,
        ajax: {
            url: "{{ route('vehicle-inspections.data') }}", type: 'POST', headers: { 'X-CSRF-TOKEN': csrf },
            data: function (d) {
                d.overall_result = $('#filterResult').val();
                d.supplier_id = $('#filterSupplier').val();
                d.date_from = $('#filterFrom').val();
                d.date_to = $('#filterTo').val();
            }
        },
        columns: [
            { data: 'id' }, { data: 'inspection_number' }, { data: 'inspection_date' }, { data: 'vehicle_number' },
            { data: 'supplier' }, { data: 'refs' }, { data: 'compliance' }, { data: 'overall_result' },
            { data: 'inspected_by' }, { data: 'actions', className: 'text-right' }
        ]
    });

    $('#filterResult, #filterSupplier, #filterFrom, #filterTo').on('change', function () { table.draw(); });
    $('#btnResetFilter').on('click', function () { $('#filterResult, #filterSupplier, #filterFrom, #filterTo').val(''); table.draw(); });

    $(document).on('click', '.btn-delete-vi', function () {
        var id = $(this).data('id'), num = $(this).data('number');
        Swal.fire({ title: 'Delete ' + num + '?', icon: 'warning', showCancelButton: true, confirmButtonColor: '#dc3545', confirmButtonText: 'Delete' }).then(function (r) {
            if (!r.isConfirmed) return;
            $.ajax({
                url: "{{ url('vehicle-inspections') }}/" + id, type: 'POST', data: { _method: 'DELETE' },
                headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json' },
                success: function (res) {
                    Swal.fire({ icon: 'success', title: 'Deleted', text: res.message, timer: 1400, showConfirmButton: false });
                    setTimeout(function () { location.reload(); }, 1500);
                },
                error: function (xhr) { Swal.fire({ icon: 'error', title: 'Cannot delete', text: (xhr.responseJSON && xhr.responseJSON.message) || 'Failed.' }); }
            });
        });
    });
});
</script>
@endpush
