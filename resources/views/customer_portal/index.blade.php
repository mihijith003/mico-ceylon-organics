@extends('layouts.app')
@section('title', 'Customer Portal')

@section('content')
<div class="page-header d-flex align-items-center justify-content-between">
    <h1><i class="fas fa-store mr-2 text-primary"></i>Welcome, {{ auth()->user()->name }}</h1>
    @if($customer && $customer->status)
        <a href="{{ route('customer.orders.create') }}" class="btn btn-success btn-sm px-3 font-weight-bold shadow-sm"><i class="fas fa-plus mr-1"></i> Place an Order</a>
    @endif
</div>

@if(! $customer)
    <div class="alert alert-warning">Your login is not linked to a customer account yet. Please contact us to finish setting it up.</div>
@else
    @unless($customer->status)
        <div class="alert alert-warning">Your customer account is inactive, so you cannot place new orders. Please contact us.</div>
    @endunless
    <p class="text-muted">{{ $customer->customer_code }} — {{ $customer->name }}</p>

    <div class="row mb-3">
        <div class="col-md-4 mb-2"><x-stat-card title="Open Orders" :value="$stats['open']" icon="fas fa-clipboard-list" color="info" /></div>
        <div class="col-md-4 mb-2"><x-stat-card title="In Production" :value="$stats['in_production']" icon="fas fa-industry" color="warning" /></div>
        <div class="col-md-4 mb-2"><x-stat-card title="Completed" :value="$stats['completed']" icon="fas fa-flag-checkered" color="success" /></div>
    </div>

    <div class="card shadow-sm border-0">
        <div class="card-header py-2 bg-transparent border-bottom d-flex justify-content-between">
            <h6 class="mb-0 font-weight-bold">Recent Orders</h6>
            <a href="{{ route('customer.orders.index') }}" class="small">View all</a>
        </div>
        <div class="card-body p-0">
            <table class="table table-sm mb-0" style="font-size:.9rem;">
                <tbody>
                    @forelse($recent as $o)
                        @php
                            $ordered = (float) $o->items_sum_qty_ordered; $produced = (float) $o->items_sum_qty_produced;
                            $pct = $ordered > 0 ? (int) min(100, floor($produced / $ordered * 100)) : 0;
                        @endphp
                        <tr>
                            <td><a href="{{ route('customer.orders.show', $o->id) }}" class="font-weight-bold">{{ $o->so_number }}</a></td>
                            <td>{{ $o->order_date->format('Y-m-d') }}</td>
                            <td>{{ number_format($ordered, 3) }} kg</td>
                            <td style="width:160px"><div class="progress" style="height:12px"><div class="progress-bar bg-success" style="width:{{ $pct }}%"></div></div></td>
                            <td class="text-right">{!! $o->status_badge !!}</td>
                        </tr>
                    @empty
                        <tr><td class="text-center text-muted py-4">You have not placed any orders yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endif
@endsection
