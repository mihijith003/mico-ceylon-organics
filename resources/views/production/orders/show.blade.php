@extends('layouts.app')
@section('title', $order->prd_number . ' — Production Order')

@section('content')
@include('layouts.production_navbar')

@php
    $target = (float) $order->qty_target;
    $done   = (float) $order->qty_completed;
    $pct    = $target > 0 ? (int) min(100, floor($done / $target * 100)) : 0;
    $open   = $order->batches->whereIn('status', ['planned', 'raw_issuing', 'raw_issued', 'cutting', 'drying'])->count();
    $rawShort = max(0, (float) $order->raw_qty_required - $issued - $rawAvailable);
@endphp

<div class="page-header d-flex align-items-center justify-content-between">
    <div>
        <h1><i class="fas fa-industry mr-2 text-warning"></i>{{ $order->prd_number }} {!! $order->status_badge !!}</h1>
        <small class="text-muted">
            For <a href="{{ route('sales-orders.show', $order->sales_order_id) }}">{{ $order->salesOrder->so_number }}</a> · {{ $order->salesOrder->customer->name ?? '—' }}
            @if($order->target_date) · target {{ $order->target_date->format('Y-m-d') }} @endif
        </small>
    </div>
    <div>
        @if(in_array($order->status, ['planned', 'in_progress']))
            <button class="btn btn-info btn-sm mr-1" id="btnAddBatch"><i class="fas fa-plus mr-1"></i> Add Batch</button>
        @endif
        @if($order->status === 'in_progress' && $open === 0)
            <button class="btn btn-success btn-sm mr-1" id="btnClose"><i class="fas fa-flag-checkered mr-1"></i> Close Short</button>
        @endif
        @if(in_array($order->status, ['planned', 'in_progress']))
            <button class="btn btn-danger btn-sm mr-1" id="btnCancel"><i class="fas fa-times mr-1"></i> Cancel</button>
        @endif
        <a href="{{ route('production.orders.index') }}" class="btn btn-outline-secondary btn-sm"><i class="fas fa-arrow-left mr-1"></i> Back</a>
    </div>
</div>

@if($order->status === 'cancelled')<div class="alert alert-dark small"><strong>Cancelled:</strong> {{ $order->cancel_reason }}</div>@endif
@if($order->close_reason)<div class="alert alert-info small"><strong>Closed short:</strong> {{ $order->close_reason }}</div>@endif

<div class="row mb-3">
    <div class="col-6 col-lg-3 mb-2"><x-stat-card title="Target (kg)" :value="number_format($target, 3)" icon="fas fa-bullseye" color="primary" /></div>
    <div class="col-6 col-lg-3 mb-2"><x-stat-card title="Completed (kg)" :value="number_format($done, 3)" icon="fas fa-check" color="success" /></div>
    <div class="col-6 col-lg-3 mb-2"><x-stat-card title="Still to plan (kg)" :value="number_format($remaining, 3)" icon="fas fa-hourglass-half" color="warning" /></div>
    <div class="col-6 col-lg-3 mb-2"><x-stat-card title="Raw required (kg)" :value="number_format((float) $order->raw_qty_required, 3)" icon="fas fa-apple-alt" color="info" /></div>
</div>

