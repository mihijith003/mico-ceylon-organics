{{-- Raw fruit: sorting and issue in rounds. Expects $batch, $raw, $isAdmin, $showCost, $prd. --}}
@php
    $pr = $raw['progress'];
    $fmt = fn ($n) => number_format((float) $n, 3);
    $barPct = $pr['required'] > 0 ? min(100, round($pr['ripe'] / $pr['required'] * 100)) : 0;
@endphp
<div class="card shadow-sm border-0 mb-3" id="rawCard">
    <div class="card-header py-2 bg-transparent border-bottom d-flex justify-content-between align-items-center">
        <h6 class="mb-0 font-weight-bold">1. Raw Fruit: Sorting &amp; Issue</h6>
        <div>
            @if($raw['can_close_short'])
                <button class="btn btn-outline-warning btn-sm mr-1" id="btnCloseShort"><i class="fas fa-flag mr-1"></i> Close Short</button>
            @endif
            @if($raw['can_issue'])
                <button class="btn btn-success btn-sm" id="btnIssueRound"><i class="fas fa-dolly mr-1"></i> Sort &amp; Issue Round</button>
            @endif
        </div>
    </div>
    <div class="card-body p-0">
        <div class="p-3 small">
            <div class="d-flex justify-content-between flex-wrap">
                <span>Needs <strong>{{ $fmt($pr['required']) }} kg</strong> of <em>ripe</em> {{ $prd->rawItem->name ?? 'raw fruit' }}
                    ({{ $fmt($batch->planned_qty) }} kg finished × {{ rtrim(rtrim(number_format((float) $batch->yield_ratio, 3), '0'), '.') }})</span>
                <span>Ripe accepted <strong>{{ $fmt($pr['ripe']) }}</strong> · remaining <strong class="{{ $pr['remaining'] > 0 ? 'text-danger' : 'text-success' }}">{{ $fmt($pr['remaining']) }}</strong> kg</span>
            </div>
            <div class="progress my-2" style="height:14px"><div class="progress-bar bg-success" style="width:{{ $barPct }}%"></div></div>
            @if($raw['recorded'])
                <div class="text-muted">
                    Picked {{ $fmt($pr['picked']) }} kg · ripe {{ $pr['ripe_pct'] }}% ·
                    unripe returned to stock {{ $fmt($pr['unripe']) }} kg ({{ $pr['unripe_pct'] }}%) ·
                    rotten/damaged written off {{ $fmt($pr['rejected']) }} kg ({{ $pr['reject_pct'] }}%)
                </div>
            @endif
            @if($batch->raw_override_reason)<div class="text-warning mt-1"><i class="fas fa-exclamation-triangle mr-1"></i>More ripe fruit than required was allowed: {{ $batch->raw_override_reason }}</div>@endif
            @if($batch->raw_short_reason)<div class="text-warning mt-1"><i class="fas fa-flag mr-1"></i>Closed short: {{ $batch->raw_short_reason }}</div>@endif
            @if($batch->status === 'planned' && $raw['can_issue'])
                <div class="text-muted mt-1">Pick the lots, sort the fruit into ripe, unripe, rotten and damaged, and record it. Repeat until the ripe fruit is enough. Unripe fruit stays in its lot.</div>
            @endif
        </div>

        @if($batch->rawIssues->isNotEmpty())
            <div class="table-responsive">
                <table class="table table-sm mb-0" style="font-size:.82rem;">
                    <thead class="thead-light">
                        <tr><th>Round</th><th>Lot</th><th>Expiry</th><th class="text-right">Picked</th><th class="text-right">Ripe</th><th class="text-right">Unripe</th><th class="text-right">Rotten</th><th class="text-right">Damaged</th><th>Waste reason</th><th>Sorted by</th>@if($showCost)<th class="text-right">Unit cost</th>@endif</tr>
                    </thead>
                    <tbody>
                        @foreach($batch->rawIssues as $r)
                            @php $sb = $r->stockBatch; $rev = $r->reversed_at !== null; @endphp
                            <tr class="{{ $rev ? 'text-muted' : '' }}" style="{{ $rev ? 'text-decoration:line-through' : '' }}">
                                <td>{{ $r->issue_round }}</td>
                                <td>{{ $sb->batch_no ?? '—' }}<div class="text-muted" style="font-size:.72rem;{{ $rev ? 'text-decoration:none' : '' }}">{{ $sb?->grn?->purchaseOrder?->supplier?->name ?? '' }} {{ $sb?->grn?->grn_number ?? '' }}</div></td>
                                <td>{{ $sb?->expiry_date?->format('Y-m-d') ?? 'No expiry' }}</td>
                                <td class="text-right">{{ $fmt($r->qty_picked) }}</td>
                                <td class="text-right font-weight-bold">{{ $fmt($r->qty_ripe) }}</td>
                                <td class="text-right">{{ $fmt($r->qty_unripe_returned) }}</td>
                                <td class="text-right">{{ $fmt($r->qty_rotten) }}</td>
                                <td class="text-right">{{ $fmt($r->qty_damaged) }}</td>
                                <td>{{ $r->waste_reason ?? '' }} <span class="text-muted">{{ $r->notes }}</span></td>
                                <td>@if($r->isSortingRecorded()){{ $r->sorter->name ?? '—' }}<div class="text-muted" style="font-size:.72rem;">{{ $r->sorted_at?->format('Y-m-d H:i') }}</div>@else<span class="text-muted">No sorting recorded</span>@endif</td>
                                @if($showCost)<td class="text-right">Rs. {{ number_format((float) $r->unit_cost, 2) }}</td>@endif
                            </tr>
                            @if($rev)<tr class="text-muted small"><td></td><td colspan="{{ $showCost ? 10 : 9 }}">Reversed {{ $r->reversed_at->format('Y-m-d H:i') }}: {{ $r->reversal_reason }}</td></tr>@endif
                        @endforeach
                    </tbody>
                    <tfoot>
                        @php $act = $batch->rawIssues->whereNull('reversed_at'); @endphp
                        <tr class="font-weight-bold"><td colspan="3">Total (rounds not reversed)</td>
                            <td class="text-right">{{ $fmt($act->sum('qty_picked')) }}</td><td class="text-right">{{ $fmt($act->sum('qty_ripe')) }}</td>
                            <td class="text-right">{{ $fmt($act->sum('qty_unripe_returned')) }}</td><td class="text-right">{{ $fmt($act->sum('qty_rotten')) }}</td><td class="text-right">{{ $fmt($act->sum('qty_damaged')) }}</td>
                            <td colspan="{{ $showCost ? 3 : 2 }}"></td></tr>
                    </tfoot>
                </table>
            </div>
        @else
            <div class="px-3 pb-3 text-muted small">{{ $batch->status === 'cancelled' ? 'No raw fruit was issued.' : 'Nothing has been issued yet.' }}</div>
        @endif
    </div>
