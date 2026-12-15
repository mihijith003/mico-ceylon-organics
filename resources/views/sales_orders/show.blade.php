@extends('layouts.app')
@section('title', $order->so_number . ' — Sales Order')

@section('content')
@include('layouts.production_navbar')

<div class="page-header d-flex align-items-center justify-content-between">
    <div>
        <h1><i class="fas fa-file-signature mr-2 text-info"></i>{{ $order->so_number }} {!! $order->status_badge !!}</h1>
        <small class="text-muted">Entered {{ $order->created_at->format('Y-m-d H:i') }} by {{ $order->creator->name ?? '—' }} ({{ $order->source === 'customer_portal' ? 'customer portal' : 'admin' }})</small>
    </div>
    <div>
        @if($order->isEditable())
            <a href="{{ route('sales-orders.edit', $order->id) }}" class="btn btn-info btn-sm mr-1"><i class="fas fa-edit mr-1"></i> Edit</a>
            <button class="btn btn-success btn-sm mr-1 btn-so-action" data-action="submit" data-title="Submit {{ $order->so_number }}?" data-text="It can no longer be edited." data-color="#28a745"><i class="fas fa-paper-plane mr-1"></i> Submit</button>
        @endif
        @if($order->status === 'submitted')
            <button class="btn btn-success btn-sm mr-1 btn-so-action" data-action="approve" data-title="Approve {{ $order->so_number }}?" data-text="Production orders can then be created." data-color="#28a745"><i class="fas fa-check mr-1"></i> Approve</button>
            <button class="btn btn-warning btn-sm mr-1" id="btnReject"><i class="fas fa-ban mr-1"></i> Reject</button>
        @endif
        @if(in_array($order->status, ['draft', 'submitted', 'approved']))
            <button class="btn btn-danger btn-sm mr-1 btn-so-action" data-action="cancel" data-title="Cancel {{ $order->so_number }}?" data-text="This cannot be undone." data-color="#dc3545"><i class="fas fa-times mr-1"></i> Cancel</button>
        @endif
        <a href="{{ route('sales-orders.index') }}" class="btn btn-outline-secondary btn-sm"><i class="fas fa-arrow-left mr-1"></i> Back</a>
    </div>
</div>

@if($order->status === 'rejected')
    <div class="alert alert-danger small"><strong>Rejected:</strong> {{ $order->rejected_reason }}</div>
@endif

<div class="row">
    <div class="col-lg-8">
        <div class="card shadow-sm border-0 mb-3">
            <div class="card-header py-2 bg-transparent border-bottom"><h6 class="mb-0 font-weight-bold">Progress</h6></div>
            <div class="card-body">
                <div class="d-flex justify-content-between small mb-1">
                    <span>{{ number_format($progress['produced'], 3) }} kg produced of {{ number_format($progress['ordered'], 3) }} kg ordered</span>
                    <strong>{{ $progress['percent'] }}%</strong>
                </div>
                <div class="progress" style="height:18px"><div class="progress-bar bg-success" style="width:{{ $progress['percent'] }}%"></div></div>
            </div>
        </div>

        <div class="card shadow-sm border-0 mb-3">
            <div class="card-header py-2 bg-transparent border-bottom"><h6 class="mb-0 font-weight-bold">Products ({{ $order->items->count() }})</h6></div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-sm table-hover mb-0" style="font-size:.85rem;">
                        <thead class="thead-light">
                            <tr><th>Product</th><th class="text-right">Ordered</th><th class="text-right">Produced</th><th class="text-right">Remaining</th><th style="width:160px">Progress</th><th class="text-right">Unit Price</th><th>Remarks</th><th>Production</th></tr>
                        </thead>
                        <tbody>
                            @foreach($order->items as $line)
                                @php
                                    $ordered = (float) $line->qty_ordered; $produced = (float) $line->qty_produced;
                                    $pct = $ordered > 0 ? (int) min(100, floor($produced / $ordered * 100)) : 0;
                                @endphp
                                <tr>
                                    <td><span class="badge badge-light border">{{ $line->item->item_code ?? '' }}</span> {{ $line->item->name ?? '—' }}</td>
                                    <td class="text-right">{{ number_format($ordered, 3) }} {{ $line->uom->code ?? '' }}</td>
                                    <td class="text-right">{{ number_format($produced, 3) }}</td>
                                    <td class="text-right">{{ number_format(max(0, $ordered - $produced), 3) }}</td>
                                    <td><div class="progress" style="height:12px"><div class="progress-bar bg-success" style="width:{{ $pct }}%"></div></div></td>
                                    <td class="text-right">{{ $line->unit_price === null ? '—' : 'Rs. ' . number_format($line->unit_price, 2) }}</td>
                                    <td>{{ $line->remarks }}</td>
                                    <td>
                                        @php $prd = $line->productionOrders->firstWhere(fn ($p) => $p->status !== 'cancelled'); @endphp
                                        @if($prd)
                                            <a href="{{ route('production.orders.show', $prd->id) }}" class="font-weight-bold">{{ $prd->prd_number }}</a> {!! $prd->status_badge !!}
                                        @elseif(in_array($order->status, ['approved', 'in_production']) && $line->item?->isProducible())
                                            <button class="btn btn-outline-primary btn-sm py-0 btn-make-prd" data-line="{{ $line->id }}" data-name="{{ $line->item->name }}" data-qty="{{ number_format($ordered, 3) }}"><i class="fas fa-industry mr-1"></i> Create PRD</button>
                                        @else
                                            <span class="text-muted">—</span>
                                        @endif
                                    </td>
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
            <div class="card-header py-2 bg-transparent border-bottom"><h6 class="mb-0 font-weight-bold">Customer</h6></div>
            <div class="card-body small">
                <strong>{{ $order->customer->name ?? '—' }}</strong>
                <div class="text-muted">{{ $order->customer->customer_code ?? '' }}</div>
                @if($order->customer?->contact_person)<div><i class="fas fa-user mr-1 text-muted"></i>{{ $order->customer->contact_person }}</div>@endif
                @if($order->customer?->phone || $order->customer?->mobile)<div><i class="fas fa-phone mr-1 text-muted"></i>{{ $order->customer->phone ?? $order->customer->mobile }}</div>@endif
            </div>
        </div>
        <div class="card shadow-sm border-0 mb-3">
            <div class="card-header py-2 bg-transparent border-bottom"><h6 class="mb-0 font-weight-bold">Order Details</h6></div>
            <div class="card-body small">
                <div class="mb-2"><span class="text-muted d-block">Order Date</span>{{ $order->order_date->format('Y-m-d') }}</div>
                <div class="mb-2"><span class="text-muted d-block">Required Date</span>{{ $order->required_date?->format('Y-m-d') ?? '—' }}</div>
                @if($order->submitted_at)<div class="mb-2"><span class="text-muted d-block">Submitted</span>{{ $order->submitted_at->format('Y-m-d H:i') }}</div>@endif
                @if($order->approved_at)<div class="mb-2"><span class="text-muted d-block">Approved</span>{{ $order->approved_at->format('Y-m-d H:i') }} by {{ $order->approver->name ?? '—' }}</div>@endif
                <div><span class="text-muted d-block">Notes</span>{!! nl2br(e($order->notes ?: '—')) !!}</div>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
