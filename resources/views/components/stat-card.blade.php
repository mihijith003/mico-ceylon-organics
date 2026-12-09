@props(['title', 'value', 'icon' => 'fas fa-chart-bar', 'color' => 'primary', 'empty' => false])

<div class="card border-0 shadow-sm border-left-{{ $color }} h-100 py-1">
    <div class="card-body py-2 px-3">
        <div class="d-flex align-items-center justify-content-between">
            <div>
                <div class="text-xs font-weight-bold text-{{ $color }} text-uppercase mb-1" style="font-size: 0.72rem; letter-spacing: .05em;">{{ $title }}</div>
                @if($empty)
                    <div class="h5 mb-0 font-weight-bold text-muted">—</div>
                @else
                    <div class="h5 mb-0 font-weight-bold text-gray-800">{{ $value }}</div>
                @endif
            </div>
            <div class="text-{{ $color }}" style="font-size: 1.6rem; opacity: .2;">
                <i class="{{ $icon }}"></i>
            </div>
        </div>
    </div>
</div>
