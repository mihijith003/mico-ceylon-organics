@extends('layouts.app')
@section('title', 'Production & Costing')

@section('content')
@include('layouts.production_navbar')

<div class="page-header d-flex align-items-center justify-content-between">
    <h1><i class="fas fa-industry mr-2 text-info"></i>Production &amp; Costing</h1>
    <a href="{{ route('production-orders.create') }}" class="btn btn-info btn-sm px-3 font-weight-bold shadow-sm">
        <i class="fas fa-plus mr-1"></i> New Production Run
    </a>
</div>

<div class="row mb-3">
    <div class="col-6 col-lg-3 mb-2"><x-stat-card title="Total Runs" :value="$stats['total']" icon="fas fa-industry" color="info" /></div>
    <div class="col-6 col-lg-3 mb-2"><x-stat-card title="Dehydrated Runs" :value="$stats['dehydrated']" icon="fas fa-sun" color="warning" /></div>
    <div class="col-6 col-lg-3 mb-2"><x-stat-card title="Bottled Runs" :value="$stats['bottled']" icon="fas fa-wine-bottle" color="primary" /></div>
    <div class="col-6 col-lg-3 mb-2"><x-stat-card title="Avg Flesh Yield" :value="$stats['avg_flesh_yield'] . '%'" icon="fas fa-percentage" color="success" /></div>
</div>

<div class="card shadow-sm border-0">
    <div class="card-body p-3">
        <div class="row mb-2">
            <div class="col-md-3 mb-1">
                <select id="filterProcess" class="form-control form-control-sm">
                    <option value="">All Process Types</option>
                    <option value="dehydrated">Dehydrated</option>
                    <option value="bottled">Bottled</option>
                </select>
            </div>
            <div class="col-md-3 mb-1">
                <select id="filterStatus" class="form-control form-control-sm">
                    <option value="">All Statuses</option>
                    <option value="draft">Draft</option>
                    <option value="completed">Completed</option>
                    <option value="cancelled">Cancelled</option>
                </select>
            </div>
            <div class="col-md-2 mb-1">
                <button id="btnResetFilter" class="btn btn-outline-secondary btn-sm w-100"><i class="fas fa-redo mr-1"></i> Reset</button>
            </div>
        </div>
        <div class="table-responsive">
            <table id="prdTable" class="table table-bordered table-striped table-hover table-sm nowrap w-100 mb-0" style="font-size:.85rem;">
                <thead class="thead-light">
                    <tr>
                        <th style="width:40px">#</th>
                        <th>RUN #</th>
                        <th>DATE</th>
                        <th>ORDER REF</th>
                        <th>PROCESS</th>
                        <th>FINISHED PRODUCT</th>
                        <th class="text-right">GROSS (KG)</th>
                        <th class="text-right">ROTTEN (KG)</th>
                        <th class="text-right">FLESH (KG)</th>
                        <th class="text-right">PEEL (KG)</th>
                        <th class="text-right">TOTAL COST</th>
                        <th class="text-right">UNIT COST</th>
                        <th>STATUS</th>
                        <th class="text-right" style="width:140px">ACTIONS</th>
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
    var table = $('#prdTable').DataTable({
        processing: true, serverSide: true, ordering: false,
        ajax: {
            url: "{{ route('production-orders.data') }}", type: 'POST',
            headers: { 'X-CSRF-TOKEN': csrf },
            data: function (d) { d.process_type = $('#filterProcess').val(); d.status = $('#filterStatus').val(); }
        },
        columns: [
            { data: 'id' }, { data: 'production_number' }, { data: 'production_date' }, { data: 'order_reference' },
            { data: 'process_type' }, { data: 'finished_item' },
            { data: 'total_gross_fruit_qty', className: 'text-right' },
            { data: 'total_rotten_qty', className: 'text-right text-danger' },
            { data: 'total_flesh_qty', className: 'text-right text-success font-weight-bold' },
            { data: 'total_peel_qty', className: 'text-right' },
            { data: 'total_production_cost', className: 'text-right' },
            { data: 'finished_unit_cost', className: 'text-right font-weight-bold' },
            { data: 'status' }, { data: 'actions', className: 'text-right' }
        ]
    });

    $('#filterProcess, #filterStatus').on('change', function () { table.draw(); });
    $('#btnResetFilter').on('click', function () { $('#filterProcess, #filterStatus').val(''); table.draw(); });

    function act(id, action, title, text, color) {
        Swal.fire({ title: title, text: text, icon: 'question', showCancelButton: true, confirmButtonColor: color, confirmButtonText: 'Yes' }).then(function (r) {
            if (!r.isConfirmed) return;
            $.ajax({
                url: "{{ url('production-orders') }}/" + id + '/' + action, type: 'POST',
                headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json' },
                success: function (res) {
                    Swal.fire({ icon: 'success', title: 'Done', text: res.message, timer: 1400, showConfirmButton: false });
                    setTimeout(function () { location.reload(); }, 1500);
                },
                error: function (xhr) {
                    Swal.fire({ icon: 'error', title: 'Not allowed', text: (xhr.responseJSON && xhr.responseJSON.message) || 'Request failed.' });
                }
            });
        });
    }

    $(document).on('click', '.btn-complete-prd', function () {
        act($(this).data('id'), 'complete', 'Complete ' + $(this).data('number') + '?', 'Raw fruit & packaging will be deducted and finished stock created.', '#28a745');
    });
    $(document).on('click', '.btn-cancel-prd', function () {
        act($(this).data('id'), 'cancel', 'Cancel ' + $(this).data('number') + '?', 'This cannot be undone.', '#dc3545');
    });
});
</script>
@endpush
