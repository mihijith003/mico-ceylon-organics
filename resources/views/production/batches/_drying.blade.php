{{-- Drying panel. Expects $batch, $drying, $isAdmin. --}}
<div class="card shadow-sm border-0 mb-3">
    <div class="card-header py-2 bg-transparent border-bottom d-flex justify-content-between align-items-center">
        <h6 class="mb-0 font-weight-bold">3. Drying</h6>
        @if($batch->dryingRuns->isNotEmpty())
    <a href="{{ route('production.drying.print', $batch) }}" target="_blank" class="btn btn-outline-secondary btn-sm ml-auto mr-2"><i class="fas fa-print mr-1"></i> Print Report</a>
@endif
        @if($drying['can'] && $drying['to_load'] > 0.0005)
            <button class="btn btn-warning btn-sm" id="btnLoadDryer"><i class="fas fa-fire mr-1"></i> Load Dryer</button>
        @endif
    </div>
    <div class="card-body p-0">
        @if($batch->dryingRuns->isEmpty())
            <div class="p-3 small text-muted">
                @if($drying['can']) Cut fruit waiting for a dryer: {{ number_format($drying['to_load'], 3) }} kg. Finish a cutting log to make its fruit available.
                @else Nothing has been loaded into a dryer. @endif
            </div>
        @else
            <div class="table-responsive">
                <table class="table table-sm mb-0" style="font-size:.85rem;">
                    <thead class="thead-light">
                        <tr><th>Dryer</th><th>Loaded</th><th class="text-right">In (kg)</th><th>Unloaded</th><th class="text-right">Dried (kg)</th><th>Readings</th><th>Status</th><th></th></tr>
                    </thead>
                    <tbody>
                        @foreach($batch->dryingRuns as $r)
                            @php $st = $drying['standing'][$r->id] ?? null; @endphp
                            <tr>
                                <td>{{ $r->dryer->dryer_code ?? '—' }}</td>
                                <td>{{ $r->loaded_at->format('Y-m-d H:i') }}<div class="text-muted small">{{ $r->loadedBy->name ?? '' }}</div></td>
                                <td class="text-right">{{ number_format((float) $r->loaded_qty, 3) }}</td>
                                <td>{{ $r->unloaded_at?->format('Y-m-d H:i') ?? '—' }}<div class="text-muted small">{{ $r->unloadedBy->name ?? '' }}</div></td>
                                <td class="text-right">{{ $r->dried_qty_out === null ? '—' : number_format((float) $r->dried_qty_out, 3) }}</td>
                                <td>
                                    {{ $r->temperature_logs_count }}
                                    @if($r->out_of_range_count)<span class="badge badge-danger">{{ $r->out_of_range_count }} out of range</span>@endif
                                    @if($st && $st['overdue'])<span class="badge badge-danger">CHECK OVERDUE</span>@endif
                                </td>
                                <td>
                                    @if($r->status === 'running')<span class="badge badge-warning text-dark px-2 py-1">Running</span>
                                    @elseif($r->status === 'completed')<span class="badge badge-success px-2 py-1">Completed</span>
                                    @else<span class="badge badge-dark px-2 py-1">Aborted</span>@endif
                                </td>
                                <td class="text-right text-nowrap">
                                    @if($r->status === 'running')
                                        <button class="btn btn-success btn-sm py-0 btn-unload" data-id="{{ $r->id }}" data-qty="{{ (float) $r->loaded_qty }}" data-dryer="{{ $r->dryer->dryer_code ?? '' }}"><i class="fas fa-box-open mr-1"></i> Unload</button>
                                        <button type="button" class="btn {{ ($st['overdue'] ?? false) ? 'btn-danger' : 'btn-outline-danger' }} btn-sm py-0 btn-temp" data-dryer-id="{{ $r->dryer_id }}" data-code="{{ $r->dryer->dryer_code ?? '' }}" data-minutes="{{ $st['minutes'] ?? 0 }}" title="Record temperature" aria-label="Record temperature"><i class="fas fa-thermometer-half"></i></button>
                                        @if($isAdmin)<button class="btn btn-outline-danger btn-sm py-0 btn-abort-run" data-id="{{ $r->id }}" title="Abort run"><i class="fas fa-ban"></i></button>@endif
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot><tr class="font-weight-bold"><td colspan="2">Total (not aborted)</td>
                        <td class="text-right">{{ number_format((float) $batch->dryingRuns->where('status', '!=', 'aborted')->sum('loaded_qty'), 3) }}</td><td></td>
                        <td class="text-right">{{ number_format((float) $batch->dryingRuns->where('status', 'completed')->sum('dried_qty_out'), 3) }}</td><td colspan="3"></td></tr></tfoot>
                </table>
            </div>
            <div class="p-2 small text-muted">Cut fruit still waiting for a dryer: {{ number_format($drying['to_load'], 3) }} kg</div>
        @endif
    </div>
</div>
