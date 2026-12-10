@php
    $po = $po ?? null;
    $initialRows = old('items');
    if ($initialRows === null && $po) {
        $initialRows = $po->items->map(fn($i) => [
            'item_id' => $i->item_id, 'uom_id' => $i->uom_id,
            'qty_ordered' => (float) $i->qty_ordered, 'unit_price' => (float) $i->unit_price,
            'tax_rate' => (float) $i->tax_rate, 'remarks' => $i->remarks,
        ])->values()->all();
    }
    $initialRows = array_values($initialRows ?? []);
@endphp

@if($errors->any())
    <div class="alert alert-danger py-2 small">
        <strong>Please fix the following:</strong>
        <ul class="mb-0 pl-3">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
    </div>
@endif

<form id="poForm" method="POST" action="{{ $action }}">
    @csrf
    @if($po) @method('PUT') @endif
    <input type="hidden" name="action" id="formAction" value="draft">

    <div class="card shadow-sm border-0 mb-3">
        <div class="card-header py-2 bg-transparent border-bottom"><h6 class="mb-0 font-weight-bold">Order Details</h6></div>
        <div class="card-body">
            <div class="row">
                <div class="col-md-4 mb-3">
                    <label class="small font-weight-bold">Supplier <span class="text-danger">*</span></label>
                    <select name="supplier_id" id="supplierSelect" class="form-control form-control-sm @error('supplier_id') is-invalid @enderror" required>
                        <option value="">— Select Supplier —</option>
                        @foreach($suppliers as $s)
                            <option value="{{ $s->id }}" {{ old('supplier_id', $po->supplier_id ?? '') == $s->id ? 'selected' : '' }}>{{ $s->name }}</option>
                        @endforeach
                    </select>
                    @error('supplier_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-4 mb-3">
                    <label class="small font-weight-bold">Order Date <span class="text-danger">*</span></label>
                    <input type="date" name="order_date" id="orderDate" class="form-control form-control-sm @error('order_date') is-invalid @enderror"
                        value="{{ old('order_date', $po ? $po->order_date->format('Y-m-d') : now()->format('Y-m-d')) }}" required>
                    @error('order_date')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-4 mb-3">
                    <label class="small font-weight-bold">Expected Delivery Date</label>
                    <input type="date" name="expected_delivery_date" id="expectedDate" class="form-control form-control-sm @error('expected_delivery_date') is-invalid @enderror"
                        value="{{ old('expected_delivery_date', $po && $po->expected_delivery_date ? $po->expected_delivery_date->format('Y-m-d') : '') }}">
                    @error('expected_delivery_date')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-6 mb-3">
                    <label class="small font-weight-bold">Terms &amp; Conditions</label>
                    <textarea name="terms_conditions" rows="3" class="form-control form-control-sm">{{ old('terms_conditions', $po->terms_conditions ?? '') }}</textarea>
                </div>
                <div class="col-md-6 mb-3">
                    <label class="small font-weight-bold">Notes</label>
                    <textarea name="notes" rows="3" class="form-control form-control-sm">{{ old('notes', $po->notes ?? '') }}</textarea>
                </div>
            </div>
        </div>
    </div>

    <div class="card shadow-sm border-0 mb-3">
        <div class="card-header py-2 bg-transparent border-bottom d-flex align-items-center justify-content-between">
            <h6 class="mb-0 font-weight-bold">Line Items</h6>
            <div>
                <div class="custom-control custom-checkbox d-inline-block mr-3">
                    <input type="checkbox" class="custom-control-input" id="showOthers">
                    <label class="custom-control-label small" for="showOthers">Include items not linked to supplier</label>
                </div>
                <button type="button" id="btnAddRow" class="btn btn-outline-info btn-sm"><i class="fas fa-plus mr-1"></i> Add Item</button>
            </div>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-sm table-bordered mb-0" style="font-size:.85rem;">
                    <thead class="thead-light">
                        <tr>
                            <th style="min-width:240px">Item</th>
                            <th style="width:100px">UOM</th>
                            <th style="width:120px">Qty</th>
                            <th style="width:140px">Unit Price</th>
                            <th style="width:90px">Tax %</th>
                            <th style="width:130px" class="text-right">Line Total</th>
                            <th style="width:40px"></th>
                        </tr>
                    </thead>
                    <tbody id="lineBody"></tbody>
                    <tfoot>
                        <tr><td colspan="5" class="text-right font-weight-bold">Subtotal</td><td class="text-right" id="sumSubtotal">0.00</td><td></td></tr>
                        <tr><td colspan="5" class="text-right font-weight-bold">Total Tax</td><td class="text-right" id="sumTax">0.00</td><td></td></tr>
                        <tr>
                            <td colspan="5" class="text-right font-weight-bold">Discount</td>
                            <td><input type="number" step="0.01" min="0" name="discount_amount" id="discountInput" class="form-control form-control-sm text-right"
                                value="{{ old('discount_amount', $po ? (float) $po->discount_amount : 0) }}"></td><td></td>
                        </tr>
                        <tr class="table-info"><td colspan="5" class="text-right font-weight-bold">Grand Total (Rs.)</td><td class="text-right font-weight-bold" id="sumGrand">0.00</td><td></td></tr>
                    </tfoot>
                </table>
            </div>
            <div id="noRowsMsg" class="text-center text-muted small py-3">Select a supplier, then add line items.</div>
        </div>
    </div>

    <div class="d-flex justify-content-end mb-4">
        <a href="{{ $po ? route('purchase-orders.show', $po->id) : route('purchase-orders.index') }}" class="btn btn-outline-secondary btn-sm mr-2">Cancel</a>
        <button type="submit" data-action="draft" class="btn btn-info btn-sm mr-2 btn-submit"><i class="fas fa-save mr-1"></i> Save as Draft</button>
        <button type="submit" data-action="issue" class="btn btn-success btn-sm btn-submit"><i class="fas fa-paper-plane mr-1"></i> Save &amp; Issue</button>
    </div>
</form>

@push('scripts')
<script>
$(document).ready(function () {
    var catalogUrl = "{{ url('purchase-orders/supplier') }}/";
    var uoms = @json($uoms);
    var catalog = { linked: [], others: [] };
    var rowIndex = 0;
    var initialRows = @json($initialRows);

    function esc(s) { return $('<div>').text(s == null ? '' : s).html(); }
    function allItems() { return catalog.linked.concat(catalog.others); }
    function findItem(id) { return allItems().filter(function (i) { return String(i.id) === String(id); })[0]; }

    function itemOptions(selected) {
        var h = '<option value="">— Select Item —</option>';
        var showOthers = $('#showOthers').is(':checked');
        function opt(i) {
            return '<option value="' + i.id + '"' + (String(selected) === String(i.id) ? ' selected' : '') + '>' + esc(i.item_code + ' — ' + i.name) + '</option>';
        }
        if (catalog.linked.length) h += '<optgroup label="Linked to supplier">' + catalog.linked.map(opt).join('') + '</optgroup>';
        if (showOthers && catalog.others.length) h += '<optgroup label="Other active items">' + catalog.others.map(opt).join('') + '</optgroup>';
        // keep a selected item visible even if filtered out
        if (selected && !$(h).find('option[value="' + selected + '"]').length) {
            var it = findItem(selected);
            if (it) h += opt(it);
        }
        return h;
    }

    function uomOptions(selected) {
        return uoms.map(function (u) {
            return '<option value="' + u.id + '"' + (String(selected) === String(u.id) ? ' selected' : '') + '>' + esc(u.code) + '</option>';
        }).join('');
    }

    function addRow(d) {
        d = d || {};
        var i = rowIndex++;
        var tr = '<tr class="line-row">' +
            '<td><select name="items[' + i + '][item_id]" class="form-control form-control-sm line-item" required>' + itemOptions(d.item_id) + '</select></td>' +
            '<td><select name="items[' + i + '][uom_id]" class="form-control form-control-sm line-uom" required>' + uomOptions(d.uom_id) + '</select></td>' +
            '<td><input type="number" step="0.001" min="0.001" name="items[' + i + '][qty_ordered]" class="form-control form-control-sm line-qty" value="' + (d.qty_ordered != null ? d.qty_ordered : '') + '" required></td>' +
            '<td><input type="number" step="0.0001" min="0" name="items[' + i + '][unit_price]" class="form-control form-control-sm line-price" value="' + (d.unit_price != null ? d.unit_price : '') + '" required></td>' +
            '<td><input type="number" step="0.01" min="0" max="100" name="items[' + i + '][tax_rate]" class="form-control form-control-sm line-tax" value="' + (d.tax_rate != null ? d.tax_rate : 0) + '"></td>' +
            '<td class="text-right align-middle line-total">0.00</td>' +
            '<td class="text-center align-middle"><button type="button" class="btn btn-link text-danger btn-sm p-0 btn-remove-row" title="Remove"><i class="fas fa-trash"></i></button></td>' +
            '</tr>';
        $('#lineBody').append(tr);
        recalc();
    }

    function recalc() {
        var sub = 0, tax = 0;
        $('#lineBody .line-row').each(function () {
            var q = parseFloat($(this).find('.line-qty').val()) || 0;
            var p = parseFloat($(this).find('.line-price').val()) || 0;
            var r = parseFloat($(this).find('.line-tax').val()) || 0;
            var ls = Math.round(q * p * 100) / 100;
            var lt = Math.round(ls * (r / 100) * 100) / 100;
            $(this).find('.line-total').text((ls + lt).toFixed(2));
            sub += ls; tax += lt;
        });
        var disc = parseFloat($('#discountInput').val()) || 0;
        $('#sumSubtotal').text(sub.toFixed(2));
        $('#sumTax').text(tax.toFixed(2));
        $('#sumGrand').text((Math.round((sub + tax - disc) * 100) / 100).toFixed(2));
        $('#noRowsMsg').toggle($('#lineBody .line-row').length === 0);
    }

    function loadCatalog(supplierId, done) {
        if (!supplierId) { catalog = { linked: [], others: [] }; if (done) done(); return; }
        $.getJSON(catalogUrl + supplierId + '/items', { include_others: 1 }, function (res) {
            catalog = res;
            if (!catalog.linked.length && catalog.others.length) {
                $('#showOthers').prop('checked', true);
            }
            if (done) done();
        }).fail(function () { Swal.fire({ icon: 'error', title: 'Could not load supplier items' }); });
    }

    function refreshRowOptions() {
        $('#lineBody .line-row').each(function () {
            var sel = $(this).find('.line-item');
            sel.html(itemOptions(sel.val()));
        });
    }

    $('#supplierSelect').data('prev', $('#supplierSelect').val());
    $('#supplierSelect').on('change', function () {
        var self = $(this), sid = self.val(), prev = self.data('prev');
        var hasItems = $('#lineBody .line-item').filter(function () { return $(this).val(); }).length > 0;
        function apply() {
            self.data('prev', sid);
            $('#lineBody').empty();
            loadCatalog(sid, function () { if (sid) addRow(); recalc(); });
        }
        if (hasItems) {
            Swal.fire({ title: 'Change supplier?', text: 'Existing line items will be cleared.', icon: 'warning', showCancelButton: true, confirmButtonColor: '#17a2b8' }).then(function (r) {
                if (r.isConfirmed) apply(); else self.val(prev);
            });
        } else { apply(); }
    });

    $('#showOthers').on('change', refreshRowOptions);

    $(document).on('change', '.line-item', function () {
        var row = $(this).closest('tr'), it = findItem($(this).val());
        if (!it) return;
        row.find('.line-uom').val(it.uom_id);
        var price = it.last_price != null ? it.last_price : it.standard_cost;
        row.find('.line-price').val(price != null ? parseFloat(price) : '');
        recalc();
    });

    $(document).on('input', '.line-qty, .line-price, .line-tax, #discountInput', recalc);
    $(document).on('click', '.btn-remove-row', function () { $(this).closest('tr').remove(); recalc(); });
    $('#btnAddRow').on('click', function () {
        if (!$('#supplierSelect').val()) { Swal.fire({ icon: 'info', title: 'Select a supplier first' }); return; }
        addRow();
    });

    $('#orderDate').on('change', function () { $('#expectedDate').attr('min', $(this).val()); }).trigger('change');

    $('.btn-submit').on('click', function () { $('#formAction').val($(this).data('action')); });
    $('#poForm').on('submit', function (e) {
        var msg = null, seen = {};
        var rows = $('#lineBody .line-row');
        if (!rows.length) msg = 'Add at least one line item.';
        rows.each(function () {
            var id = $(this).find('.line-item').val();
            if (!id) { msg = msg || 'Select an item for every line.'; return; }
            if (seen[id]) msg = msg || 'The same item appears twice.';
            seen[id] = true;
            if (!(parseFloat($(this).find('.line-qty').val()) > 0)) msg = msg || 'Quantity must be greater than zero.';
            if (!($(this).find('.line-price').val() !== '' && parseFloat($(this).find('.line-price').val()) >= 0)) msg = msg || 'Enter a valid unit price.';
            var t = parseFloat($(this).find('.line-tax').val()) || 0;
            if (t < 0 || t > 100) msg = msg || 'Tax % must be between 0 and 100.';
        });
        if ((parseFloat($('#discountInput').val()) || 0) < 0) msg = msg || 'Discount cannot be negative.';
        if (msg) { e.preventDefault(); Swal.fire({ icon: 'warning', title: 'Check the form', text: msg }); }
    });

    // Initial load
    var sid = $('#supplierSelect').val();
    loadCatalog(sid, function () {
        if (initialRows.length) { initialRows.forEach(addRow); }
        else if (sid) { addRow(); }
        recalc();
    });
});
</script>
@endpush