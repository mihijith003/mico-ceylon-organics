{{-- Line items table. Expects $products, $showPrice, optional $order. Rows come from old input, else the saved order. --}}
@php
    $rows = old('lines');
    if ($rows === null && ! empty($order)) {
        $rows = $order->items->map(fn ($l) => [
            'item_id' => $l->item_id, 'qty_ordered' => (float) $l->qty_ordered,
            'unit_price' => $l->unit_price === null ? '' : (float) $l->unit_price, 'remarks' => $l->remarks,
        ])->all();
    }
    $rows = array_values($rows ?? []);
    $catalog = $products->map(fn ($p) => [
        'id' => $p->id, 'label' => $p->item_code . ' — ' . $p->name, 'uom' => $p->uom->code ?? '', 'price' => (float) $p->selling_price,
    ])->values();
@endphp

<div class="card shadow-sm border-0 mb-3">
    <div class="card-header py-2 bg-transparent border-bottom d-flex justify-content-between align-items-center">
        <h6 class="mb-0 font-weight-bold">Products</h6>
        <button type="button" class="btn btn-outline-info btn-sm" id="btnAddLine"><i class="fas fa-plus mr-1"></i> Add Product</button>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-sm mb-0" id="linesTable" style="font-size:.875rem;">
                <thead class="thead-light">
                    <tr>
                        <th style="min-width:260px">Product</th>
                        <th style="width:150px" class="text-right">Quantity (kg)</th>
                        @if($showPrice)<th style="width:150px" class="text-right">Unit Price (Rs.)</th>@endif
                        <th>Remarks</th>
                        <th style="width:50px"></th>
                    </tr>
                </thead>
                <tbody></tbody>
            </table>
        </div>
        @if($products->isEmpty())
            <div class="alert alert-warning small m-3 mb-3">No products are available to order yet.</div>
        @endif
    </div>
</div>

@push('scripts')
<script>
$(function () {
    var catalog = @json($catalog), initial = @json($rows), showPrice = @json($showPrice), idx = 0;
    var $body = $('#linesTable tbody');

    function addLine(data) {
        data = data || {};
        var i = idx++;
        var $select = $('<select class="form-control form-control-sm line-item" required style="width:100%"></select>')
            .attr('name', 'lines[' + i + '][item_id]').append('<option value="">— Select product —</option>');
        catalog.forEach(function (p) { $select.append($('<option>').val(p.id).text(p.label).attr('data-price', p.price)); });
        $select.val(data.item_id || '');

        var $row = $('<tr>');
        $row.append($('<td>').append($select));
        $row.append($('<td>').append($('<input type="number" step="0.001" min="0.001" class="form-control form-control-sm text-right" required>')
            .attr('name', 'lines[' + i + '][qty_ordered]').val(data.qty_ordered || '')));
        if (showPrice) {
            $row.append($('<td>').append($('<input type="number" step="0.0001" min="0" class="form-control form-control-sm text-right line-price">')
                .attr('name', 'lines[' + i + '][unit_price]').val(data.unit_price === undefined ? '' : data.unit_price)));
        }
        $row.append($('<td>').append($('<input type="text" maxlength="500" class="form-control form-control-sm">')
            .attr('name', 'lines[' + i + '][remarks]').val(data.remarks || '')));
        $row.append($('<td class="text-center">').append('<button type="button" class="btn btn-outline-danger btn-sm btn-remove-line" title="Remove"><i class="fas fa-times"></i></button>'));
        $body.append($row);

        $select.select2({ theme: 'bootstrap4', width: '100%' });
    }

    $('#btnAddLine').on('click', function () { addLine(); });
    $(document).on('click', '.btn-remove-line', function () { $(this).closest('tr').remove(); });
    // Suggest the catalogue price when a product is picked and no price has been typed.
    $(document).on('change', '.line-item', function () {
        var $price = $(this).closest('tr').find('.line-price');
        if ($price.length && $price.val() === '') {
            var price = parseFloat($(this).find('option:selected').attr('data-price'));
            if (price > 0) $price.val(price);
        }
    });

    (initial.length ? initial : [{}]).forEach(addLine);
});
</script>
@endpush
