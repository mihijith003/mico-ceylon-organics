@extends('layouts.app')
@section('title', $item->item_code . ' — Item Details')

@section('content')
@include('layouts.master_navbar')

<div class="page-header d-flex align-items-center justify-content-between">
    <div>
        <h1><i class="fas fa-boxes mr-2 text-info"></i>{{ $item->name }}</h1>
        <small class="text-muted">{{ $item->item_code }}</small>
    </div>
    <div>
        <a href="{{ route('master.items.edit', $item) }}" class="btn btn-info btn-sm mr-2">
            <i class="fas fa-edit mr-1"></i> Edit
        </a>
        <a href="{{ route('master.items.index') }}" class="btn btn-outline-secondary btn-sm">
            <i class="fas fa-arrow-left mr-1"></i> Back
        </a>
    </div>
</div>

<div class="row">
    <div class="col-lg-8">
        <div class="card shadow-sm border-0 mb-3">
            <div class="card-header py-2 bg-transparent border-bottom d-flex align-items-center justify-content-between">
                <h6 class="mb-0 font-weight-bold">Item Details</h6>
                <span class="badge badge-{{ $item->status ? 'success' : 'secondary' }} badge-pill">
                    {{ $item->status ? 'Active' : 'Inactive' }}
                </span>
            </div>
            <div class="card-body">
                <div class="row">
                    @php
                        $typeLabels = ['raw_fruit' => 'Raw Fruit', 'finished_product' => 'Finished Product', 'packaging' => 'Packaging'];
                    @endphp
                    <div class="col-md-6 mb-3">
                        <small class="text-muted d-block">Item Code</small>
                        <strong>{{ $item->item_code }}</strong>
                    </div>
                    <div class="col-md-6 mb-3">
                        <small class="text-muted d-block">Item Type</small>
                        <strong>{{ $typeLabels[$item->item_type] ?? $item->item_type }}</strong>
                    </div>
                    <div class="col-md-6 mb-3">
                        <small class="text-muted d-block">Category</small>
                        <span>{{ $item->category?->name ?? '—' }}</span>
                    </div>
                    <div class="col-md-6 mb-3">
                        <small class="text-muted d-block">Unit of Measure</small>
                        <span>{{ $item->uom?->code }} — {{ $item->uom?->name }}</span>
                    </div>
                    <div class="col-md-6 mb-3">
                        <small class="text-muted d-block">Fruit Variety</small>
                        <span>{{ $item->fruit_variety ?: '—' }}</span>
                    </div>
                    <div class="col-md-6 mb-3">
                        <small class="text-muted d-block">Shelf Life</small>
                        <span>{{ $item->shelf_life_days ? $item->shelf_life_days . ' days' : '—' }}</span>
                    </div>
                    @if($item->item_type === 'finished_product')
                    <div class="col-md-6 mb-3">
                        <small class="text-muted d-block">Source Fruit</small>
                        <span>{{ $item->sourceItem?->name ?? '—' }}</span>
                    </div>
                    <div class="col-md-6 mb-3">
                        <small class="text-muted d-block">Yield Ratio</small>
                        <span>{{ $item->yield_ratio ? (float) $item->yield_ratio . ' kg raw per 1 kg' : '—' }}</span>
                    </div>
                    @unless($item->isProducible())
                    <div class="col-12 mb-3">
                        <div class="alert alert-warning py-2 px-3 small mb-0">This product cannot be produced yet: it needs a source fruit, a yield ratio and the unit KG.</div>
                    </div>
                    @endunless
                    @endif
                    @if($item->description)
                    <div class="col-12 mb-3">
                        <small class="text-muted d-block">Description</small>
                        <span>{{ $item->description }}</span>
                    </div>
                    @endif
                </div>
            </div>
        </div>

        @if($item->supplierItems->count())
        <div class="card shadow-sm border-0 mb-3">
            <div class="card-header py-2 bg-transparent border-bottom">
                <h6 class="mb-0 font-weight-bold">Linked Suppliers ({{ $item->supplierItems->count() }})</h6>
            </div>
            <div class="card-body p-0">
                <table class="table table-sm table-hover mb-0" style="font-size:.875rem;">
                    <thead class="thead-light">
                        <tr>
                            <th>Supplier</th>
                            <th class="text-right">Last Price</th>
                            <th class="text-center">Lead Time</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($item->supplierItems as $si)
                        <tr>
                            <td>{{ $si->supplier->name }}</td>
                            <td class="text-right">Rs. {{ number_format($si->last_price, 4) }}</td>
                            <td class="text-center">{{ $si->lead_time_days }} days</td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
        @endif
    </div>

    <div class="col-lg-4">
        <div class="card shadow-sm border-0 mb-3">
            <div class="card-header py-2 bg-transparent border-bottom">
                <h6 class="mb-0 font-weight-bold">Pricing & Stock</h6>
            </div>
            <div class="card-body">
                <div class="mb-3">
                    <small class="text-muted d-block">Standard Cost</small>
                    <strong>Rs. {{ number_format($item->standard_cost, 4) }}</strong>
                </div>
                <div class="mb-3">
                    <small class="text-muted d-block">Selling Price</small>
                    <strong>Rs. {{ number_format($item->selling_price, 4) }}</strong>
                </div>
                <div class="mb-3">
                    <small class="text-muted d-block">Reorder Level</small>
                    <strong>{{ number_format($item->reorder_level, 3) }} {{ $item->uom?->code }}</strong>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
