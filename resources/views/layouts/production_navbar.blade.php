@php
    $tabs = [
        ['label' => 'Sales Orders',         'route' => 'sales-orders.index',      'match' => 'sales-orders.*',       'admin' => true],
        ['label' => 'Production Orders',    'route' => 'production.orders.index', 'match' => 'production.orders.*',  'admin' => true],
        ['label' => 'Batches',              'route' => 'production.batches.index', 'match' => 'production.batches.*', 'admin' => false],
        ['label' => 'Cutting',              'route' => 'production.cutting.index', 'match' => 'production.cutting.*', 'admin' => false],
        ['label' => 'Drying',               'route' => 'production.drying.index', 'match' => 'production.drying.*', 'admin' => false],
        ['label' => 'Grading',              'route' => 'production.gradings.index', 'match' => 'production.gradings.*', 'admin' => false],
        ['label' => 'Temperature Log',      'route' => 'production.temperature.index', 'match' => 'production.temperature.*', 'admin' => false],
        ['label' => 'Daily Fruit Batches',  'route' => 'daily-batches.index',     'match' => 'daily-batches.*',      'admin' => true],
    ];
    $isAdmin = auth()->user()?->hasRole('Admin');
    $tabs = array_filter($tabs, fn ($t) => $isAdmin || ! $t['admin']);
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
