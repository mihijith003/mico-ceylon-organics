@extends('layouts.app')
@section('title', $batch->batch_no . ' — Production Batch')

@section('content')
@include('layouts.production_navbar')

@php
    $prd = $batch->productionOrder;
    $isAdmin = auth()->user()->hasRole('Admin');
    // Where the batch is now: 0 Issue, 1 Cutting, 2 Drying, 3 Grading, 4 Complete, 5 all done.
    $at = match (true) {
        $batch->status === 'completed'                                  => 5,
        $batch->status === 'drying' && $gradingData['finalized']        => 4,
        $batch->status === 'drying' && $gradingData['blocker'] === null => 3,
        $batch->status === 'drying'                                     => 2,
        $batch->status === 'cutting'                                    => 2,
        $batch->status === 'raw_issued'                                 => 1,
        default                                                         => 0,
    };
@endphp

<div class="page-header d-flex align-items-center justify-content-between">
    <div>
        <h1><i class="fas fa-boxes mr-2 text-primary"></i>{{ $batch->batch_no }} {!! $batch->status_badge !!}</h1>
        <small class="text-muted">
            <a href="{{ $isAdmin ? route('production.orders.show', $prd->id) : '#' }}">{{ $prd->prd_number }}</a> · {{ $prd->item->name ?? '—' }} · {{ $prd->salesOrder->customer->name ?? '—' }} · batch date {{ $batch->batch_date->format('Y-m-d') }}
        </small>
    </div>
    <div>
        @if($isAdmin && in_array($batch->status, ['planned', 'raw_issued']))
            <button class="btn btn-danger btn-sm mr-1" id="btnCancelBatch"><i class="fas fa-times mr-1"></i> Cancel Batch</button>
        @endif
        <a href="{{ route('production.batches.index') }}" class="btn btn-outline-secondary btn-sm"><i class="fas fa-arrow-left mr-1"></i> Back</a>
    </div>
</div>

@if($batch->status === 'cancelled')<div class="alert alert-dark small"><strong>Cancelled:</strong> {{ $batch->cancel_reason }}@if($batch->rawIssues->isNotEmpty()) — the raw fruit was returned to stock.@endif</div>@endif
@if($batch->override_reason)<div class="alert alert-warning small"><strong>Planned over the order target:</strong> {{ $batch->override_reason }}</div>@endif

{{-- Stepper --}}
@if($batch->status !== 'cancelled')
<div class="card shadow-sm border-0 mb-3">
    <div class="card-body py-3">
        <div class="d-flex justify-content-between text-center">
            @foreach(['Issue raw fruit', 'Cutting', 'Drying', 'Grading', 'Complete'] as $n => $label)
                @php $state = $at > $n ? 'done' : ($at === $n ? 'now' : 'todo'); @endphp
                <div style="flex:1">
                    <span class="d-inline-flex align-items-center justify-content-center rounded-circle font-weight-bold {{ $state === 'done' ? 'bg-success text-white' : ($state === 'now' ? 'bg-warning text-dark' : 'bg-light text-muted border') }}" style="width:32px;height:32px">
                        @if($state === 'done')<i class="fas fa-check"></i>@else{{ $n + 1 }}@endif
                    </span>
                    <div class="small mt-1 {{ $state === 'todo' ? 'text-muted' : 'font-weight-bold' }}">{{ $label }}</div>
                </div>
            @endforeach
        </div>
    </div>
</div>
@endif

