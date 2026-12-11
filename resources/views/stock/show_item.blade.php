@extends('layouts.app')
@section('title', $item->item_code . ' — Item Stock')

@section('content')
@include('layouts.stock_navbar')

<div class="page-header d-flex align-items-center justify-content-between">
    <div>
        <h1><i class="fas fa-boxes mr-2 text-info"></i>{{ $item->name }}</h1>
        <small class="text-muted">{{ $item->item_code }} | {{ $item->category->name ?? 'Uncategorized' }} | UOM: {{ $item->uom->code ?? '—' }}</small>
    </div>
    <a href="{{ route('stock.index') }}" class="btn btn-outline-secondary btn-sm"><i class="fas fa-arrow-left mr-1"></i> Back to Stock</a>
</div>

<div class="row mb-3">
    <div class="col-md-4 mb-2"><x-stat-card title="Total Qty On Hand" :value="number_format($totalQty, 3) . ' ' . ($item->uom->code ?? '')" icon="fas fa-cubes" color="info" /></div>
    <div class="col-md-4 mb-2"><x-stat-card title="Stock Valuation (Rs.)" :value="number_format($totalVal, 2)" icon="fas fa-coins" color="success" /></div>
    <div class="col-md-4 mb-2"><x-stat-card title="Active Batches" :value="$batches->count()" icon="fas fa-layer-group" color="primary" /></div>
</div>

<div class="row">
    <div class="col-lg-4 mb-3">
        <div class="card shadow-sm border-0 h-100">
            <div class="card-header py-2 bg-transparent border-bottom"><h6 class="mb-0 font-weight-bold">Stock by Location</h6></div>
            <div class="card-body p-0">
                <table class="table table-sm mb-0" style="font-size:.85rem;">
                    <thead class="thead-light"><tr><th>Location</th><th class="text-right">Qty</th><th class="text-right">Value (Rs.)</th></tr></thead>
                    <tbody>
                        @forelse($byLocation as $loc)
                        <tr>
                            <td>{{ $loc->name }}</td>
                            <td class="text-right font-weight-bold">{{ number_format((float)$loc->qty_on_hand, 3) }}</td>
                            <td class="text-right">{{ number_format((float)$loc->valuation, 2) }}</td>
                        </tr>
                        @empty
                        <tr><td colspan="3" class="text-center text-muted py-3">No active stock.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="col-lg-8 mb-3">
        <div class="card shadow-sm border-0 h-100">
            <div class="card-header py-2 bg-transparent border-bottom"><h6 class="mb-0 font-weight-bold">Active Batches ({{ $batches->count() }})</h6></div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-sm table-hover mb-0" style="font-size:.85rem;">
                        <thead class="thead-light">
                            <tr>
                                <th>Batch No</th><th>Location</th><th>GRN</th>
                                <th class="text-right">Qty On Hand</th><th class="text-right">Unit Cost</th>
                                <th>Expiry</th><th class="text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($batches as $b)
                            <tr>
                                <td><a href="{{ route('stock.batches.show', $b->id) }}" class="badge badge-info">{{ $b->batch_no }}</a></td>
                                <td>{{ $b->storageLocation->name ?? '—' }}</td>
                                <td>@if($b->grn)<a href="{{ route('grns.show', $b->grn_id) }}">{{ $b->grn->grn_number }}</a>@else — @endif</td>
                                <td class="text-right font-weight-bold">{{ number_format((float)$b->qty_on_hand, 3) }}</td>
                                <td class="text-right">{{ number_format((float)$b->unit_cost, 4) }}</td>
                                <td>{{ $b->expiry_date?->format('Y-m-d') ?? '—' }}</td>
                                <td class="text-right">
                                    <div class="btn-group btn-group-sm">
                                        <button type="button" class="btn btn-outline-warning btn-sm btn-open-adjust" data-id="{{ $b->id }}" data-batch="{{ $b->batch_no }}" data-qty="{{ $b->qty_on_hand }}" title="Adjust"><i class="fas fa-sliders-h"></i></button>
                                        <button type="button" class="btn btn-outline-primary btn-sm btn-open-transfer" data-id="{{ $b->id }}" data-batch="{{ $b->batch_no }}" data-qty="{{ $b->qty_on_hand }}" data-loc-id="{{ $b->storage_location_id }}" data-loc-name="{{ $b->storageLocation->name ?? '' }}" title="Transfer"><i class="fas fa-exchange-alt"></i></button>
                                    </div>
                                </td>
                            </tr>
                            @empty
                            <tr><td colspan="7" class="text-center text-muted py-3">No active batches for this item.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="card shadow-sm border-0 mb-3">
    <div class="card-header py-2 bg-transparent border-bottom"><h6 class="mb-0 font-weight-bold">Recent Stock Movements</h6></div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-sm table-hover mb-0" style="font-size:.85rem;">
                <thead class="thead-light">
                    <tr><th>Date</th><th>Type</th><th>Batch</th><th>Location</th><th class="text-right">In</th><th class="text-right">Out</th><th class="text-right">Balance</th><th>Notes</th><th>By</th></tr>
                </thead>
                <tbody>
                    @forelse($transactions as $t)
                    <tr>
                        <td class="text-muted">{{ $t->created_at->format('Y-m-d H:i') }}</td>
                        <td><span class="badge badge-light border">{{ $t->transaction_type }}</span></td>
                        <td>{{ $t->stockBatch->batch_no ?? '—' }}</td>
                        <td>{{ $t->storageLocation->name ?? '—' }}</td>
                        <td class="text-right text-success">{{ (float)$t->qty_in > 0 ? '+' . number_format((float)$t->qty_in, 3) : '—' }}</td>
                        <td class="text-right text-danger">{{ (float)$t->qty_out > 0 ? '-' . number_format((float)$t->qty_out, 3) : '—' }}</td>
                        <td class="text-right font-weight-bold">{{ number_format((float)$t->balance_qty_after, 3) }}</td>
                        <td>{{ $t->notes ?? '—' }}</td>
                        <td class="text-muted">{{ $t->creator->name ?? '—' }}</td>
                    </tr>
                    @empty
                    <tr><td colspan="9" class="text-center text-muted py-3">No stock movements recorded yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>

@include('stock._modals', ['locations' => $locations])
@endsection
