{{-- Cutting panel for a batch. Expects $batch, $cutting, $isAdmin. --}}
@php
    $logs = $batch->cuttingLogs;
    $totIn = (float) $logs->sum('qty_in'); $totOut = (float) $logs->sum('qty_out'); $totWaste = (float) $logs->sum('waste_qty');
@endphp
<div class="card shadow-sm border-0 mb-3">
    <div class="card-header py-2 bg-transparent border-bottom d-flex justify-content-between align-items-center">
        <h6 class="mb-0 font-weight-bold">2. Cutting</h6>
        @if($cutting['can'] && $cutting['left'] > 0.0005)
            <button class="btn btn-primary btn-sm" id="btnStartCut"><i class="fas fa-cut mr-1"></i> Start Cutting</button>
        @endif
    </div>
    <div class="card-body p-0">
        @if($logs->isEmpty())
            <div class="p-3 small text-muted">
                @if($cutting['can']) Nothing cut yet. {{ number_format($cutting['left'], 3) }} kg is waiting to be cut.
                @elseif($batch->status === 'planned') Issue the raw fruit first.
                @else No cutting was recorded. @endif
            </div>
        @else
            <div class="table-responsive">
                <table class="table table-sm mb-0" style="font-size:.85rem;">
                    <thead class="thead-light">
                        <tr><th>Shape</th><th>Cutter</th><th>Peeler</th><th>Started</th><th>Ended</th><th class="text-right">In (kg)</th><th class="text-right">Cut (kg)</th><th class="text-right">Waste (kg)</th><th></th></tr>
                    </thead>
                    <tbody>
                        @foreach($logs as $l)
                            <tr>
                                <td>{{ $l->cutShape->name ?? '—' }}</td>
                                <td>{{ $l->cutter->name ?? '—' }}</td>
                                <td>{{ $l->peeler->name ?? '—' }}</td>
                                <td>{{ $l->started_at->format('Y-m-d H:i') }}</td>
                                <td>
                                    @if($l->ended_at){{ $l->ended_at->format('Y-m-d H:i') }}@else<span class="badge badge-warning text-dark">Cutting</span>@endif
                                    @if($l->corrected_at)<i class="fas fa-pen text-muted ml-1" title="Times corrected: {{ $l->time_correction_reason }}"></i>@endif
                                </td>
                                <td class="text-right">{{ number_format((float) $l->qty_in, 3) }}</td>
                                <td class="text-right">{{ $l->qty_out === null ? '—' : number_format((float) $l->qty_out, 3) }}</td>
                                <td class="text-right">{{ $l->waste_qty === null ? '—' : number_format((float) $l->waste_qty, 3) }}</td>
                                <td class="text-right text-nowrap">
                                    @if(! $l->ended_at && $cutting['can'])
                                        <button class="btn btn-success btn-sm py-0 btn-finish-cut" data-id="{{ $l->id }}" data-in="{{ (float) $l->qty_in }}"><i class="fas fa-check mr-1"></i> Finish</button>
                                    @endif
                                    @if($isAdmin)
                                        <button class="btn btn-outline-secondary btn-sm py-0 btn-fix-cut" data-id="{{ $l->id }}" data-start="{{ $l->started_at->format('Y-m-d\TH:i') }}" data-end="{{ $l->ended_at?->format('Y-m-d\TH:i') }}" title="Correct times"><i class="fas fa-clock"></i></button>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot><tr class="font-weight-bold"><td colspan="5">Total</td><td class="text-right">{{ number_format($totIn, 3) }}</td><td class="text-right">{{ number_format($totOut, 3) }}</td><td class="text-right">{{ number_format($totWaste, 3) }}</td><td></td></tr></tfoot>
                </table>
            </div>
            <div class="p-2 small text-muted">Raw fruit still to cut: {{ number_format($cutting['left'], 3) }} kg</div>
        @endif
    </div>
</div>