<div class="row">
    <div class="col-lg-8">
        <div class="card shadow-sm border-0 mb-3">
            <div class="card-header py-2 bg-transparent border-bottom"><h6 class="mb-0 font-weight-bold">Progress</h6></div>
            <div class="card-body">
                <div class="d-flex justify-content-between small mb-1">
                    <span>{{ number_format($done, 3) }} kg of {{ number_format($target, 3) }} kg finished</span><strong>{{ $pct }}%</strong>
                </div>
                <div class="progress" style="height:18px"><div class="progress-bar bg-success" style="width:{{ $pct }}%"></div></div>
            </div>
        </div>

        <div class="card shadow-sm border-0 mb-3">
            <div class="card-header py-2 bg-transparent border-bottom"><h6 class="mb-0 font-weight-bold">Batches ({{ $order->batches->count() }})</h6></div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-sm table-hover mb-0" style="font-size:.85rem;">
                        <thead class="thead-light">
                            <tr><th>Batch</th><th>Date</th><th class="text-right">Planned (kg)</th><th class="text-right">Ripe accepted (kg)</th><th>Sorting</th><th class="text-right">Actual (kg)</th><th>Status</th><th></th></tr>
                        </thead>
                        <tbody>
                            @forelse($order->batches as $b)
                                <tr>
                                    <td><a href="{{ route('production.batches.show', $b->id) }}" class="font-weight-bold">{{ $b->batch_no }}</a>
                                        @if($b->override_reason)<i class="fas fa-exclamation-triangle text-warning ml-1" title="Over target: {{ $b->override_reason }}"></i>@endif</td>
                                    <td>{{ $b->batch_date->format('Y-m-d') }}</td>
                                    <td class="text-right">{{ number_format((float) $b->planned_qty, 3) }}</td>
                                    <td class="text-right">{{ number_format((float) $b->raw_qty_issued, 3) }}</td>
                                    <td class="small">
                                        @if((float) $b->raw_qty_picked > 0 && $b->rawIssues->contains(fn ($r) => $r->isSortingRecorded()))
                                            ripe {{ number_format((float) $b->raw_qty_issued / (float) $b->raw_qty_picked * 100, 1) }}%
                                            · unripe back {{ number_format((float) $b->raw_qty_returned, 3) }}
                                            · rotten/damaged {{ number_format((float) $b->raw_qty_rejected, 3) }}
                                        @elseif((float) $b->raw_qty_picked > 0)<span class="text-muted">No sorting recorded</span>@else<span class="text-muted">—</span>@endif
                                    </td>
                                    <td class="text-right">{{ $b->actual_finished_qty === null ? '—' : number_format((float) $b->actual_finished_qty, 3) }}</td>
                                    <td>{!! $b->status_badge !!}</td>
                                    <td class="text-right"><a href="{{ route('production.batches.show', $b->id) }}" class="btn btn-outline-info btn-sm py-0"><i class="fas fa-eye"></i></a></td>
                                </tr>
                            @empty
                                <tr><td colspan="8" class="text-center text-muted py-3">No batches yet. Use "Add Batch" to plan the first one.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="card shadow-sm border-0 mb-3">
            <div class="card-header py-2 bg-transparent border-bottom"><h6 class="mb-0 font-weight-bold">Recent Activity</h6></div>
            <div class="card-body p-0">
                <table class="table table-sm mb-0" style="font-size:.85rem;"><tbody>
                    @forelse($activities as $a)
                        <tr><td style="width:150px" class="text-muted">{{ $a->created_at->format('Y-m-d H:i') }}</td><td>{{ $a->description }}</td><td class="text-muted text-right">{{ $a->causer->name ?? 'System' }}</td></tr>
                    @empty
                        <tr><td class="text-center text-muted py-3">No activity recorded.</td></tr>
                    @endforelse
                </tbody></table>
            </div>
        </div>
    </div>

    <div class="col-lg-4">
        <div class="card shadow-sm border-0 mb-3">
            <div class="card-header py-2 bg-transparent border-bottom"><h6 class="mb-0 font-weight-bold">Product</h6></div>
            <div class="card-body small">
                <strong>{{ $order->item->name ?? '—' }}</strong> <span class="text-muted">{{ $order->item->item_code ?? '' }}</span>
                <div class="mt-2"><span class="text-muted d-block">Made from</span>{{ $order->rawItem->name ?? '—' }}</div>
                <div class="mt-2"><span class="text-muted d-block">Yield ratio (fixed when created)</span>{{ rtrim(rtrim(number_format((float) $order->yield_ratio, 3), '0'), '.') }} kg raw : 1 kg finished</div>
            </div>
        </div>
        <div class="card shadow-sm border-0 mb-3">
            <div class="card-header py-2 bg-transparent border-bottom"><h6 class="mb-0 font-weight-bold">Raw Fruit</h6></div>
            <div class="card-body small">
                <div class="d-flex justify-content-between"><span class="text-muted">Required</span><span>{{ number_format((float) $order->raw_qty_required, 3) }} kg</span></div>
                <div class="d-flex justify-content-between"><span class="text-muted">Issued so far</span><span>{{ number_format($issued, 3) }} kg</span></div>
                <div class="d-flex justify-content-between"><span class="text-muted">In stock (not expired)</span><span>{{ number_format($rawAvailable, 3) }} kg</span></div>
                @if(in_array($order->status, ['planned', 'in_progress']) && $rawShort > 0.0005)
                    <div class="alert alert-warning small mt-2 mb-0">About {{ number_format($rawShort, 3) }} kg more raw fruit is needed to cover the whole order. Receive it through a purchase order and GRN.</div>
                @endif
            </div>
        </div>
        @if($order->notes)
            <div class="card shadow-sm border-0 mb-3"><div class="card-header py-2 bg-transparent border-bottom"><h6 class="mb-0 font-weight-bold">Notes</h6></div><div class="card-body small">{!! nl2br(e($order->notes)) !!}</div></div>
        @endif
    </div>
