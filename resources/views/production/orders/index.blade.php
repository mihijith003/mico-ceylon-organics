@extends('layouts.app')
@section('title', 'Production Orders')

@section('content')
@include('layouts.production_navbar')

<div class="page-header d-flex align-items-center justify-content-between">
    <h1><i class="fas fa-industry mr-2 text-warning"></i>Production Orders</h1>
    <small class="text-muted">Create these from an approved sales order.</small>
</div>

<div class="row mb-3">
    <div class="col-6 col-lg-4 mb-2"><x-stat-card title="Planned" :value="$stats['planned']" icon="fas fa-clipboard-list" color="secondary" /></div>
    <div class="col-6 col-lg-4 mb-2"><x-stat-card title="In Progress" :value="$stats['in_progress']" icon="fas fa-cogs" color="warning" /></div>
    <div class="col-6 col-lg-4 mb-2"><x-stat-card title="Completed" :value="$stats['completed']" icon="fas fa-flag-checkered" color="success" /></div>
</div>

<div class="card shadow-sm border-0">
    <div class="card-body p-3">
        <div class="row mb-2">
            <div class="col-md-3 mb-1">
                <select id="fStatus" class="form-control form-control-sm">
                    <option value="">All Statuses</option>
                    @foreach(\App\Models\SalesProductionOrder::STATUS_LABELS as $value => $label)
                        <option value="{{ $value }}">{{ $label[0] }}</option>
                    @endforeach
                </select>
            </div>
        </div>
        <div class="table-responsive">
            <table id="prdTable" class="table table-bordered table-striped table-hover table-sm nowrap w-100 mb-0" style="font-size:.85rem;">
                <thead class="thead-light">
                    <tr>
                        <th style="width:40px">#</th><th>PRD #</th><th>SALES ORDER</th><th>CUSTOMER</th><th>PRODUCT</th>
                        <th class="text-right">TARGET (KG)</th><th class="text-right">DONE (KG)</th><th>PROGRESS</th><th class="text-right">OPEN BATCHES</th><th>STATUS</th><th class="text-right">ACTIONS</th>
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
$(function () {
    var table = $('#prdTable').DataTable({
        processing: true, serverSide: true, ordering: false,
        ajax: {
            url: "{{ route('production.orders.data') }}", type: 'POST',
            headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') },
            data: function (d) { d.status = $('#fStatus').val(); }
        },
        columns: [
            { data: 'id' }, { data: 'prd' }, { data: 'so' }, { data: 'customer' }, { data: 'product' },
            { data: 'target', className: 'text-right' }, { data: 'completed', className: 'text-right' },
            { data: 'progress' }, { data: 'open', className: 'text-right' }, { data: 'status' }, { data: 'actions', className: 'text-right' }
        ]
    });
    $('#fStatus').on('change', function () { table.draw(); });
});
</script>
@endpush