$(function () {
    var csrf = $('meta[name="csrf-token"]').attr('content'), base = @json(url('sales-orders/' . $order->id));

    function send(action, data) {
        $.ajax({
            url: base + '/' + action, type: 'POST', data: data || {}, headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json' },
            success: function (res) {
                Swal.fire({ icon: 'success', title: 'Done', text: res.message, timer: 1200, showConfirmButton: false });
                setTimeout(function () { location.reload(); }, 1300);
            },
            error: function (xhr) {
                var errors = xhr.responseJSON && xhr.responseJSON.errors;
                Swal.fire({ icon: 'error', title: 'Not allowed', text: errors ? Object.values(errors)[0][0] : ((xhr.responseJSON && xhr.responseJSON.message) || 'Request failed.') });
            }
        });
    }

    $('.btn-so-action').on('click', function () {
        var b = $(this);
        Swal.fire({ title: b.data('title'), text: b.data('text'), icon: 'question', showCancelButton: true, confirmButtonColor: b.data('color'), confirmButtonText: 'Yes' })
            .then(function (r) { if (r.isConfirmed) send(b.data('action')); });
    });

    $('.btn-make-prd').on('click', function () {
        var b = $(this), line = b.data('line');
        Swal.fire({
            title: 'Create production order', icon: 'question', showCancelButton: true, confirmButtonText: 'Create',
            html: '<p class="small text-left mb-1">' + $('<div>').text(b.data('name')).html() + ' &times; ' + b.data('qty') + ' kg. The yield ratio is taken from the product.</p>' +
                  '<label class="small d-block text-left mb-0">Target date (optional)</label><input id="prdDate" type="date" class="swal2-input mt-1" min="{{ today()->format('Y-m-d') }}">',
            preConfirm: function () { return { sales_order_item_id: line, target_date: document.getElementById('prdDate').value }; }
        }).then(function (r) {
            if (!r.isConfirmed) return;
            $.ajax({
                url: @json(route('production.orders.store')), type: 'POST', data: r.value, headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json' },
                success: function (res) { window.location = res.url; },
                error: function (xhr) {
                    var errors = xhr.responseJSON && xhr.responseJSON.errors;
                    Swal.fire({ icon: 'error', title: 'Not created', text: errors ? Object.values(errors)[0][0] : ((xhr.responseJSON && xhr.responseJSON.message) || 'Request failed.') });
                }
            });
        });
    });

    $('#btnReject').on('click', function () {
        Swal.fire({
            title: 'Reject {{ $order->so_number }}?', input: 'textarea', inputLabel: 'Reason (shown to the customer)',
            inputAttributes: { maxlength: 1000 }, showCancelButton: true, confirmButtonColor: '#dc3545', confirmButtonText: 'Reject',
            inputValidator: function (v) { if (!v || v.trim().length < 3) return 'Please give a reason.'; }
        }).then(function (r) { if (r.isConfirmed) send('reject', { reason: r.value }); });
    });
});
</script>
@endpush
