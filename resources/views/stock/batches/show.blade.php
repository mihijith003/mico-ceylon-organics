@extends('layouts.app')
@section('title', $batch->batch_no . ' — Stock Batch')

@section('content')
@include('layouts.stock_navbar')

<div class="page-header d-flex align-items-center justify-content-between">
    <div>
        <h1><i class="fas fa-layer-group mr-2 text-info"></i>{{ $batch->batch_no }}
            <span class="badge badge-{{ $batch->status === 'active' ? 'success' : 'secondary' }}">{{ ucfirst($batch->status) }}</span>
        </h1>
        <small class="text-muted">{{ $batch->item->item_code ?? '' }} — {{ $batch->item->name ?? '' }}</small>
    </div>
    <div>
        <button type="button" class="btn btn-warning btn-sm mr-1 btn-open-adjust" data-id="{{ $batch->id }}" data-batch="{{ $batch->batch_no }}" data-qty="{{ $batch->qty_on_hand }}">
            <i class="fas fa-sliders-h mr-1"></i> Adjust Stock
        </button>
        @if((float) $batch->qty_on_hand > 0)
            <button type="button" class="btn btn-info btn-sm mr-1 btn-open-transfer" data-id="{{ $batch->id }}" data-batch="{{ $batch->batch_no }}" data-qty="{{ $batch->qty_on_hand }}" data-loc-id="{{ $batch->storage_location_id }}" data-loc-name="{{ $batch->storageLocation->name ?? '' }}">
                <i class="fas fa-exchange-alt mr-1"></i> Transfer Location
            </button>
        @endif
        <a href="{{ route('stock.batches.index') }}" class="btn btn-outline-secondary btn-sm"><i class="fas fa-arrow-left mr-1"></i> Back</a>
    </div>
</div>

<div class="row mb-3">
    <div class="col-md-3 mb-2"><x-stat-card title="Qty On Hand" :value="number_format((float)$batch->qty_on_hand, 3) . ' ' . ($batch->uom->code ?? '')" icon="fas fa-cubes" color="info" /></div>
    <div class="col-md-3 mb-2"><x-stat-card title="Unit Cost (Rs.)" :value="number_format((float)$batch->unit_cost, 4)" icon="fas fa-tag" color="primary" /></div>
    <div class="col-md-3 mb-2"><x-stat-card title="Storage Location" :value="$batch->storageLocation->name ?? '—'" icon="fas fa-warehouse" color="secondary" /></div>
    <div class="col-md-3 mb-2"><x-stat-card title="Expiry Date" :value="$batch->expiry_date?->format('Y-m-d') ?? 'No Expiry'" icon="fas fa-calendar-alt" color="warning" /></div>
</div>

<div class="card shadow-sm border-0 mb-3">
    <div class="card-header py-2 bg-transparent border-bottom d-flex justify-content-between align-items-center">
        <h6 class="mb-0 font-weight-bold">Batch Provenance</h6>
        @if($batch->grn)
            <a href="{{ route('grns.show', $batch->grn_id) }}" class="small font-weight-bold">Source GRN: {{ $batch->grn->grn_number }}</a>
        @endif
    </div>
    <div class="card-body small">
        <div class="row">
            <div class="col-md-4"><span class="text-muted">Item:</span> <a href="{{ route('stock.item.show', $batch->item_id) }}"><strong>{{ $batch->item->item_code ?? '' }} — {{ $batch->item->name ?? '' }}</strong></a></div>
            <div class="col-md-4"><span class="text-muted">Location:</span> <strong>{{ $batch->storageLocation->name ?? '—' }}</strong></div>
            <div class="col-md-4"><span class="text-muted">Created:</span> <strong>{{ $batch->created_at->format('Y-m-d H:i') }}</strong></div>
        </div>
    </div>
</div>

<div class="card shadow-sm border-0 mb-3">
    <div class="card-header py-2 bg-transparent border-bottom"><h6 class="mb-0 font-weight-bold">Batch Transaction Ledger ({{ $transactions->count() }})</h6></div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-sm table-hover mb-0" style="font-size:.85rem;">
                <thead class="thead-light">
                    <tr><th>Date</th><th>Type</th><th>Reference</th><th>Location</th><th class="text-right">In</th><th class="text-right">Out</th><th class="text-right">Balance After</th><th>Notes</th><th>By</th></tr>
                </thead>
                <tbody>
                    @forelse($transactions as $t)
                    <tr>
                        <td class="text-muted">{{ $t->created_at->format('Y-m-d H:i') }}</td>
                        <td><span class="badge badge-light border">{{ $t->transaction_type }}</span></td>
                        <td>{{ $t->reference_number ?? '—' }}</td>
                        <td>{{ $t->storageLocation->name ?? '—' }}</td>
                        <td class="text-right text-success">{{ (float)$t->qty_in > 0 ? '+' . number_format((float)$t->qty_in, 3) : '—' }}</td>
                        <td class="text-right text-danger">{{ (float)$t->qty_out > 0 ? '-' . number_format((float)$t->qty_out, 3) : '—' }}</td>
                        <td class="text-right font-weight-bold">{{ number_format((float)$t->balance_qty_after, 3) }}</td>
                        <td>{{ $t->notes ?? '—' }}</td>
                        <td class="text-muted">{{ $t->creator->name ?? '—' }}</td>
                    </tr>
                    @empty
                    <tr><td colspan="9" class="text-center text-muted py-3">No transactions recorded.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>

@include('stock._modals', ['locations' => $locations])
@endsection
