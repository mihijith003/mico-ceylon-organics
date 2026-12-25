<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
<style>
    body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #222; }
    h2 { margin: 0 0 2px; } h4 { margin: 14px 0 4px; }
    table { width: 100%; border-collapse: collapse; }
    th, td { border: 1px solid #999; padding: 4px 6px; text-align: left; }
    th { background: #eee; }
    .bad { color: #b00; font-weight: bold; }
</style>
</head>
<body>
    <h2>Mico Ceylon Organics: Dryer Report</h2>
    <div>Batch: <strong>{{ $batch->batch_no }}</strong> &nbsp; Product: {{ $batch->productionOrder->item->name ?? '-' }} &nbsp; Printed: {{ now()->format('Y-m-d H:i') }}</div>

    @forelse($runs as $run)
        <h4>{{ $run->dryer->dryer_code ?? '-' }} ({{ ucfirst($run->status) }})</h4>
        <table>
            <tr><th>Loaded at</th><th>Loaded by</th><th>Weight in (kg)</th><th>Unloaded at</th><th>Dried output (kg)</th></tr>
            <tr>
                <td>{{ $run->loaded_at->format('Y-m-d H:i') }}</td>
                <td>{{ $run->loadedBy->name ?? '-' }}</td>
                <td>{{ number_format((float) $run->loaded_qty, 3) }}</td>
                <td>{{ $run->unloaded_at?->format('Y-m-d H:i') ?? '-' }}</td>
                <td>{{ $run->dried_qty_out === null ? 'Pending' : number_format((float) $run->dried_qty_out, 3) }}</td>
            </tr>
        </table>
        <table style="margin-top:4px">
            <tr><th>Reading time</th><th>Temperature (°C)</th><th>Recorded by</th><th>Note</th></tr>
            @forelse($run->temperatureLogs as $log)
                <tr>
                    <td>{{ $log->recorded_at->format('Y-m-d H:i') }}</td>
                    <td class="{{ $log->is_out_of_range ? 'bad' : '' }}">{{ $log->temperature_c }}{{ $log->is_out_of_range ? ' (out of range)' : '' }}</td>
                    <td>{{ $log->employee->name ?? '-' }}</td>
                    <td>{{ $log->notes }}</td>
                </tr>
            @empty
                <tr><td colspan="4">No readings recorded.</td></tr>
            @endforelse
        </table>
    @empty
        <p>No dryer loads for this batch.</p>
    @endforelse

    <h4>Total weight in: {{ number_format((float) $runs->sum('loaded_qty'), 3) }} kg &nbsp; Total dried output so far: {{ number_format((float) $runs->sum('dried_qty_out'), 3) }} kg</h4>
</body>
</html>