</div>
@endsection

@push('scripts')
<script>
$(function () {
    var csrf = $('meta[name="csrf-token"]').attr('content'), base = @json(url('production/orders/' . $order->id));
    var remaining = {{ $remaining }};

    function fail(xhr) {
        var errors = xhr.responseJSON && xhr.responseJSON.errors;
        Swal.fire({ icon: 'error', title: 'Not allowed', text: errors ? Object.values(errors)[0][0] : ((xhr.responseJSON && xhr.responseJSON.message) || 'Request failed.') });
    }
    function send(action, data, done) {
        $.ajax({ url: base + '/' + action, type: 'POST', data: data, headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json' }, success: done, error: fail });
    }
    function reasonDialog(title, confirmText, action) {
        Swal.fire({
            title: title, input: 'textarea', inputLabel: 'Reason', inputAttributes: { maxlength: 1000 },
            showCancelButton: true, confirmButtonColor: '#dc3545', confirmButtonText: confirmText,
            inputValidator: function (v) { if (!v || v.trim().length < 3) return 'Please give a reason.'; }
        }).then(function (r) {
            if (r.isConfirmed) send(action, { reason: r.value }, function (res) {
                Swal.fire({ icon: 'success', title: 'Done', text: res.message, timer: 1200, showConfirmButton: false });
                setTimeout(function () { location.reload(); }, 1300);
            });
        });
    }

    $('#btnCancel').on('click', function () { reasonDialog('Cancel {{ $order->prd_number }}?', 'Cancel order', 'cancel'); });
    $('#btnClose').on('click', function () { reasonDialog('Close {{ $order->prd_number }} short of its target?', 'Close order', 'close'); });

    $('#btnAddBatch').on('click', function () {
        Swal.fire({
            title: 'Plan a batch', showCancelButton: true, confirmButtonText: 'Plan batch',
            html: '<div class="text-left small">' +
                  '<label class="mb-0">Finished quantity (kg)</label><input id="bQty" type="number" step="0.001" min="0.001" class="swal2-input mt-1 mb-2" value="' + remaining.toFixed(3) + '">' +
                  '<label class="mb-0">Batch date</label><input id="bDate" type="date" class="swal2-input mt-1 mb-2" value="{{ today()->format('Y-m-d') }}">' +
                  '<label class="mb-0">Notes (optional)</label><input id="bNotes" type="text" maxlength="1000" class="swal2-input mt-1"></div>',
            preConfirm: function () {
                var qty = parseFloat(document.getElementById('bQty').value);
                if (!(qty > 0)) { Swal.showValidationMessage('Enter a quantity above zero.'); return false; }
                return { planned_qty: qty, batch_date: document.getElementById('bDate').value, notes: document.getElementById('bNotes').value };
            }
        }).then(function (r) { if (r.isConfirmed) plan(r.value); });
    });

    function plan(data) {
        $.ajax({
            url: base + '/batches', type: 'POST', data: data, headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json' },
            success: function (res) { window.location = res.url; },
            error: function (xhr) {
                if (xhr.responseJSON && xhr.responseJSON.needs_override) {
                    Swal.fire({
                        icon: 'warning', title: 'Over the order target', text: xhr.responseJSON.message, input: 'textarea', inputLabel: 'Override reason',
                        showCancelButton: true, confirmButtonText: 'Plan anyway',
                        inputValidator: function (v) { if (!v || v.trim().length < 3) return 'Please give a reason.'; }
                    }).then(function (r) { if (r.isConfirmed) plan($.extend({}, data, { override_reason: r.value })); });
                } else { fail(xhr); }
            }
        });
    }
});
</script>
@endpush
