@extends('layouts.app')
@section('title', 'Daily Fruit Batches')

@section('content')
@include('layouts.production_navbar')

<div class="page-header d-flex align-items-center justify-content-between">
    <h1><i class="fas fa-calendar-day mr-2 text-info"></i>Daily Fruit Batches</h1>
    <div>
        @if($ungroupedBatches->count())
            <button type="button" class="btn btn-outline-info btn-sm mr-1" data-toggle="modal" data-target="#consolidateModal">
                <i class="fas fa-object-group mr-1"></i> Consolidate Ungrouped ({{ $ungroupedBatches->count() }})
            </button>
        @endif
        <a href="{{ route('production-orders.create') }}" class="btn btn-info btn-sm px-3 font-weight-bold shadow-sm">
            <i class="fas fa-industry mr-1"></i> New Production Run
        </a>
    </div>
</div>

<div class="row mb-3">
    <div class="col-6 col-lg-3 mb-2"><x-stat-card title="Total Fruit Batches" :value="$stats['total']" icon="fas fa-calendar-day" color="info" /></div>
    <div class="col-6 col-lg-3 mb-2"><x-stat-card title="Open" :value="$stats['open']" icon="fas fa-box-open" color="success" /></div>
    <div class="col-6 col-lg-3 mb-2"><x-stat-card title="In Processing" :value="$stats['in_processing']" icon="fas fa-cogs" color="warning" /></div>
    <div class="col-6 col-lg-3 mb-2"><x-stat-card title="Exhausted" :value="$stats['exhausted']" icon="fas fa-check-double" color="secondary" /></div>
</div>

<div class="card shadow-sm border-0">
    <div class="card-body p-3">
        <div class="row mb-2">
            <div class="col-md-3 mb-1">
                <select id="filterStatus" class="form-control form-control-sm">
                    <option value="">All Statuses</option>
                    <option value="open">Open</option>
                    <option value="in_processing">In Processing</option>
                    <option value="exhausted">Exhausted</option>
                </select>
            </div>
            <div class="col-md-4 mb-1">
                <select id="filterItem" class="form-control form-control-sm">
                    <option value="">All Raw Fruits</option>
                    @foreach($rawFruits as $f)<option value="{{ $f->id }}">{{ $f->item_code }} — {{ $f->name }}</option>@endforeach
                </select>
            </div>
            <div class="col-md-2 mb-1">
                <button id="btnResetFilter" class="btn btn-outline-secondary btn-sm w-100"><i class="fas fa-redo mr-1"></i> Reset</button>
            </div>
        </div>
        <div class="table-responsive">
            <table id="fbTable" class="table table-bordered table-striped table-hover table-sm nowrap w-100 mb-0" style="font-size:.875rem;">
                <thead class="thead-light">
                    <tr>
                        <th style="width:40px">#</th>
                        <th>BATCH CODE</th>
                        <th>BATCH LABEL</th>
                        <th>INTAKE DATE</th>
                        <th>RAW FRUIT</th>
                        <th>SUPPLIERS / RECEIPTS</th>
                        <th class="text-right">TOTAL RECEIVED</th>
                        <th class="text-right">REMAINING</th>
                        <th class="text-right">WEIGHTED AVG COST/KG</th>
                        <th>STATUS</th>
                        <th class="text-right" style="width:70px">ACTIONS</th>
                    </tr>
                </thead>
                <tbody></tbody>
            </table>
        </div>
    </div>
</div>

@if($ungroupedBatches->count())
<div class="modal fade" id="consolidateModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered" role="document">
        <div class="modal-content">
            <div class="modal-header py-2 bg-light">
                <h6 class="modal-title font-weight-bold"><i class="fas fa-object-group mr-1 text-info"></i> Consolidate Ungrouped Raw Fruit Stock Batches</h6>
                <button type="button" class="close" data-dismiss="modal"><span>&times;</span></button>
            </div>
            <form method="POST" action="{{ route('daily-batches.consolidate') }}">
                @csrf
                <div class="modal-body small">
                    <div class="row mb-2">
                        <div class="col-md-4">
                            <label class="font-weight-bold">Intake Date <span class="text-danger">*</span></label>
                            <input type="date" name="intake_date" class="form-control form-control-sm" value="{{ now()->format('Y-m-d') }}" required>
                        </div>
                        <div class="col-md-8">
                            <label class="font-weight-bold">Batch Label (optional)</label>
                            <input type="text" name="batch_label" class="form-control form-control-sm" placeholder="Auto-generated (e.g. Day 1 - Batch 1) if left blank">
                        </div>
                    </div>
                    <div class="table-responsive" style="max-height:260px;">
                        <table class="table table-sm table-bordered mb-0">
                            <thead class="thead-light">
                                <tr><th style="width:30px"></th><th>Batch</th><th>Item</th><th>Supplier</th><th class="text-right">Qty</th><th class="text-right">Cost</th></tr>
                            </thead>
                            <tbody>
                                @foreach($ungroupedBatches as $ub)
                                <tr>
                                    <td><input type="checkbox" name="stock_batch_ids[]" value="{{ $ub->id }}"></td>
                                    <td>{{ $ub->batch_no }}</td>
                                    <td>{{ $ub->item->name ?? '—' }}</td>
                                    <td>{{ $ub->grn?->purchaseOrder?->supplier?->name ?? '—' }}</td>
                                    <td class="text-right">{{ number_format((float)$ub->qty_on_hand, 3) }}</td>
                                    <td class="text-right">{{ number_format((float)$ub->unit_cost, 4) }}</td>
                                </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
                <div class="modal-footer py-2">
                    <button type="button" class="btn btn-outline-secondary btn-sm" data-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-info btn-sm font-weight-bold">Consolidate Selected</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endif
@endsection

@push('scripts')
<script>
$(document).ready(function () {
    var table = $('#fbTable').DataTable({
        processing: true, serverSide: true, ordering: false,
        ajax: {
            url: "{{ route('daily-batches.data') }}", type: 'POST',
            headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') },
            data: function (d) { d.status = $('#filterStatus').val(); d.item_id = $('#filterItem').val(); }
        },
        columns: [
            { data: 'id' }, { data: 'batch_code' }, { data: 'batch_label' }, { data: 'intake_date' },
            { data: 'item' }, { data: 'suppliers_count' },
            { data: 'total_received_qty', className: 'text-right' },
            { data: 'qty_remaining', className: 'text-right font-weight-bold' },
            { data: 'weighted_unit_cost', className: 'text-right' },
            { data: 'status' }, { data: 'actions', className: 'text-right' }
        ]
    });

    $('#filterStatus, #filterItem').on('change', function () { table.draw(); });
    $('#btnResetFilter').on('click', function () { $('#filterStatus, #filterItem').val(''); table.draw(); });
});
</script>
@endpush
