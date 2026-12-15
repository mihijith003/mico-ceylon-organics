@extends('layouts.app')
@section('title', $order->so_number . ' — My Order')

@section('content')
<div class="page-header d-flex align-items-center justify-content-between">
    <div>
        <h1><i class="fas fa-clipboard-list mr-2 text-primary"></i>{{ $order->so_number }} {!! $order->status_badge !!}</h1>
        <small class="text-muted">Ordered {{ $order->order_date->format('Y-m-d') }}@if($order->required_date) · required by {{ $order->required_date->format('Y-m-d') }}@endif</small>
    </div>
    <div>
        @can('manage', $order)
            @if($order->isEditable())
                <a href="{{ route('customer.orders.edit', $order->id) }}" class="btn btn-info btn-sm mr-1"><i class="fas fa-edit mr-1"></i> Edit</a>
                <button class="btn btn-success btn-sm mr-1 btn-order-action" data-action="submit" data-title="Send {{ $order->so_number }} for approval?" data-text="You will not be able to edit it afterwards." data-color="#28a745"><i class="fas fa-paper-plane mr-1"></i> Send for Approval</button>
            @endif
            @if(in_array($order->status, ['draft', 'submitted']))
                <button class="btn btn-danger btn-sm mr-1 btn-order-action" data-action="cancel" data-title="Cancel {{ $order->so_number }}?" data-text="This cannot be undone." data-color="#dc3545"><i class="fas fa-times mr-1"></i> Cancel Order</button>
            @endif
        @endcan
        <a href="{{ route('customer.orders.index') }}" class="btn btn-outline-secondary btn-sm"><i class="fas fa-arrow-left mr-1"></i> Back</a>
    </div>
</div>

@if($order->status === 'rejected')
    <div class="alert alert-danger small"><strong>This order was not accepted:</strong> {{ $order->rejected_reason }}</div>
@endif

<div class="card shadow-sm border-0 mb-3">
    <div class="card-header py-2 bg-transparent border-bottom"><h6 class="mb-0 font-weight-bold">Progress</h6></div>
    <div class="card-body">
        <div class="d-flex justify-content-between small mb-1">
            <span>{{ number_format($progress['produced'], 3) }} kg produced of {{ number_format($progress['ordered'], 3) }} kg ordered</span>
            <strong>{{ $progress['percent'] }}%</strong>
        </div>
        <div class="progress" style="height:18px"><div class="progress-bar bg-success" style="width:{{ $progress['percent'] }}%"></div></div>
    </div>
</div>

<div class="card shadow-sm border-0 mb-3">
    <div class="card-header py-2 bg-transparent border-bottom"><h6 class="mb-0 font-weight-bold">Products</h6></div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-sm mb-0" style="font-size:.9rem;">
                <thead class="thead-light"><tr><th>Product</th><th class="text-right">Ordered</th><th class="text-right">Produced</th><th>Remarks</th></tr></thead>
                <tbody>
                    @foreach($order->items as $line)
                        <tr>
                            <td>{{ $line->item->name ?? '—' }}</td>
                            <td class="text-right">{{ number_format($line->qty_ordered, 3) }} {{ $line->uom->code ?? '' }}</td>
                            <td class="text-right">{{ number_format($line->qty_produced, 3) }}</td>
                            <td>{{ $line->remarks }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
</div>

@if($order->notes)
    <div class="card shadow-sm border-0 mb-3"><div class="card-body small"><span class="text-muted d-block">Notes</span>{!! nl2br(e($order->notes)) !!}</div></div>
@endif

<div class="card shadow-sm border-0 mb-3">
    <div class="card-header py-2 bg-transparent border-bottom"><h6 class="mb-0 font-weight-bold">Production Updates</h6></div>
    <div class="card-body p-0">
        <table class="table table-sm mb-0" style="font-size:.9rem;">
            <thead class="thead-light"><tr><th>Date</th><th>Product</th><th class="text-right">Planned (kg)</th><th class="text-right">Produced (kg)</th><th>Status</th></tr></thead>
            <tbody>
                @forelse($updates as $u)
                    <tr>
                        <td>{{ $u['date']->format('Y-m-d') }}</td>
                        <td>{{ $u['product'] }}</td>
                        <td class="text-right">{{ number_format($u['planned'], 3) }}</td>
                        <td class="text-right">{{ $u['produced'] === null ? '—' : number_format($u['produced'], 3) }}</td>
                        <td>{{ $u['status'] }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="text-center text-muted py-4">Production has not been scheduled yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection

@push('scripts')
<script>
$(function () {
    var csrf = $('meta[name="csrf-token"]').attr('content'), base = @json(url('customer/orders/' . $order->id));
    $('.btn-order-action').on('click', function () {
        var b = $(this);
        Swal.fire({ title: b.data('title'), text: b.data('text'), icon: 'question', showCancelButton: true, confirmButtonColor: b.data('color'), confirmButtonText: 'Yes' }).then(function (r) {
            if (!r.isConfirmed) return;
            $.ajax({
                url: base + '/' + b.data('action'), type: 'POST', headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json' },
                success: function (res) {
                    Swal.fire({ icon: 'success', title: 'Done', text: res.message, timer: 1200, showConfirmButton: false });
                    setTimeout(function () { location.reload(); }, 1300);
                },
                error: function (xhr) {
                    Swal.fire({ icon: 'error', title: 'Not allowed', text: (xhr.responseJSON && xhr.responseJSON.message) || 'Request failed.' });
                }
            });
        });
    });
});
</script>
@endpush