</div>

@if($raw['can_issue'])
<div class="modal fade" id="rawModal" tabindex="-1">
    <div class="modal-dialog modal-xl">
        <div class="modal-content">
            <div class="modal-header py-2">
                <h5 class="modal-title font-weight-bold">Sort &amp; issue raw fruit: round {{ ($batch->rawIssues->max('issue_round') ?? 0) + 1 }}</h5>
                <button type="button" class="close" data-dismiss="modal"><span>&times;</span></button>
            </div>
            <div class="modal-body small">
                <div class="d-flex justify-content-between flex-wrap mb-2">
                    <span>Required <strong id="rReq">{{ $fmt($pr['required']) }}</strong> kg ripe · accepted <strong id="rDone">{{ $fmt($pr['ripe']) }}</strong> · remaining <strong id="rLeft">{{ $fmt($pr['remaining']) }}</strong></span>
                    <span>This round: ripe <strong id="rRipe">0.000</strong> kg · after it, remaining <strong id="rAfter">{{ $fmt($pr['remaining']) }}</strong> kg</span>
                </div>
                <div class="text-muted mb-2">Lots are listed oldest expiry first. Enter what was picked from each lot you use, and how it was sorted. <strong>Picked</strong> must equal ripe + unripe + rotten + damaged. Unripe fruit stays in its lot.</div>
                <div class="table-responsive">
                    <table class="table table-sm mb-2" id="lotTable" style="font-size:.82rem;">
                        <thead class="thead-light">
                            <tr><th>#</th><th>Lot</th><th>Expiry</th><th class="text-right">On hand</th>
                                <th style="width:92px">Picked</th><th style="width:92px">Ripe</th><th style="width:92px">Unripe</th><th style="width:92px">Rotten</th><th style="width:92px">Damaged</th><th style="width:170px">Waste reason</th><th>Note</th></tr>
                        </thead>
                        <tbody><tr><td colspan="11" class="text-center text-muted py-3">Loading lots…</td></tr></tbody>
                    </table>
                </div>
                <div id="rFefo" class="alert alert-warning py-1 px-2 d-none"></div>
                <div id="rError" class="alert alert-danger py-1 px-2 d-none"></div>
                <div class="form-row">
                    <div class="form-group col-md-4">
                        <label class="mb-0 font-weight-bold">Sorted by <span class="text-danger">*</span></label>
                        <select id="rSorter" class="form-control form-control-sm">
                            <option value="">Select…</option>
                            @foreach($raw['employees'] as $e)<option value="{{ $e->id }}" @selected($raw['my_employee'] == $e->id)>{{ $e->name }}</option>@endforeach
                        </select>
                    </div>
                    @if($isAdmin)
                        <div class="form-group col-md-8 d-none" id="rOverrideBox">
                            <label class="mb-0 font-weight-bold text-danger">The ripe fruit is more than the remaining requirement. Reason to allow it</label>
                            <input type="text" id="rOverride" class="form-control form-control-sm" maxlength="1000">
                        </div>
                    @else
                        <div class="col-md-8 d-none" id="rOverrideBox"><div class="alert alert-danger py-1 px-2 mb-0">The ripe fruit is more than the remaining requirement. Only an admin can allow that.</div></div>
                    @endif
                </div>
            </div>
            <div class="modal-footer py-2">
                <button type="button" class="btn btn-secondary btn-sm" data-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-success btn-sm font-weight-bold px-4" id="btnConfirmRound"><i class="fas fa-check mr-1"></i> Confirm Round</button>
            </div>
        </div>
    </div>
</div>
@endif
