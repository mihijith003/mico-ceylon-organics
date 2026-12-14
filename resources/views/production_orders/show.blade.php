@extends('layouts.app')
@section('title', $order->production_number . ' — Production Run')

@section('content')
@include('layouts.production_navbar')

<div class="page-header d-flex align-items-center justify-content-between">
    <div>
        <h1><i class="fas fa-industry mr-2 text-info"></i>{{ $order->production_number }} {!! $order->process_badge !!} {!! $order->status_badge !!}</h1>
        <small class="text-muted">Date: {{ $order->production_date->format('Y-m-d') }} | Created by {{ $order->creator->name ?? '—' }}</small>
    </div>
    <div>
        @if($order->isEditable())
            <a href="{{ route('production-orders.edit', $order->id) }}" class="btn btn-info btn-sm mr-1"><i class="fas fa-edit mr-1"></i> Edit</a>
            @if($order->canBeCompleted())
                <button class="btn btn-success btn-sm mr-1 btn-prd-action" data-action="complete" data-title="Complete {{ $order->production_number }}?" data-text="Raw fruit & packaging will be deducted and finished stock created." data-color="#28a745"><i class="fas fa-check mr-1"></i> Complete Run</button>
            @endif
            <button class="btn btn-danger btn-sm mr-1 btn-prd-action" data-action="cancel" data-title="Cancel {{ $order->production_number }}?" data-text="This cannot be undone." data-color="#dc3545"><i class="fas fa-times mr-1"></i> Cancel</button>
        @endif
        <a href="{{ route('production-orders.index') }}" class="btn btn-outline-secondary btn-sm"><i class="fas fa-arrow-left mr-1"></i> Back</a>
    </div>
</div>

@php
    $gross = (float) $order->total_gross_fruit_qty;
    $ripe  = (float) $order->total_ripe_qty;
    $rottenPct = $gross > 0 ? round(((float)$order->total_rotten_qty / $gross) * 100, 1) : 0;
    $peelPct   = $ripe > 0 ? round(((float)$order->total_peel_qty / $ripe) * 100, 1) : 0;
    $yieldPct  = $gross > 0 ? round(((float)$order->total_flesh_qty / $gross) * 100, 1) : 0;
@endphp

{{-- Yield Waterfall Cards --}}
<div class="row mb-3">
    <div class="col-6 col-lg-2 mb-2"><x-stat-card title="Gross Picked (KG)" :value="number_format($gross, 3)" icon="fas fa-weight" color="info" /></div>
    <div class="col-6 col-lg-2 mb-2"><x-stat-card title="Rotten Removed" :value="number_format((float)$order->total_rotten_qty, 3) . ' (' . $rottenPct . '%)'" icon="fas fa-trash-alt" color="danger" /></div>
    <div class="col-6 col-lg-2 mb-2"><x-stat-card title="Ripe Fruit (KG)" :value="number_format($ripe, 3)" icon="fas fa-apple-alt" color="primary" /></div>
    <div class="col-6 col-lg-2 mb-2"><x-stat-card title="Peel Waste" :value="number_format((float)$order->total_peel_qty, 3) . ' (' . $peelPct . '%)'" icon="fas fa-layer-group" color="warning" /></div>
    <div class="col-6 col-lg-2 mb-2"><x-stat-card title="Seed / Other Waste" :value="number_format((float)$order->total_seed_waste_qty, 3)" icon="fas fa-seedling" color="secondary" /></div>
    <div class="col-6 col-lg-2 mb-2"><x-stat-card title="Usable Flesh" :value="number_format((float)$order->total_flesh_qty, 3) . ' (' . $yieldPct . '%)'" icon="fas fa-check-circle" color="success" /></div>
</div>

