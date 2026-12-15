@extends('layouts.app')
@section('title', 'Temperature Log')

@section('content')
@include('layouts.production_navbar')

<div class="page-header d-flex align-items-center justify-content-between">
    <h1><i class="fas fa-thermometer-half mr-2 text-danger"></i>Temperature Log</h1>
    <small class="text-muted">Check every running dryer at least once an hour. Refreshes every minute.</small>
</div>

<div id="tempBoard">
    <div class="row">
        @forelse($cards as $c)
            @php $d = $c['dryer']; $run = $c['run']; $st = $c['standing']; $last = $st['last']; @endphp
            <div class="col-md-6 col-xl-4 mb-3">
                <div class="card shadow-sm border-0 h-100" style="border-left:4px solid {{ $st['overdue'] || $st['out_of_range'] ? '#e74a3b' : '#1cc88a' }} !important">
                    <div class="card-body">
                        <div class="d-flex justify-content-between align-items-start">
                            <div><strong class="h5 mb-0">{{ $d->dryer_code }}</strong><div class="small text-muted">{{ $run->productionBatch->batch_no }} · {{ $run->productionBatch->productionOrder->item->name ?? '' }}</div></div>
                            <div class="text-right">
                                @if($st['overdue'])<span class="badge badge-danger">OVERDUE</span>@endif
                                @if($st['out_of_range'])<span class="badge badge-danger">OUT OF RANGE</span>@endif
                            </div>
                        </div>
                        <div class="my-2">
                            @if($last)
                                <span class="h3 font-weight-bold {{ $last->is_out_of_range ? 'text-danger' : '' }}">{{ number_format((float) $last->temperature_c, 1) }}°C</span>
                                <span class="small text-muted">at {{ $last->recorded_at->format('H:i') }}</span>
                            @else
                                <span class="text-muted">No reading yet</span>
                            @endif
                        </div>
                        <div class="small {{ $st['overdue'] ? 'text-danger font-weight-bold' : 'text-muted' }}">
                            {{ $st['minutes'] }} min since {{ $last ? 'last reading' : 'loading' }}
                            · allowed {{ $run->min_temp_c !== null ? number_format((float) $run->min_temp_c, 1) : '—' }} to {{ $run->max_temp_c !== null ? number_format((float) $run->max_temp_c, 1) : '—' }} °C
                        </div>
                        <button class="btn btn-danger btn-sm mt-2 btn-record" data-dryer="{{ $d->id }}" data-code="{{ $d->dryer_code }}"><i class="fas fa-plus mr-1"></i> Record Reading</button>
                    </div>
                </div>
            </div>
        @empty
            <div class="col-12"><div class="alert alert-light border">No dryer is running right now.</div></div>
        @endforelse
    </div>
    @if($cards->isNotEmpty())<div class="small text-muted mb-3">{{ $idleCount }} other active dryer(s) are idle.</div>@endif

    <div class="card shadow-sm border-0 mb-3">
        <div class="card-header py-2 bg-transparent border-bottom"><h6 class="mb-0 font-weight-bold">Latest Readings</h6></div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-sm mb-0" style="font-size:.85rem;">
                    <thead class="thead-light"><tr><th>Time</th><th>Dryer</th><th>Batch</th><th class="text-right">°C</th><th>Recorded by</th><th>Note</th></tr></thead>
                    <tbody>
                        @forelse($recent as $r)
                            <tr class="{{ $r->is_out_of_range ? 'table-danger' : '' }}">
                                <td>{{ $r->recorded_at->format('Y-m-d H:i') }}</td>
                                <td>{{ $r->dryer->dryer_code ?? '—' }}</td>
                                <td>{{ $r->dryingRun->productionBatch->batch_no ?? '—' }}</td>
                                <td class="text-right font-weight-bold">{{ number_format((float) $r->temperature_c, 1) }} @if($r->is_out_of_range)<i class="fas fa-exclamation-triangle text-danger"></i>@endif</td>
                                <td>{{ $r->employee->name ?? '—' }}</td>
                                <td>{{ $r->notes }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="text-center text-muted py-3">No readings yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
$(function () {
    var csrf = $('meta[name="csrf-token"]').attr('content'), employees = @json($employees), me = @json($myEmployeeId);
    function esc(s) { return $('<div>').text(s).html(); }

    $(document).on('click', '.btn-record', function () {
        var dryer = $(this).data('dryer'), code = $(this).data('code');
        Swal.fire({
            title: 'Reading for ' + code, showCancelButton: true, confirmButtonColor: '#dc3545', confirmButtonText: 'Save reading',
            html: '<div class="text-left small">' +
                '<label class="mb-0">Temperature (°C)</label><input id="tTemp" type="number" step="0.1" class="swal2-input mx-0 mt-1 mb-2 w-100">' +
                '<label class="mb-0">Recorded by</label><select id="tEmp" class="swal2-select w-100 mx-0 mt-1 mb-2"><option value="">Select…</option>' +
                employees.map(function (x) { return '<option value="' + x.id + '"' + (x.id === me ? ' selected' : '') + '>' + esc(x.name) + '</option>'; }).join('') + '</select>' +
                '<label class="mb-0">Note (optional)</label><input id="tNote" type="text" maxlength="500" class="swal2-input mx-0 mt-1 w-100"></div>',
            preConfirm: function () {
                var t = parseFloat($('#tTemp').val()), e = $('#tEmp').val();
                if (isNaN(t) || !e) { Swal.showValidationMessage('Enter the temperature and who recorded it.'); return false; }
                return { dryer_id: dryer, temperature_c: t, recorded_by_employee_id: e, notes: $('#tNote').val() };
            }
        }).then(function (r) {
            if (!r.isConfirmed) return;
            $.ajax({
                url: @json(route('production.temperature.store')), type: 'POST', data: r.value, headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json' },
                success: function (res) {
                    Swal.fire({ icon: res.out_of_range ? 'warning' : 'success', title: res.out_of_range ? 'Out of range' : 'Saved', text: res.message, timer: res.out_of_range ? 3500 : 1200, showConfirmButton: false });
                    setTimeout(function () { location.reload(); }, res.out_of_range ? 3600 : 1300);
                },
                error: function (xhr) {
                    var errors = xhr.responseJSON && xhr.responseJSON.errors;
                    Swal.fire({ icon: 'error', title: 'Not saved', text: errors ? Object.values(errors)[0][0] : ((xhr.responseJSON && xhr.responseJSON.message) || 'Request failed.') });
                }
            });
        });
    });

    // Refresh the board every minute, unless a dialog is open.
    setInterval(function () {
        if (Swal.isVisible()) return;
        $('#tempBoard').load(location.href + ' #tempBoard > *');
    }, 60000);
});
</script>
@endpush
