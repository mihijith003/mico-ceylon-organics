@extends('layouts.app')
@section('title', $grn->grn_number . ' — GRN')

@section('content')
<div class="page-header d-flex align-items-center justify-content-between">
    <div>
        <h1><i class="fas fa-truck-loading mr-2 text-info"></i>{{ $grn->grn_number }} {!! $grn->status_badge !!}</h1>
        <small class="text-muted">Created {{ $grn->created_at->format('Y-m-d H:i') }} by {{ $grn->receiver->name ?? '—' }}</small>
    </div>
    <div>
        @if($grn->isEditable())
            <a href="{{ route('grns.edit', $grn->id) }}" class="btn btn-info btn-sm mr-1"><i class="fas fa-edit mr-1"></i> Edit</a>
            @if($grn->canBeCompleted())
                <button class="btn btn-success btn-sm mr-1 btn-grn-action" data-method="POST" data-url="{{ route('grns.complete', $grn->id) }}" data-title="Complete {{ $grn->grn_number }}?" data-text="Stock batches will be created and the PO updated. This cannot be undone." data-color="#28a745"><i class="fas fa-check mr-1"></i> Complete GRN</button>
            @endif
            <button class="btn btn-danger btn-sm mr-1 btn-grn-action" data-method="DELETE" data-url="{{ route('grns.destroy', $grn->id) }}" data-redirect="{{ route('grns.index') }}" data-title="Delete {{ $grn->grn_number }}?" data-text="The draft GRN will be removed." data-color="#dc3545"><i class="fas fa-trash mr-1"></i> Delete</button>
        @endif
        <a href="{{ route('grns.index') }}" class="btn btn-outline-secondary btn-sm"><i class="fas fa-arrow-left mr-1"></i> Back</a>
    </div>
</div>

<div class="row">
    <div class="col-lg-8">
        <div class="card shadow-sm border-0 mb-3">
            <div class="card-header py-2 bg-transparent border-bottom"><h6 class="mb-0 font-weight-bold">Receipt Details</h6></div>
            <div class="card-body">
                <div class="row small">
                    <div class="col-md-4 mb-3"><span class="text-muted d-block">Received Date</span><strong>{{ $grn->received_date->format('Y-m-d') }}</strong></div>
                    <div class="col-md-4 mb-3"><span class="text-muted d-block">Purchase Order</span><a href="{{ route('purchase-orders.show', $grn->purchase_order_id) }}"><strong>{{ $grn->purchaseOrder->po_number }}</strong></a></div>
                    <div class="col-md-4 mb-3"><span class="text-muted d-block">Storage Location</span><strong>{{ $grn->storageLocation->name ?? '—' }}</strong></div>
                    <div class="col-md-12"><span class="text-muted d-block">Notes</span>{!! nl2br(e($grn->notes ?: '—')) !!}</div>
                </div>
            </div>
        </div>

        <div class="card shadow-sm border-0 mb-3">
            <div class="card-header py-2 bg-transparent border-bottom"><h6 class="mb-0 font-weight-bold">Items ({{ $grn->items->count() }})</h6></div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-sm table-hover mb-0" style="font-size:.85rem;">
                        <thead class="thead-light">
                            <tr>
                                <th>Item</th><th>UOM</th>
                                <th class="text-right">Received</th><th class="text-right">Rejected</th><th class="text-right">Accepted</th>
                                <th class="text-right">Unit Cost</th><th>Expiry</th><th>Batch No</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($grn->items as $line)
                            <tr>
                                <td><span class="badge badge-light border">{{ $line->item->item_code ?? '' }}</span> {{ $line->item->name ?? '—' }}</td>
                                <td>{{ $line->uom->code ?? '—' }}</td>
                                <td class="text-right">{{ number_format($line->qty_received, 3) }}</td>
                                <td class="text-right">{{ number_format($line->qty_rejected, 3) }}</td>
                                <td class="text-right">{{ number_format($line->qty_accepted, 3) }}</td>
                                <td class="text-right">{{ number_format($line->unit_cost, 4) }}</td>
                                <td>{{ $line->expiry_date?->format('Y-m-d') ?? '—' }}</td>
                                <td>@if($line->stockBatch)<span class="badge badge-info">{{ $line->stockBatch->batch_no }}</span>@else — @endif</td>
                            </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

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
            <div class="card-header py-2 bg-transparent border-bottom"><h6 class="mb-0 font-weight-bold">Supplier</h6></div>
            <div class="card-body small">
                <strong>{{ $grn->purchaseOrder->supplier->name ?? '—' }}</strong>
                <div class="text-muted">{{ $grn->purchaseOrder->supplier->supplier_code ?? '' }}</div>
                <div class="mt-2"><span class="text-muted">PO status:</span> {!! $grn->purchaseOrder->status_badge !!}</div>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
$(document).on('click', '.btn-grn-action', function () {
    var b = $(this);
    Swal.fire({ title: b.data('title'), text: b.data('text'), icon: 'question', showCancelButton: true, confirmButtonColor: b.data('color'), confirmButtonText: 'Yes' }).then(function (r) {
        if (!r.isConfirmed) return;
        $.ajax({
            url: b.data('url'), type: 'POST', data: { _method: b.data('method') },
            headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content'), 'Accept': 'application/json' },
            success: function () { location.href = b.data('redirect') || location.href; },
            error: function (xhr) {
                Swal.fire({ icon: 'error', title: 'Not allowed', text: (xhr.responseJSON && xhr.responseJSON.message) || 'Request failed.' });
            }
        });
    });
});
</script>
@endpush