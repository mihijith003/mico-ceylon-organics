@php
    $tabs = [
        ['label' => 'Items',             'route' => 'master.items.index',           'match' => 'master.items.*'],
        ['label' => 'Item Categories',   'route' => 'master.item-categories.index', 'match' => 'master.item-categories.*'],
        ['label' => 'Suppliers',         'route' => 'master.suppliers.index',       'match' => 'master.suppliers.*'],
        ['label' => 'Customers',         'route' => 'master.customers.index',       'match' => 'master.customers.*'],
        ['label' => 'UOM',               'route' => 'master.uoms.index',            'match' => 'master.uoms.*'],
        ['label' => 'Storage Locations',   'route' => 'master.storage-locations.index',   'match' => 'master.storage-locations.*'],
        ['label' => 'Inspection Checklist','route' => 'master.inspection-checklist.index','match' => 'master.inspection-checklist.*'],
        ['label' => 'Employees',           'route' => 'master.employees.index',           'match' => 'master.employees.*'],
        ['label' => 'Cut Shapes',          'route' => 'master.cut-shapes.index',          'match' => 'master.cut-shapes.*'],
        ['label' => 'Grades',              'route' => 'master.grades.index',              'match' => 'master.grades.*'],
        ['label' => 'Dryers',              'route' => 'master.dryers.index',              'match' => 'master.dryers.*'],
        ['label' => 'Users',               'route' => 'master.users.index',               'match' => 'master.users.*'],
    ];
@endphp
<div style="white-space: nowrap; overflow-x: auto; flex-wrap: nowrap !important; border-bottom: 1px solid #e2e8f0; padding: 0 4px; margin-bottom: 16px;">
    @foreach($tabs as $tab)
        <a href="{{ route($tab['route']) }}"
           class="d-inline-flex align-items-center px-3 py-2 mr-1 small font-weight-{{ request()->routeIs($tab['match']) ? '700' : '500' }}"
           style="color: {{ request()->routeIs($tab['match']) ? 'var(--primary)' : '#64748b' }};
                  border-bottom: 3px solid {{ request()->routeIs($tab['match']) ? 'var(--primary)' : 'transparent' }};
                  text-decoration: none; border-radius: 0; white-space: nowrap;">
            {{ $tab['label'] }}
        </a>
    @endforeach
</div>
