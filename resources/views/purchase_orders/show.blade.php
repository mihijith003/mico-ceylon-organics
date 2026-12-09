@extends('layouts.app')
@section('title', $po->po_number . ' — Purchase Order')

@section('content')
<div class="page-header d-flex align-items-center justify-content-between">
    <div>
        <h1><i class="fas fa-file-invoice-dollar mr-2 text-info"></i>{{ $po->po_number }} {!! $po->status_badge !!}</h1>
        <small class="text-muted">Created {{ $po->created_at->format('Y-m-d H:i') }} by {{ $po->creator->name ?? '—' }}</small>
    </div>
    <div>
        @if(in_array($po->status, ['issued', 'partially_received']))
            <a href="{{ route('grns.create', ['po_id' => $po->id]) }}" class="btn btn-sm mr-1 text-white" style="background:#1AC6D9;"><i class="fas fa-truck-loading mr-1"></i> Receive Goods (Create GRN)</a>
        @endif
        @if($po->isEditable())
            <a href="{{ route('purchase-orders.edit', $po->id) }}" class="btn btn-info btn-sm mr-1"><i class="fas fa-edit mr-1"></i> Edit</a>
        @endif
        @if($po->canBeIssued())
            <button class="btn btn-success btn-sm mr-1 btn-po-action" data-action="issue" data-title="Issue {{ $po->po_number }}?" data-text="It will be locked from editing." data-color="#28a745"><i class="fas fa-paper-plane mr-1"></i> Issue PO</button>
        @endif
        @if(in_array($po->status, ['draft', 'issued']))
            <button class="btn btn-danger btn-sm mr-1 btn-po-action" data-action="cancel" data-title="Cancel {{ $po->po_number }}?" data-text="This cannot be undone." data-color="#dc3545"><i class="fas fa-times mr-1"></i> Cancel PO</button>
        @endif
        <a href="{{ route('purchase-orders.index') }}" class="btn btn-outline-secondary btn-sm"><i class="fas fa-arrow-left mr-1"></i> Back</a>
    </div>
</div>

