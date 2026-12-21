<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <title>{{ $vi->inspection_number }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #222; }
        h1 { font-size: 18px; margin: 0; color: #1e6b2a; }
        h2 { font-size: 13px; margin: 14px 0 4px 0; border-bottom: 1px solid #1e6b2a; padding-bottom: 2px; }
        .muted { color: #666; }
        table { width: 100%; border-collapse: collapse; }
        .details td { padding: 4px 6px; border: 1px solid #ccc; }
        .details .label { background: #f1f3f5; width: 18%; font-weight: bold; }
        .check th { background: #e9ecef; text-align: left; padding: 5px; border: 1px solid #bbb; }
        .check td { padding: 4px 5px; border: 1px solid #ccc; }
        .c { text-align: center; }
        .yes { color: #1e7e34; font-weight: bold; }
        .no  { color: #c00; font-weight: bold; }
        .result { padding: 3px 10px; font-weight: bold; color: #fff; }
        .sign { margin-top: 45px; }
        .sign td { width: 33%; text-align: center; padding-top: 4px; }
        .line { border-top: 1px solid #333; margin: 0 20px; padding-top: 3px; }
    </style>
</head>
<body>
    @php
        $resultColors = ['passed' => '#28a745', 'conditional' => '#e0a800', 'rejected' => '#dc3545'];
        $resultLabel  = \App\Models\VehicleInspection::RESULT_LABELS[$vi->overall_result][0] ?? $vi->overall_result;
        $resultColor  = $resultColors[$vi->overall_result] ?? '#6c757d';
    @endphp

    <table>
        <tr>
            <td>
                <h1>Mico Ceylon Organics</h1>
                <div class="muted">Vehicle Inspection Report</div>
            </td>
            <td style="text-align:right">
                <div style="font-size:15px;font-weight:bold">{{ $vi->inspection_number }}</div>
                <span class="result" style="background: {{ $resultColor }}">{{ $resultLabel }}</span>
            </td>
        </tr>
    </table>

    <h2>Inspection Details</h2>
    <table class="details">
        <tr>
            <td class="label">Inspection Date</td><td>{{ $vi->inspection_date->format('Y-m-d') }}</td>
            <td class="label">Vehicle Number</td><td>{{ $vi->vehicle_number }}</td>
        </tr>
        <tr>
            <td class="label">Driver</td><td>{{ $vi->driver_name ?? '-' }}</td>
            <td class="label">Driver Contact</td><td>{{ $vi->driver_contact ?? '-' }}</td>
        </tr>
        <tr>
            <td class="label">Supplier</td><td>{{ $vi->supplier->name ?? '-' }}</td>
            <td class="label">Inspected By</td><td>{{ $vi->inspector->name ?? '-' }}</td>
        </tr>
        <tr>
            <td class="label">Purchase Order</td><td>{{ $vi->purchaseOrder->po_number ?? '-' }}</td>
            <td class="label">Linked GRN</td><td>{{ $vi->grn->grn_number ?? '-' }}</td>
        </tr>
    </table>

    <h2>Vehicle Inspection Check List
        <span style="font-weight:normal;font-size:11px">
            &nbsp;({{ $vi->yesCount() }} / {{ $results->count() }} compliant)
        </span>
    </h2>
    <table class="check">
        <thead>
            <tr>
                <th style="width:30px">#</th>
                <th>Checklist Item</th>
                <th class="c" style="width:45px">Yes</th>
                <th class="c" style="width:45px">No</th>
                <th>Comments</th>
            </tr>
        </thead>
        <tbody>
            @foreach($results as $i => $r)
                <tr>
                    <td>{{ $i + 1 }}</td>
                    <td>{{ $r->checklistItem->name ?? '-' }}</td>
                    <td class="c yes">{{ $r->is_compliant ? '✓' : '' }}</td>
                    <td class="c no">{{ $r->is_compliant ? '' : '✗' }}</td>
                    <td>{{ $r->comments ?? '-' }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <h2>General Remarks</h2>
    <div>{!! nl2br(e($vi->general_remarks ?: '-')) !!}</div>

    <table class="sign">
        <tr>
            <td><div class="line">Inspected By</div></td>
            <td><div class="line">Received By</div></td>
            <td><div class="line">Approved By</div></td>
        </tr>
    </table>

    <div class="muted" style="margin-top:20px;font-size:9px">
        Printed on {{ $printedAt }} by {{ $printedBy }}
    </div>
</body>
</html>