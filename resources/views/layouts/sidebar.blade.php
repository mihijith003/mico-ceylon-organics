@php
    $items = [
        ['label' => 'Dashboard',            'icon' => 'fas fa-tachometer-alt',      'url' => route('master.dashboard'),              'active' => request()->routeIs('master.dashboard')],
        ['label' => 'Master Files',         'icon' => 'fas fa-database',            'url' => route('master.items.index'),            'active' => request()->routeIs(['master.items.*', 'master.item-categories.*', 'master.uoms.*', 'master.storage-locations.*', 'master.inspection-checklist.*', 'master.employees.*', 'master.cut-shapes.*', 'master.dryers.*'])],
        ['label' => 'Suppliers',            'icon' => 'fas fa-truck',               'url' => route('master.suppliers.index'),        'active' => request()->routeIs('master.suppliers.*')],
        ['label' => 'Customers',            'icon' => 'fas fa-users',               'url' => route('master.customers.index'),        'active' => request()->routeIs('master.customers.*')],
        ['label' => 'Purchase Orders',      'icon' => 'fas fa-file-invoice-dollar', 'url' => route('purchase-orders.index'),         'active' => request()->routeIs('purchase-orders.*')],
        ['label' => 'Goods Received (GRN)', 'icon' => 'fas fa-truck-loading',       'url' => route('grns.index'),                    'active' => request()->routeIs('grns.*')],
        ['label' => 'Vehicle Inspections',  'icon' => 'fas fa-clipboard-list',      'url' => route('vehicle-inspections.index'),     'active' => request()->routeIs('vehicle-inspections.*')],
        ['label' => 'Stock',                'icon' => 'fas fa-boxes',               'url' => route('stock.index'),                   'active' => request()->routeIs('stock.*')],
        ['label' => 'Production',           'icon' => 'fas fa-industry',            'url' => route('production-orders.index'),       'active' => request()->routeIs(['production-orders.*', 'daily-batches.*', 'sales-orders.*', 'production.*'])],
        ['label' => 'Users',                'icon' => 'fas fa-users-cog',           'url' => route('master.users.index'),            'active' => request()->routeIs('master.users.*')],
    ];

    // Everyone else gets only their own area.
    $user = auth()->user();
    if (! $user->hasRole('Admin')) {
        [$label, $icon, $match] = match ($user->homeRoute()) {
            'production.home'    => ['Production', 'fas fa-industry', 'production.*'],
            'customer.dashboard' => ['My Portal', 'fas fa-store', 'customer.*'],
            'supplier.dashboard' => ['My Portal', 'fas fa-truck', 'supplier.*'],
            default              => ['Dashboard', 'fas fa-tachometer-alt', 'master.dashboard'],
        };
        $items = [['label' => $label, 'icon' => $icon, 'url' => route($user->homeRoute()), 'active' => request()->routeIs($match)]];
        if ($user->hasRole('Customer')) {
            $items = [
                ['label' => 'My Portal', 'icon' => 'fas fa-store', 'url' => route('customer.dashboard'), 'active' => request()->routeIs('customer.dashboard')],
                ['label' => 'My Orders', 'icon' => 'fas fa-clipboard-list', 'url' => route('customer.orders.index'), 'active' => request()->routeIs('customer.orders.*')],
            ];
        }
    }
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