<div class="row">
    <div class="col-lg-8">
        <div class="card shadow-sm border-0 mb-3">
            <div class="card-header py-2 bg-transparent border-bottom d-flex justify-content-between align-items-center">
                <h6 class="mb-0 font-weight-bold">1. Raw Fruit</h6>
                @if($isAdmin && $batch->status === 'planned' && $preview)
                    <button class="btn btn-success btn-sm" id="btnIssue" @disabled($preview['shortfall'] > 0.0005 || count($preview['plan']) === 0)><i class="fas fa-dolly mr-1"></i> Issue Raw Fruit</button>
                @endif
            </div>
            <div class="card-body p-0">
                @if($batch->status === 'planned' && $preview)
                    <div class="p-3 small">
                        Needs <strong>{{ number_format($preview['required'], 3) }} kg</strong> of {{ $prd->rawItem->name ?? 'raw fruit' }}
                        ({{ number_format((float) $batch->planned_qty, 3) }} kg finished × {{ rtrim(rtrim(number_format((float) $batch->yield_ratio, 3), '0'), '.') }}).
                        In stock and unexpired: <strong>{{ number_format($preview['available'], 3) }} kg</strong>.
                        @if($preview['shortfall'] > 0.0005)
                            <div class="alert alert-danger mt-2 mb-0"><strong>Short by {{ number_format($preview['shortfall'], 3) }} kg.</strong> Receive more through a purchase order and GRN before issuing.</div>
                        @elseif($isAdmin)
                            <div class="text-muted mt-1">Oldest expiry is used first. This is what will be taken:</div>
                        @endif
                    </div>
                    @if(count($preview['plan']))
                        <table class="table table-sm mb-0" style="font-size:.85rem;">
                            <thead class="thead-light"><tr><th>Stock batch</th><th>Location</th><th>Expiry</th><th class="text-right">On hand</th><th class="text-right">Will take</th></tr></thead>
                            <tbody>
                                @foreach($preview['plan'] as $row)
                                    <tr>
                                        <td>{{ $row['stock_batch']->batch_no }}</td>
                                        <td>{{ $row['stock_batch']->storageLocation->name ?? '—' }}</td>
                                        <td>{{ $row['stock_batch']->expiry_date?->format('Y-m-d') ?? 'No expiry' }}</td>
                                        <td class="text-right">{{ number_format((float) $row['stock_batch']->qty_on_hand, 3) }}</td>
                                        <td class="text-right font-weight-bold">{{ number_format($row['qty'], 3) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    @endif
                @elseif($batch->rawIssues->isNotEmpty())
                    <table class="table table-sm mb-0" style="font-size:.85rem;">
                        <thead class="thead-light"><tr><th>Stock batch</th><th>Supplier / GRN</th><th>Expiry</th><th class="text-right">Issued (kg)</th>@if($showCost)<th class="text-right">Unit cost</th>@endif</tr></thead>
                        <tbody>
                            @foreach($batch->rawIssues as $issue)
                                @php $sb = $issue->stockBatch; @endphp
                                <tr>
                                    <td>{{ $sb->batch_no ?? '—' }}</td>
                                    <td>{{ $sb?->grn?->purchaseOrder?->supplier?->name ?? '—' }} <span class="text-muted">{{ $sb?->grn?->grn_number ?? '' }}</span></td>
                                    <td>{{ $sb?->expiry_date?->format('Y-m-d') ?? 'No expiry' }}</td>
                                    <td class="text-right">{{ number_format((float) $issue->qty, 3) }}</td>
                                    @if($showCost)<td class="text-right">Rs. {{ number_format((float) $issue->unit_cost, 2) }}</td>@endif
                                </tr>
                            @endforeach
                        </tbody>
                        <tfoot><tr class="font-weight-bold"><td colspan="3">Total</td><td class="text-right">{{ number_format((float) $batch->rawIssues->sum('qty'), 3) }}</td>@if($showCost)<td></td>@endif</tr></tfoot>
                    </table>
                @else
                    <div class="p-3 text-muted small">No raw fruit was issued.</div>
                @endif
            </div>
        </div>

        @include('production.batches._cutting')

        @include('production.batches._drying')

        @include('production.batches._grading')

        @include('production.batches._completion')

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
            <div class="card-header py-2 bg-transparent border-bottom"><h6 class="mb-0 font-weight-bold">Batch Details</h6></div>
            <div class="card-body small">
                <div class="d-flex justify-content-between"><span class="text-muted">Planned finished</span><span>{{ number_format((float) $batch->planned_qty, 3) }} kg</span></div>
                <div class="d-flex justify-content-between"><span class="text-muted">Raw planned</span><span>{{ number_format((float) $batch->raw_qty_planned, 3) }} kg</span></div>
                <div class="d-flex justify-content-between"><span class="text-muted">Raw issued</span><span>{{ number_format((float) $batch->raw_qty_issued, 3) }} kg</span></div>
                <div class="d-flex justify-content-between"><span class="text-muted">Actual finished</span><span>{{ $batch->actual_finished_qty === null ? '—' : number_format((float) $batch->actual_finished_qty, 3) . ' kg' }}</span></div>
                <div class="d-flex justify-content-between"><span class="text-muted">Yield ratio</span><span>{{ rtrim(rtrim(number_format((float) $batch->yield_ratio, 3), '0'), '.') }} : 1</span></div>
                @if($batch->notes)<hr class="my-2"><div class="text-muted">Notes</div>{!! nl2br(e($batch->notes)) !!}@endif
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
$(function () {
    var csrf = $('meta[name="csrf-token"]').attr('content'), base = @json(url('production/batches/' . $batch->id));

    function fail(xhr) {
        var errors = xhr.responseJSON && xhr.responseJSON.errors;
        Swal.fire({ icon: 'error', title: 'Not allowed', text: errors ? Object.values(errors)[0][0] : ((xhr.responseJSON && xhr.responseJSON.message) || 'Request failed.') });
    }
    function send(action, data) { sendTo(base + '/' + action, 'POST', data); }
    function sendTo(url, method, data) {
        $.ajax({
            url: url, type: method, data: data || {}, headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json' },
            success: function (res) {
                Swal.fire({ icon: 'success', title: 'Done', text: res.message, timer: 1200, showConfirmButton: false });
                setTimeout(function () { location.reload(); }, 1300);
            },
            error: fail
        });
    }

    @include('production.batches._cutting_js')
    @include('production.batches._drying_js')
    @include('production.batches._grading_js')
    @include('production.batches._completion_js')

    $('#btnIssue').on('click', function () {
        Swal.fire({ title: 'Issue raw fruit?', text: 'Stock is deducted now, oldest expiry first.', icon: 'question', showCancelButton: true, confirmButtonColor: '#28a745', confirmButtonText: 'Issue' })
            .then(function (r) { if (r.isConfirmed) send('issue-raw'); });
    });

    $('#btnCancelBatch').on('click', function () {
        Swal.fire({
            title: 'Cancel {{ $batch->batch_no }}?',
            text: @json($batch->status === 'raw_issued' ? 'The raw fruit already issued will go back to stock.' : 'No stock has been issued yet.'),
            input: 'textarea', inputLabel: 'Reason', inputAttributes: { maxlength: 1000 },
            showCancelButton: true, confirmButtonColor: '#dc3545', confirmButtonText: 'Cancel batch',
            inputValidator: function (v) { if (!v || v.trim().length < 3) return 'Please give a reason.'; }
        }).then(function (r) { if (r.isConfirmed) send('cancel', { reason: r.value }); });
    });
});
</script>
@endpush
