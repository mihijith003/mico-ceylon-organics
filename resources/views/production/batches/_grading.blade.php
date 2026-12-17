{{-- Grading: sort the dried fruit into grades. Expects $batch, $gradingData, $isAdmin, $showCost. --}}
@php
    $g = $gradingData['grading'];
    $fig = $gradingData['figures'];
    $fmt = fn ($n) => number_format((float) $n, 3);
    $pct = fn ($n, $of) => (float) $of > 0 ? number_format((float) $n / (float) $of * 100, 1) . '%' : '—';
    $tol = rtrim(rtrim(number_format($fig['tolerance'], 2), '0'), '.');
    $show = $batch->status === 'drying' || $batch->status === 'completed' || $g;
@endphp

@if($show && $batch->status !== 'cancelled')
<div class="card shadow-sm border-0 mb-3" id="gradingCard">
    <div class="card-header py-2 bg-transparent border-bottom d-flex justify-content-between align-items-center">
        <h6 class="mb-0 font-weight-bold">4. Grading
            @if($g?->isFinalized())<span class="badge badge-success ml-1">Finalized</span>@elseif($g)<span class="badge badge-warning ml-1">Draft</span>@endif
        </h6>
        @if($isAdmin && $gradingData['finalized'] && $batch->status === 'drying')
            <button class="btn btn-outline-danger btn-sm" id="btnReopenGrading" data-id="{{ $g->id }}"><i class="fas fa-lock-open mr-1"></i> Reopen</button>
        @endif
    </div>
    <div class="card-body small">
        <div class="alert alert-warning py-1 px-2 mb-2" style="font-size:.78rem;"><i class="fas fa-exclamation-triangle mr-1"></i>The factory still has to confirm how each grade is judged. Grade names can be changed in Master Files.</div>

        @if($gradingData['can_edit'])
            {{-- Editable draft --}}
            <div class="mb-2">Dried fruit available to grade: <strong id="gDried" data-v="{{ $fig['dried'] }}">{{ $fmt($fig['dried']) }} kg</strong> (everything unloaded from the dryers).</div>
            @php $existing = $g ? $g->lines->keyBy('grade_id') : collect(); @endphp
            <div class="table-responsive">
                <table class="table table-sm mb-2" style="font-size:.85rem;" id="gradeTable">
                    <thead class="thead-light"><tr><th>Grade</th><th style="width:150px" class="text-right">Quantity (kg)</th><th style="width:80px" class="text-right">% of dried</th><th>Remarks</th></tr></thead>
                    <tbody>
                        @foreach($gradingData['grades'] as $grade)
                            @php $line = $existing->get($grade->id); @endphp
                            <tr data-grade="{{ $grade->id }}">
                                <td><strong>{{ $grade->code }}</strong> {{ $grade->name }}
                                    @if($grade->is_reject)<span class="badge badge-danger">Reject</span>@endif
                                    @if($grade->description)<div class="text-muted" style="font-size:.75rem;">{{ $grade->description }}</div>@endif</td>
                                <td><input type="number" step="0.001" min="0" class="form-control form-control-sm text-right g-qty" value="{{ $line ? $line->qty : '' }}"></td>
                                <td class="text-right g-pct text-muted">—</td>
                                <td><input type="text" maxlength="500" class="form-control form-control-sm g-remarks" value="{{ $line->remarks ?? '' }}"></td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot>
                        <tr class="font-weight-bold"><td>Graded so far</td><td class="text-right" id="gTotal">0.000</td><td class="text-right" id="gTotalPct">0.0%</td><td></td></tr>
                        <tr><td>Not accounted for</td><td class="text-right font-weight-bold" id="gGap">0.000</td><td class="text-right" id="gGapPct">0.0%</td>
                            <td class="text-muted">Allowed without a reason: {{ $tol }}%</td></tr>
                    </tfoot>
                </table>
            </div>
            <div id="gOver" class="alert alert-danger py-1 px-2 d-none">The graded quantity is more than the dried quantity.</div>
            <div id="gReasonBox" class="form-group d-none">
                <label class="mb-0 font-weight-bold text-danger">Reason for the missing fruit <span class="font-weight-normal text-muted">(the gap is above {{ $tol }}%)</span></label>
                <textarea id="gReason" class="form-control form-control-sm" rows="2" maxlength="1000">{{ $g->unaccounted_reason ?? '' }}</textarea>
            </div>
            <div class="form-row">
                <div class="form-group col-md-5">
                    <label class="mb-0">Graded by</label>
                    <select id="gEmployee" class="form-control form-control-sm">
                        <option value="">Select…</option>
                        @foreach($gradingData['employees'] as $e)
                            <option value="{{ $e->id }}" @selected(($g->graded_by_employee_id ?? $gradingData['my_employee']) == $e->id)>{{ $e->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="form-group col-md-4">
                    <label class="mb-0">Graded at</label>
                    <input type="datetime-local" id="gAt" class="form-control form-control-sm" value="{{ ($g?->graded_at ?? now())->format('Y-m-d\TH:i') }}">
                </div>
                <div class="form-group col-md-12">
                    <label class="mb-0">Notes</label>
                    <input type="text" id="gNotes" class="form-control form-control-sm" maxlength="1000" value="{{ $g->notes ?? '' }}">
                </div>
            </div>
            @if($g?->reopen_reason)<div class="text-muted mb-2">Reopened {{ $g->reopened_at?->format('Y-m-d H:i') }}: {{ $g->reopen_reason }}</div>@endif
            <button class="btn btn-outline-primary btn-sm" id="btnSaveGrading"><i class="fas fa-save mr-1"></i> Save Draft</button>
            <button class="btn btn-success btn-sm" id="btnFinalizeGrading"><i class="fas fa-check mr-1"></i> Finalize Grading</button>

        @elseif($g)
            {{-- Read-only summary --}}
            <div class="table-responsive">
                <table class="table table-sm mb-2" style="font-size:.85rem;">
                    <thead class="thead-light"><tr><th>Grade</th><th class="text-right">Quantity (kg)</th><th class="text-right">% of dried</th><th>Stock batch</th>@if($showCost)<th class="text-right">Unit cost</th>@endif<th>Remarks</th></tr></thead>
                    <tbody>
                        @foreach($g->lines->sortBy(fn ($l) => $l->grade->sort_order) as $l)
                            <tr>
                                <td><strong>{{ $l->grade->code }}</strong> {{ $l->grade->name }} @if($l->grade->is_reject)<span class="badge badge-danger">Reject / waste</span>@endif</td>
                                <td class="text-right">{{ $fmt($l->qty) }}</td>
                                <td class="text-right">{{ $pct($l->qty, $fig['dried']) }}</td>
                                <td>{{ $l->stockBatch->batch_no ?? ($l->grade->is_reject ? 'no stock' : '—') }}</td>
                                @if($showCost)<td class="text-right">{{ $l->stockBatch ? 'Rs. ' . number_format((float) $l->stockBatch->unit_cost, 2) : '—' }}</td>@endif
                                <td class="text-muted">{{ $l->remarks }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot>
                        <tr class="font-weight-bold"><td>Graded</td><td class="text-right">{{ $fmt($fig['graded']) }}</td><td class="text-right">{{ $pct($fig['graded'], $fig['dried']) }}</td><td colspan="{{ $showCost ? 3 : 2 }}"></td></tr>
                        <tr><td>Dried quantity</td><td class="text-right">{{ $fmt($fig['dried']) }}</td><td></td><td colspan="{{ $showCost ? 3 : 2 }}"></td></tr>
                        <tr><td>Not accounted for</td><td class="text-right">{{ $fmt($fig['unaccounted']) }}</td><td class="text-right">{{ $pct($fig['unaccounted'], $fig['dried']) }}</td><td colspan="{{ $showCost ? 3 : 2 }}" class="text-muted">{{ $g->unaccounted_reason }}</td></tr>
                    </tfoot>
                </table>
            </div>
            <div class="text-muted">
                Graded by {{ $g->gradedBy->name ?? '—' }} on {{ $g->graded_at->format('Y-m-d H:i') }}.
                @if($g->isFinalized())Finalized {{ $g->finalized_at?->format('Y-m-d H:i') }} (tolerance {{ rtrim(rtrim(number_format((float) $g->tolerance_percent, 2), '0'), '.') }}%).@endif
                Reject share: {{ $pct($fig['reject'], $fig['graded']) }}.
                @if($g->notes)<br>{{ $g->notes }}@endif
            </div>

        @elseif($gradingData['blocker'])
            <span class="text-muted"><i class="fas fa-info-circle mr-1"></i>{{ $gradingData['blocker'] }}</span>
        @else
            <span class="text-muted">This batch was completed before grading existed, so its stock is not graded.</span>
        @endif
    </div>
</div>
@endif