<div class="row">
    <div class="col-lg-8">
        <div class="card shadow-sm border-0 mb-3">
            <div class="card-header py-2 bg-transparent border-bottom"><h6 class="mb-0 font-weight-bold">Order Details</h6></div>
            <div class="card-body">
                <div class="row small">
                    <div class="col-md-4 mb-3"><span class="text-muted d-block">Order Date</span><strong>{{ $po->order_date->format('Y-m-d') }}</strong></div>
                    <div class="col-md-4 mb-3"><span class="text-muted d-block">Expected Delivery</span><strong>{{ $po->expected_delivery_date?->format('Y-m-d') ?? '—' }}</strong></div>
                    <div class="col-md-4 mb-3"><span class="text-muted d-block">Status</span>{!! $po->status_badge !!}</div>
                    <div class="col-md-12 mb-3"><span class="text-muted d-block">Terms &amp; Conditions</span>{!! nl2br(e($po->terms_conditions ?: '—')) !!}</div>
                    <div class="col-md-12"><span class="text-muted d-block">Notes</span>{!! nl2br(e($po->notes ?: '—')) !!}</div>
                </div>
            </div>
        </div>

        <div class="card shadow-sm border-0 mb-3">
            <div class="card-header py-2 bg-transparent border-bottom"><h6 class="mb-0 font-weight-bold">Line Items ({{ $po->items->count() }})</h6></div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-sm table-hover mb-0" style="font-size:.85rem;">
                        <thead class="thead-light">
                            <tr>
                                <th>Item</th><th>UOM</th>
                                <th class="text-right">Qty Ordered</th><th class="text-right">Qty Received</th><th class="text-right">Remaining</th>
                                <th class="text-right">Unit Price</th><th class="text-right">Tax %</th><th class="text-right">Line Total</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($po->items as $line)
                            <tr>
                                <td><span class="badge badge-light border">{{ $line->item->item_code ?? '' }}</span> {{ $line->item->name ?? '—' }}</td>
                                <td>{{ $line->uom->code ?? '—' }}</td>
                                <td class="text-right">{{ number_format($line->qty_ordered, 3) }}</td>
                                <td class="text-right">{{ number_format($line->qty_received, 3) }}</td>
                                <td class="text-right">{{ number_format($line->remaining_qty, 3) }}</td>
                                <td class="text-right">{{ number_format($line->unit_price, 4) }}</td>
                                <td class="text-right">{{ number_format($line->tax_rate, 2) }}</td>
                                <td class="text-right">{{ number_format($line->line_total, 2) }}</td>
                            </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        @if($po->grns->count())
        <div class="card shadow-sm border-0 mb-3">
            <div class="card-header py-2 bg-transparent border-bottom"><h6 class="mb-0 font-weight-bold">Goods Received Notes ({{ $po->grns->count() }})</h6></div>
            <div class="card-body p-0">
                <table class="table table-sm table-hover mb-0" style="font-size:.85rem;">
                    <tbody>
                        @foreach($po->grns->sortByDesc('id') as $g)
                        <tr>
                            <td><a href="{{ route('grns.show', $g->id) }}" class="font-weight-bold">{{ $g->grn_number }}</a></td>
                            <td>{{ $g->received_date->format('Y-m-d') }}</td>
                            <td class="text-right">{!! $g->status_badge !!}</td>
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
            <div class="card-header py-2 bg-transparent border-bottom"><h6 class="mb-0 font-weight-bold">Supplier</h6></div>
            <div class="card-body small">
                <strong>{{ $po->supplier->name ?? '—' }}</strong>
                <div class="text-muted">{{ $po->supplier->supplier_code ?? '' }}</div>
                @if($po->supplier?->contact_person)<div><i class="fas fa-user mr-1 text-muted"></i>{{ $po->supplier->contact_person }}</div>@endif
                @if($po->supplier?->email)<div><i class="fas fa-envelope mr-1 text-muted"></i>{{ $po->supplier->email }}</div>@endif
                @if($po->supplier?->phone || $po->supplier?->mobile)<div><i class="fas fa-phone mr-1 text-muted"></i>{{ $po->supplier->phone ?? $po->supplier->mobile }}</div>@endif
                @if($po->supplier?->address)<div><i class="fas fa-map-marker-alt mr-1 text-muted"></i>{{ $po->supplier->address }}{{ $po->supplier->city ? ', ' . $po->supplier->city : '' }}</div>@endif
                @if($po->supplier?->payment_terms)<div class="mt-1"><span class="text-muted">Payment terms:</span> {{ $po->supplier->payment_terms }}</div>@endif
            </div>
        </div>

        <div class="card shadow-sm border-0 mb-3">
            <div class="card-header py-2 bg-transparent border-bottom"><h6 class="mb-0 font-weight-bold">Totals</h6></div>
            <div class="card-body small">
                <div class="d-flex justify-content-between mb-1"><span>Subtotal</span><span>Rs. {{ number_format($po->subtotal, 2) }}</span></div>
                <div class="d-flex justify-content-between mb-1"><span>Tax</span><span>Rs. {{ number_format($po->tax_amount, 2) }}</span></div>
                <div class="d-flex justify-content-between mb-1"><span>Discount</span><span>- Rs. {{ number_format($po->discount_amount, 2) }}</span></div>
                <hr class="my-2">
                <div class="d-flex justify-content-between font-weight-bold"><span>Grand Total</span><span>Rs. {{ number_format($po->grand_total, 2) }}</span></div>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
$(document).on('click', '.btn-po-action', function () {
    var b = $(this), action = b.data('action');
    Swal.fire({ title: b.data('title'), text: b.data('text'), icon: 'question', showCancelButton: true, confirmButtonColor: b.data('color'), confirmButtonText: 'Yes' }).then(function (r) {
        if (!r.isConfirmed) return;
        $.ajax({
            url: "{{ url('purchase-orders/' . $po->id) }}/" + action, type: 'POST',
            headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content'), 'Accept': 'application/json' },
            success: function () { location.reload(); },
            error: function (xhr) {
                Swal.fire({ icon: 'error', title: 'Not allowed', text: (xhr.responseJSON && xhr.responseJSON.message) || 'Request failed.' });
            }
        });
    });
});
</script>
@endpush