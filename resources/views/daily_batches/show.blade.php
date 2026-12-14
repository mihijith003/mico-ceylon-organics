@extends('layouts.app')
@section('title', $batch->batch_code . ' — Daily Fruit Batch')

@section('content')
@include('layouts.production_navbar')

<div class="page-header d-flex align-items-center justify-content-between">
    <div>
        <h1><i class="fas fa-calendar-day mr-2 text-info"></i>{{ $batch->batch_code }} — {{ $batch->batch_label }} {!! $batch->status_badge !!}</h1>
        <small class="text-muted">Intake Date: {{ $batch->intake_date->format('Y-m-d') }} | {{ $batch->item->item_code ?? '' }} — {{ $batch->item->name ?? '' }}</small>
    </div>
    <div>
        @if((float)$batch->qty_remaining > 0)
            <a href="{{ route('production-orders.create') }}" class="btn btn-info btn-sm mr-1"><i class="fas fa-industry mr-1"></i> Use in Production</a>
        @endif
        <a href="{{ route('daily-batches.index') }}" class="btn btn-outline-secondary btn-sm"><i class="fas fa-arrow-left mr-1"></i> Back</a>
    </div>
</div>

<div class="row mb-3">
    <div class="col-6 col-lg-3 mb-2"><x-stat-card title="Total Received" :value="number_format((float)$batch->total_received_qty, 3) . ' ' . ($batch->uom->code ?? '')" icon="fas fa-truck-loading" color="info" /></div>
    <div class="col-6 col-lg-3 mb-2"><x-stat-card title="Remaining Qty" :value="number_format((float)$batch->qty_remaining, 3) . ' ' . ($batch->uom->code ?? '')" icon="fas fa-cubes" color="success" /></div>
    <div class="col-6 col-lg-3 mb-2"><x-stat-card title="Total Raw Cost (Rs.)" :value="number_format((float)$batch->total_raw_cost, 2)" icon="fas fa-coins" color="primary" /></div>
    <div class="col-6 col-lg-3 mb-2"><x-stat-card title="Weighted Avg Cost / KG" :value="'Rs. ' . number_format((float)$batch->weighted_unit_cost, 4)" icon="fas fa-balance-scale" color="warning" /></div>
</div>

<div class="row">
    <div class="col-lg-8">
        <div class="card shadow-sm border-0 mb-3">
            <div class="card-header py-2 bg-transparent border-bottom"><h6 class="mb-0 font-weight-bold">Supplier Receipts Breakdown ({{ $batch->sources->count() }})</h6></div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-sm table-hover mb-0" style="font-size:.85rem;">
                        <thead class="thead-light">
                            <tr><th>Supplier</th><th>GRN</th><th>Stock Batch</th><th class="text-right">Qty</th><th class="text-right">Unit Price</th><th class="text-right">Line Cost (Rs.)</th></tr>
                        </thead>
                        <tbody>
                            @foreach($batch->sources as $s)
                            <tr>
                                <td>{{ $s->supplier->name ?? '—' }}</td>
                                <td>@if($s->grn)<a href="{{ route('grns.show', $s->grn_id) }}">{{ $s->grn->grn_number }}</a>@else — @endif</td>
                                <td>@if($s->stockBatch)<a href="{{ route('stock.batches.show', $s->stock_batch_id) }}" class="badge badge-info">{{ $s->stockBatch->batch_no }}</a>@else — @endif</td>
                                <td class="text-right">{{ number_format((float)$s->allocated_qty, 3) }}</td>
                                <td class="text-right">{{ number_format((float)$s->unit_cost, 4) }}</td>
                                <td class="text-right font-weight-bold">{{ number_format((float)$s->line_cost, 2) }}</td>
                            </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="card shadow-sm border-0 mb-3">
            <div class="card-header py-2 bg-transparent border-bottom"><h6 class="mb-0 font-weight-bold">Sorting &amp; Production Usage ({{ $batch->consumptions->count() }})</h6></div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-sm table-hover mb-0" style="font-size:.85rem;">
                        <thead class="thead-light">
                            <tr><th>Run #</th><th>Process</th><th class="text-right">Picked</th><th class="text-right">Rotten</th><th class="text-right">Peel</th><th class="text-right">Flesh</th><th class="text-right">Seed/Waste</th><th class="text-right">Raw Cost</th></tr>
                        </thead>
                        <tbody>
                            @forelse($batch->consumptions as $c)
                            <tr>
                                <td><a href="{{ route('production-orders.show', $c->production_order_id) }}" class="font-weight-bold">{{ $c->productionOrder->production_number ?? '' }}</a></td>
                                <td>{!! $c->productionOrder->process_badge ?? '' !!}</td>
                                <td class="text-right">{{ number_format((float)$c->gross_picked_qty, 3) }}</td>
                                <td class="text-right text-danger">{{ number_format((float)$c->rotten_qty, 3) }}</td>
                                <td class="text-right">{{ number_format((float)$c->peel_qty, 3) }}</td>
                                <td class="text-right text-success font-weight-bold">{{ number_format((float)$c->flesh_qty, 3) }}</td>
                                <td class="text-right">{{ number_format((float)$c->seed_waste_qty, 3) }}</td>
                                <td class="text-right">Rs. {{ number_format((float)$c->consumed_raw_cost, 2) }}</td>
                            </tr>
                            @empty
                            <tr><td colspan="8" class="text-center text-muted py-3">Not yet used in any production run.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <div class="col-lg-4">
        <div class="card shadow-sm border-0 mb-3">
            <div class="card-header py-2 bg-transparent border-bottom"><h6 class="mb-0 font-weight-bold">Batch Label &amp; Notes</h6></div>
            <div class="card-body small">
                <form method="POST" action="{{ route('daily-batches.update', $batch->id) }}">
                    @csrf @method('PUT')
                    <div class="form-group mb-2">
                        <label class="font-weight-bold">Batch Label</label>
                        <input type="text" name="batch_label" class="form-control form-control-sm" value="{{ old('batch_label', $batch->batch_label) }}" required maxlength="100">
                    </div>
                    <div class="form-group mb-2">
                        <label class="font-weight-bold">Notes</label>
                        <textarea name="notes" rows="3" class="form-control form-control-sm">{{ old('notes', $batch->notes) }}</textarea>
                    </div>
                    <button type="submit" class="btn btn-info btn-sm btn-block font-weight-bold">Save Details</button>
                </form>
            </div>
        </div>
    </div>
</div>
@endsection
