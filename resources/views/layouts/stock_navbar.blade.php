@php
    $tabs = [
        ['label' => 'Current Stock', 'route' => 'stock.index',              'match' => ['stock.index', 'stock.item.*']],
        ['label' => 'Stock Batches', 'route' => 'stock.batches.index',      'match' => 'stock.batches.*'],
        ['label' => 'Stock Ledger',  'route' => 'stock.transactions.index', 'match' => 'stock.transactions.*'],
    ];
@endphp
<div style="white-space: nowrap; overflow-x: auto; flex-wrap: nowrap !important; border-bottom: 1px solid #e2e8f0; padding: 0 4px; margin-bottom: 16px;">
    @foreach($tabs as $tab)
        @php $active = request()->routeIs($tab['match']); @endphp
        <a href="{{ route($tab['route']) }}"
           class="d-inline-flex align-items-center px-3 py-2 mr-1 small font-weight-{{ $active ? '700' : '500' }}"
           style="color: {{ $active ? 'var(--primary)' : '#64748b' }};
                  border-bottom: 3px solid {{ $active ? 'var(--primary)' : 'transparent' }};
                  text-decoration: none; border-radius: 0; white-space: nowrap;">
            {{ $tab['label'] }}
        </a>
    @endforeach
</div>