<div class="row">
    <div class="col-lg-8">
        <div class="card shadow-sm border-0 mb-3">
            <div class="card-header py-2 bg-transparent border-bottom"><h6 class="mb-0 font-weight-bold">Fruit Sorting &amp; Yield Breakdown</h6></div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-sm table-hover mb-0" style="font-size:.84rem;">
                        <thead class="thead-light">
                            <tr>
                                <th>Daily Batch</th><th class="text-right">Gross</th><th class="text-right">Rotten</th>
                                <th class="text-right">Ripe</th><th class="text-right">Peel</th><th class="text-right">Flesh</th>
                                <th class="text-right">Seed/Waste</th><th class="text-right">Raw Cost</th><th class="text-right">Flesh/KG</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($order->fruitConsumptions as $fc)
                            <tr>
                                <td><a href="{{ route('daily-batches.show', $fc->daily_fruit_batch_id) }}" class="font-weight-bold">{{ $fc->dailyFruitBatch->batch_code ?? '' }}</a> <small class="text-muted">{{ $fc->dailyFruitBatch->batch_label ?? '' }}</small></td>
                                <td class="text-right">{{ number_format((float)$fc->gross_picked_qty, 3) }}</td>
                                <td class="text-right text-danger">{{ number_format((float)$fc->rotten_qty, 3) }}</td>
                                <td class="text-right">{{ number_format((float)$fc->ripe_qty, 3) }}</td>
                                <td class="text-right">{{ number_format((float)$fc->peel_qty, 3) }}</td>
                                <td class="text-right text-success font-weight-bold">{{ number_format((float)$fc->flesh_qty, 3) }}</td>
                                <td class="text-right">{{ number_format((float)$fc->seed_waste_qty, 3) }}</td>
                                <td class="text-right">Rs. {{ number_format((float)$fc->consumed_raw_cost, 2) }}</td>
                                <td class="text-right font-weight-bold">Rs. {{ number_format((float)$fc->effective_flesh_cost_per_kg, 4) }}</td>
                            </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        @if($order->packagingConsumptions->count())
        <div class="card shadow-sm border-0 mb-3">
            <div class="card-header py-2 bg-transparent border-bottom"><h6 class="mb-0 font-weight-bold">Packaging Consumed</h6></div>
            <div class="card-body p-0">
                <table class="table table-sm mb-0" style="font-size:.85rem;">
                    <thead class="thead-light"><tr><th>Item</th><th>Batch</th><th class="text-right">Qty</th><th class="text-right">Unit Cost</th><th class="text-right">Total Cost</th></tr></thead>
                    <tbody>
                        @foreach($order->packagingConsumptions as $pc)
                        <tr>
                            <td>{{ $pc->item->name ?? '—' }}</td>
                            <td><a href="{{ route('stock.batches.show', $pc->stock_batch_id) }}">{{ $pc->stockBatch->batch_no ?? '' }}</a></td>
                            <td class="text-right">{{ number_format((float)$pc->qty_used, 3) }} {{ $pc->uom->code ?? '' }}</td>
                            <td class="text-right">Rs. {{ number_format((float)$pc->unit_cost, 4) }}</td>
                            <td class="text-right">Rs. {{ number_format((float)$pc->total_cost, 2) }}</td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
        @endif

        <div class="card shadow-sm border-0 mb-3">
            <div class="card-header py-2 bg-transparent border-bottom"><h6 class="mb-0 font-weight-bold">Recent Activity</h6></div>
            <div class="card-body p-0">
                <table class="table table-sm mb-0" style="font-size:.85rem;">
                    <tbody>
                        @forelse($activities as $a)
                        <tr>
                            <td style="width:150px" class="text-muted">{{ $a->created_at->format('Y-m-d H:i') }}</td>
                            <td>{{ $a->description }}</td>
                            <td class="text-muted text-right">{{ $a->causer->name ?? 'System' }}</td>
                        </tr>
                        @empty
                        <tr><td class="text-center text-muted py-3">No activity recorded.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="col-lg-4">
        <div class="card shadow-sm border-0 mb-3">
            <div class="card-header py-2 bg-transparent border-bottom"><h6 class="mb-0 font-weight-bold">Finished Output</h6></div>
            <div class="card-body small">
                <div class="mb-1"><span class="text-muted">Product:</span> <strong>{{ $order->finishedItem->item_code ?? '' }} — {{ $order->finishedItem->name ?? '—' }}</strong></div>
                <div class="mb-1"><span class="text-muted">Qty Produced:</span> <strong>{{ number_format((float)$order->finished_qty_produced, 3) }} {{ $order->finishedUom->code ?? '' }}</strong></div>
                <div class="mb-1"><span class="text-muted">Target Location:</span> <strong>{{ $order->targetStorageLocation->name ?? '—' }}</strong></div>
                @if($order->order_reference)<div class="mb-1"><span class="text-muted">Order Ref:</span> <strong>{{ $order->order_reference }}</strong></div>@endif
                @if($order->customer)<div class="mb-1"><span class="text-muted">Customer:</span> <strong>{{ $order->customer->name }}</strong></div>@endif
                @if($order->finishedStockBatch)
                    <div class="mt-2"><span class="text-muted">Finished Batch:</span> <a href="{{ route('stock.batches.show', $order->finished_stock_batch_id) }}" class="badge badge-info">{{ $order->finishedStockBatch->batch_no }}</a></div>
                @endif
            </div>
        </div>

        <div class="card shadow-sm border-0 mb-3">
            <div class="card-header py-2 bg-transparent border-bottom"><h6 class="mb-0 font-weight-bold">Costing Breakdown</h6></div>
            <div class="card-body small">
                <div class="d-flex justify-content-between mb-1"><span>Raw Fruit Cost</span><span>Rs. {{ number_format((float)$order->raw_fruit_cost, 2) }}</span></div>
                <div class="d-flex justify-content-between mb-1"><span>Packaging Cost</span><span>Rs. {{ number_format((float)$order->packaging_cost, 2) }}</span></div>
                <div class="d-flex justify-content-between mb-1"><span>Labor Cost</span><span>Rs. {{ number_format((float)$order->labor_cost, 2) }}</span></div>
                <div class="d-flex justify-content-between mb-1"><span>Utility / Energy</span><span>Rs. {{ number_format((float)$order->utility_energy_cost, 2) }}</span></div>
                <div class="d-flex justify-content-between mb-1"><span>Other Overhead</span><span>Rs. {{ number_format((float)$order->other_overhead_cost, 2) }}</span></div>
                <hr class="my-2">
                <div class="d-flex justify-content-between font-weight-bold mb-1"><span>Total Production Cost</span><span>Rs. {{ number_format((float)$order->total_production_cost, 2) }}</span></div>
                <div class="d-flex justify-content-between mb-1"><span>Effective Flesh Cost / KG</span><span>Rs. {{ number_format((float)$order->effective_flesh_unit_cost, 4) }}</span></div>
                <div class="d-flex justify-content-between text-info font-weight-bold"><span>Finished Unit Cost</span><span>Rs. {{ number_format((float)$order->finished_unit_cost, 4) }}</span></div>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
$(document).on('click', '.btn-prd-action', function () {
    var b = $(this), action = b.data('action');
    Swal.fire({ title: b.data('title'), text: b.data('text'), icon: 'question', showCancelButton: true, confirmButtonColor: b.data('color'), confirmButtonText: 'Yes' }).then(function (r) {
        if (!r.isConfirmed) return;
        $.ajax({
            url: "{{ url('production-orders/' . $order->id) }}/" + action, type: 'POST',
            headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content'), 'Accept': 'application/json' },
            success: function () { location.reload(); },
            error: function (xhr) { Swal.fire({ icon: 'error', title: 'Not allowed', text: (xhr.responseJSON && xhr.responseJSON.message) || 'Request failed.' }); }
        });
    });
});
</script>
@endpush
