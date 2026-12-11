@php
    $items = [
        ['label' => 'Dashboard',            'icon' => 'fas fa-tachometer-alt',      'url' => route('master.dashboard'),              'active' => request()->routeIs('master.dashboard')],
        ['label' => 'Items',                'icon' => 'fas fa-boxes',               'url' => route('master.items.index'),            'active' => request()->routeIs('master.items.*')],
        ['label' => 'Item Categories',      'icon' => 'fas fa-tags',                'url' => route('master.item-categories.index'),  'active' => request()->routeIs('master.item-categories.*')],
        ['label' => 'Suppliers',            'icon' => 'fas fa-truck',               'url' => route('master.suppliers.index'),        'active' => request()->routeIs('master.suppliers.*')],
        ['label' => 'Customers',            'icon' => 'fas fa-users',               'url' => route('master.customers.index'),        'active' => request()->routeIs('master.customers.*')],
        ['label' => 'UOM',                  'icon' => 'fas fa-ruler',               'url' => route('master.uoms.index'),             'active' => request()->routeIs('master.uoms.*')],
        ['label' => 'Storage Locations',    'icon' => 'fas fa-warehouse',           'url' => route('master.storage-locations.index'),'active' => request()->routeIs('master.storage-locations.*')],
        ['label' => 'Purchase Orders',      'icon' => 'fas fa-file-invoice-dollar', 'url' => route('purchase-orders.index'),         'active' => request()->routeIs('purchase-orders.*')],
        ['label' => 'Goods Received (GRN)', 'icon' => 'fas fa-truck-loading',       'url' => route('grns.index'),                    'active' => request()->routeIs('grns.*')],
        ['label' => 'Vehicle Inspections',  'icon' => 'fas fa-clipboard-list',      'url' => route('vehicle-inspections.index'),     'active' => request()->routeIs('vehicle-inspections.*')],
        ['label' => 'Current Stock',        'icon' => 'fas fa-boxes',               'url' => route('stock.index'),                   'active' => request()->routeIs('stock.index') || request()->routeIs('stock.item.*')],
        ['label' => 'Stock Batches',        'icon' => 'fas fa-layer-group',         'url' => route('stock.batches.index'),           'active' => request()->routeIs('stock.batches.*')],
        ['label' => 'Stock Ledger',         'icon' => 'fas fa-history',             'url' => route('stock.transactions.index'),      'active' => request()->routeIs('stock.transactions.*')],
        ['label' => 'Daily Fruit Batches',  'icon' => 'fas fa-calendar-day',        'url' => route('daily-batches.index'),           'active' => request()->routeIs('daily-batches.*')],
        ['label' => 'Production & Costing', 'icon' => 'fas fa-industry',            'url' => route('production-orders.index'),       'active' => request()->routeIs('production-orders.*')],
        ['label' => 'Users',                'icon' => 'fas fa-users-cog',           'url' => route('master.users.index'),            'active' => request()->routeIs('master.users.*')],
    ];
@endphp

<div class="sidebar-backdrop" :class="mobileSidebarOpen ? 'show' : ''" @click="mobileSidebarOpen = false"></div>

<div class="sidebar" id="sidebar" :class="mobileSidebarOpen ? 'mobile-open' : ''">
    <nav aria-label="Main navigation">
        <ul class="nav-list">
            @foreach($items as $item)
                <li class="{{ $item['active'] ? 'active' : '' }}">
                    <a href="{{ $item['url'] }}" @if($item['active']) aria-current="page" @endif>
                        <i class="{{ $item['icon'] }}" aria-hidden="true"></i>
                        <span class="nav-label">{{ $item['label'] }}</span>
                    </a>
                </li>
            @endforeach
        </ul>
    </nav>
</div>