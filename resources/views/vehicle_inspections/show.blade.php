@extends('layouts.app')
@section('title', $vi->inspection_number . ' — Vehicle Inspection')

@section('content')
<div class="page-header d-flex align-items-center justify-content-between">
    <div>
        <h1><i class="fas fa-clipboard-list mr-2 text-info"></i>{{ $vi->inspection_number }} <span class="badge badge-dark">{{ $vi->vehicle_number }}</span> {!! $vi->result_badge !!}</h1>
        <small class="text-muted">Inspected {{ $vi->inspection_date->format('Y-m-d') }} by {{ $vi->inspector->name ?? '—' }}</small>
    </div>
    <div>
        <a href="{{ route('vehicle-inspections.edit', $vi->id) }}" class="btn btn-info btn-sm mr-1"><i class="fas fa-edit mr-1"></i> Edit</a>
        <a href="{{ route('vehicle-inspections.index') }}" class="btn btn-outline-secondary btn-sm"><i class="fas fa-arrow-left mr-1"></i> Back</a>
    </div>
</div>

<div class="row">
    <div class="col-lg-8">
        <div class="card shadow-sm border-0 mb-3">
            <div class="card-header py-2 bg-transparent border-bottom d-flex justify-content-between align-items-center">
                <h6 class="mb-0 font-weight-bold">Vehicle Inspection Check List</h6>
                <span class="small font-weight-bold text-success">{{ $vi->yesCount() }} / {{ $vi->results->count() }} Compliant</span>
            </div>
            <div class="card-body p-0">
                <table class="table table-sm table-bordered mb-0" style="font-size:.875rem;">
                    <thead class="thead-light">
                        <tr><th style="width:45px">#</th><th>Checklist Item</th><th class="text-center" style="width:70px">Yes</th><th class="text-center" style="width:70px">No</th><th>Comments</th></tr>
                    </thead>
                    <tbody>
                        @foreach($vi->results->sortBy(fn($r) => $r->checklistItem->sort_order ?? 0)->values() as $idx => $r)
                        <tr>
                            <td class="text-muted">{{ $idx + 1 }}</td>
                            <td class="font-weight-bold">{{ $r->checklistItem->name ?? '—' }}</td>
                            <td class="text-center">@if($r->is_compliant)<i class="fas fa-check text-success"></i>@endif</td>
                            <td class="text-center">@if(!$r->is_compliant)<i class="fas fa-times text-danger"></i>@endif</td>
                            <td>{{ $r->comments ?? '—' }}</td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        <div class="card shadow-sm border-0 mb-3">
            <div class="card-header py-2 bg-transparent border-bottom"><h6 class="mb-0 font-weight-bold">Recent Activity</h6></div>
            <div class="card-body p-0">
                <table class="table table-sm mb-0" style="font-size:.85rem;">
                    <tbody>
                        @forelse($activities as $a)
                        <tr>
                            <td style="width:150px" class="text-muted">{{ $a->created_at->format('Y-m-d H:i') }}</td>
                            <td>{{ $a->description }}</td>
                            <td class="text-muted text-right">{{ $a->causer->name ?? 'System' }}</td>
                        </tr>
                        @empty
                        <tr><td class="text-center text-muted py-3">No activity recorded.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="col-lg-4">
        <div class="card shadow-sm border-0 mb-3">
            <div class="card-header py-2 bg-transparent border-bottom"><h6 class="mb-0 font-weight-bold">Inspection Details</h6></div>
            <div class="card-body small">
                <div class="mb-2"><span class="text-muted d-block">Vehicle Number</span><strong>{{ $vi->vehicle_number }}</strong></div>
                <div class="mb-2"><span class="text-muted d-block">Driver</span><strong>{{ $vi->driver_name ?? '—' }}</strong> {{ $vi->driver_contact ? '(' . $vi->driver_contact . ')' : '' }}</div>
                <div class="mb-2"><span class="text-muted d-block">Supplier</span><strong>{{ $vi->supplier->name ?? '—' }}</strong></div>
                <div class="mb-2"><span class="text-muted d-block">Purchase Order</span>@if($vi->purchaseOrder)<a href="{{ route('purchase-orders.show', $vi->purchase_order_id) }}">{{ $vi->purchaseOrder->po_number }}</a>@else — @endif</div>
                <div class="mb-2"><span class="text-muted d-block">Linked GRN</span>@if($vi->grn)<a href="{{ route('grns.show', $vi->grn_id) }}">{{ $vi->grn->grn_number }}</a>@else — @endif</div>
                <div><span class="text-muted d-block">General Remarks</span>{!! nl2br(e($vi->general_remarks ?: '—')) !!}</div>
            </div>
        </div>
    </div>
</div>
@endsection
