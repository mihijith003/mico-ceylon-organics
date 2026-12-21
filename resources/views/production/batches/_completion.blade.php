{{-- Completion: needs a finalized grading. Expects $batch, $gradingData, $completion, $isAdmin, $showCost. --}}
@php $gr = $gradingData['grading']; @endphp
<div class="card shadow-sm border-0 mb-3">
    <div class="card-header py-2 bg-transparent border-bottom d-flex justify-content-between align-items-center">
        <h6 class="mb-0 font-weight-bold">5. Completion</h6>
        @if($isAdmin && $batch->status === 'drying' && $completion['blocker'] === null)
            <button class="btn btn-success btn-sm" id="btnComplete"><i class="fas fa-flag-checkered mr-1"></i> Complete Batch</button>
        @endif
    </div>
    <div class="card-body small">
        @if($batch->status === 'completed')
            <div>Finished <strong>{{ number_format((float) $batch->actual_finished_qty, 3) }} kg</strong> of sellable fruit on {{ $batch->completed_at?->format('Y-m-d H:i') }}@if($gr && $gr->lines->isNotEmpty()):
                @foreach($gr->lines->filter(fn ($l) => $l->stockBatch)->sortBy(fn ($l) => $l->grade->sort_order) as $l)
                    <span class="badge badge-light border">{{ $l->grade->code }} · {{ number_format((float) $l->qty, 3) }} kg · {{ $l->stockBatch->batch_no }}</span>
                @endforeach
            @else into stock batch <strong>{{ $batch->finishedStockBatch->batch_no ?? '—' }}</strong>@endif.</div>
            @if($gr && $gradingData['figures']['reject'] > 0)<div class="text-muted">{{ number_format($gradingData['figures']['reject'], 3) }} kg rejected as waste (no stock).</div>@endif
            <div class="text-muted">Actual yield {{ rtrim(rtrim(number_format((float) $batch->actual_yield_ratio, 3), '0'), '.') }} kg raw per kg finished (planned {{ rtrim(rtrim(number_format((float) $batch->yield_ratio, 3), '0'), '.') }}).</div>
            @if($showCost)
                <div class="mt-1">Raw cost Rs. {{ number_format($completion['raw_cost'], 2) }} ·
                    @if($gr && $gr->lines->contains(fn ($l) => $l->stockBatch))
                        same cost per kg for every grade: Rs. {{ number_format((float) $gr->lines->first(fn ($l) => $l->stockBatch)->stockBatch->unit_cost, 2) }}
                    @else
                        unit cost Rs. {{ number_format((float) ($batch->finishedStockBatch->unit_cost ?? 0), 2) }} per kg
                    @endif
                </div>
            @endif
        @elseif($batch->status === 'drying')
            @if($completion['blocker'])<span class="text-muted"><i class="fas fa-info-circle mr-1"></i>{{ $completion['blocker'] }}</span>
            @elseif($isAdmin)<span class="text-success"><i class="fas fa-check-circle mr-1"></i>Ready. {{ number_format($completion['suggested'], 3) }} kg of sellable fruit will go into stock, one stock batch per grade.</span>
            @else<span class="text-success"><i class="fas fa-check-circle mr-1"></i>Ready for the admin to complete.</span>@endif
        @elseif($batch->status === 'cancelled')
            <span class="text-muted">Cancelled.</span>
        @else
            <span class="text-muted">Available once fruit has been dried and graded.</span>
        @endif
    </div>
</div>
