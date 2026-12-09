@php
    $grn = $grn ?? null;
    $initial = [];
    $rows = old('items');
    if ($rows === null && $grn) {
        $rows = $grn->items->map(fn($i) => [
            'purchase_order_item_id' => $i->purchase_order_item_id,
            'qty_received' => (float) $i->qty_received, 'qty_rejected' => (float) $i->qty_rejected,
            'unit_cost' => (float) $i->unit_cost, 'expiry_date' => $i->expiry_date?->format('Y-m-d'), 'notes' => $i->notes,
        ])->all();
    }
    foreach ($rows ?? [] as $r) { if (isset($r['purchase_order_item_id'])) $initial[$r['purchase_order_item_id']] = $r; }
    $poId = old('purchase_order_id', $grn->purchase_order_id ?? ($selectedPoId ?? ''));
@endphp

@if($errors->any())
    <div class="alert alert-danger py-2 small">
        <strong>Please fix the following:</strong>
        <ul class="mb-0 pl-3">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
    </div>
@endif

<form id="grnForm" method="POST" action="{{ $action }}">
    @csrf
    @if($grn) @method('PUT') @endif
    <input type="hidden" name="action" id="formAction" value="draft">

    <div class="card shadow-sm border-0 mb-3">
        <div class="card-header py-2 bg-transparent border-bottom"><h6 class="mb-0 font-weight-bold">Receipt Details</h6></div>
        <div class="card-body">
            <div class="row">
                <div class="col-md-3 mb-3">
                    <label class="small font-weight-bold">Purchase Order <span class="text-danger">*</span></label>
                    @if($grn)
                        <input type="text" class="form-control form-control-sm" value="{{ $grn->purchaseOrder->po_number }}" readonly>
                        <input type="hidden" id="poSelect" value="{{ $grn->purchase_order_id }}">
                    @else
                        <select name="purchase_order_id" id="poSelect" class="form-control form-control-sm @error('purchase_order_id') is-invalid @enderror" required>
                            <option value="">— Select PO —</option>
                            @foreach($orders as $o)
                                <option value="{{ $o->id }}" {{ (string) $poId === (string) $o->id ? 'selected' : '' }}>{{ $o->po_number }} — {{ $o->supplier->name ?? '' }}</option>
                            @endforeach
                        </select>
                        @error('purchase_order_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    @endif
                </div>
                <div class="col-md-3 mb-3">
                    <label class="small font-weight-bold">Received Date <span class="text-danger">*</span></label>
                    <input type="date" name="received_date" id="receivedDate" class="form-control form-control-sm @error('received_date') is-invalid @enderror"
                        value="{{ old('received_date', $grn ? $grn->received_date->format('Y-m-d') : now()->format('Y-m-d')) }}" required>
                    @error('received_date')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-3 mb-3">
                    <label class="small font-weight-bold">Storage Location <span class="text-danger">*</span></label>
                    <select name="storage_location_id" class="form-control form-control-sm @error('storage_location_id') is-invalid @enderror" required>
                        <option value="">— Select Location —</option>
                        @foreach($locations as $l)
                            <option value="{{ $l->id }}" {{ old('storage_location_id', $grn->storage_location_id ?? '') == $l->id ? 'selected' : '' }}>{{ $l->name }}</option>
                        @endforeach
                    </select>
                    @error('storage_location_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-3 mb-3">
                    <label class="small font-weight-bold">Notes</label>
                    <input type="text" name="notes" class="form-control form-control-sm" maxlength="5000" value="{{ old('notes', $grn->notes ?? '') }}">
                </div>
            </div>
        </div>
    </div>

    <div class="card shadow-sm border-0 mb-3">
        <div class="card-header py-2 bg-transparent border-bottom"><h6 class="mb-0 font-weight-bold">Items Received</h6></div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-sm table-bordered mb-0" style="font-size:.85rem;">
                    <thead class="thead-light">
                        <tr>
                            <th style="min-width:200px">Item</th>
                            <th class="text-right">Ordered</th>
                            <th class="text-right">Already Received</th>
                            <th class="text-right">Remaining</th>
                            <th style="width:120px">Qty Received</th>
                            <th style="width:120px">Qty Rejected</th>
                            <th class="text-right" style="width:100px">Qty Accepted</th>
                            <th style="width:120px">Unit Cost</th>
                            <th style="width:150px">Expiry Date</th>
                            <th style="min-width:140px">Notes</th>
                        </tr>
                    </thead>
                    <tbody id="lineBody"></tbody>
                </table>
            </div>
            <div id="noRowsMsg" class="text-center text-muted small py-3">Select a purchase order to load its receivable items.</div>
        </div>
    </div>

    <div class="d-flex justify-content-end mb-4">
        <a href="{{ $grn ? route('grns.show', $grn->id) : route('grns.index') }}" class="btn btn-outline-secondary btn-sm mr-2">Cancel</a>
        <button type="submit" data-action="draft" class="btn btn-info btn-sm mr-2 btn-submit"><i class="fas fa-save mr-1"></i> Save as Draft</button>
        <button type="submit" data-action="complete" class="btn btn-success btn-sm btn-submit"><i class="fas fa-check mr-1"></i> Save &amp; Complete</button>
    </div>
</form>

@push('scripts')
<script>
$(document).ready(function () {
    var initial = @json((object) $initial);
    var itemsUrl = "{{ url('grns/po') }}/";
    var lines = [];

    function esc(s) { return $('<div>').text(s == null ? '' : s).html(); }
    function n3(v) { return (Math.round((parseFloat(v) || 0) * 1000) / 1000); }
    function addDays(dateStr, days) {
        if (!dateStr || !days) return '';
        var d = new Date(dateStr + 'T00:00:00'); d.setDate(d.getDate() + parseInt(days, 10));
        return d.getFullYear() + '-' + ('0' + (d.getMonth() + 1)).slice(-2) + '-' + ('0' + d.getDate()).slice(-2);
    }

    function render() {
        var body = $('#lineBody').empty();
        lines.forEach(function (l, i) {
            var v = initial[l.purchase_order_item_id] || {};
            var hasExp = v.expiry_date != null && v.expiry_date !== '';
            var tr = '<tr class="line-row" data-remaining="' + l.qty_remaining + '" data-shelf="' + (l.shelf_life_days || '') + '" data-auto="' + (hasExp ? 0 : 1) + '">' +
                '<td><input type="hidden" name="items[' + i + '][purchase_order_item_id]" value="' + l.purchase_order_item_id + '">' +
                '<span class="badge badge-light border">' + esc(l.item_code) + '</span> ' + esc(l.item_name) + ' <small class="text-muted">(' + esc(l.uom_code) + ')</small></td>' +
                '<td class="text-right">' + l.qty_ordered.toFixed(3) + '</td>' +
                '<td class="text-right">' + l.qty_already_received.toFixed(3) + '</td>' +
                '<td class="text-right font-weight-bold">' + l.qty_remaining.toFixed(3) + '</td>' +
                '<td><input type="number" step="0.001" min="0" name="items[' + i + '][qty_received]" class="form-control form-control-sm l-rec" value="' + (v.qty_received != null ? v.qty_received : '') + '"></td>' +
                '<td><input type="number" step="0.001" min="0" name="items[' + i + '][qty_rejected]" class="form-control form-control-sm l-rej" value="' + (v.qty_rejected != null ? v.qty_rejected : 0) + '"></td>' +
                '<td class="text-right align-middle l-acc">0.000</td>' +
                '<td><input type="number" step="0.0001" min="0" name="items[' + i + '][unit_cost]" class="form-control form-control-sm" value="' + (v.unit_cost != null ? v.unit_cost : l.unit_price) + '"></td>' +
                '<td><input type="date" name="items[' + i + '][expiry_date]" class="form-control form-control-sm l-exp" value="' + (hasExp ? v.expiry_date : '') + '"></td>' +
                '<td><input type="text" name="items[' + i + '][notes]" class="form-control form-control-sm" maxlength="1000" value="' + esc(v.notes || '') + '"></td>' +
                '</tr>';
            body.append(tr);
        });
        $('#noRowsMsg').toggle(lines.length === 0).text(lines.length === 0 && $('#poSelect').val() ? 'This purchase order has nothing left to receive.' : 'Select a purchase order to load its receivable items.');
        $('.line-row').each(function () { recalcRow($(this)); });
    }

    function recalcRow(tr) {
        var rec = parseFloat(tr.find('.l-rec').val()) || 0, rej = parseFloat(tr.find('.l-rej').val()) || 0;
        tr.find('.l-acc').text(n3(rec - rej).toFixed(3));
        if (rec > 0 && tr.data('auto') == 1 && tr.data('shelf')) {
            tr.find('.l-exp').val(addDays($('#receivedDate').val(), tr.data('shelf')));
        }
    }

    function load() {
        var po = $('#poSelect').val();
        lines = [];
        if (!po) { render(); return; }
        $.getJSON(itemsUrl + po + '/items', function (res) { lines = res; render(); })
            .fail(function (xhr) {
                render();
                Swal.fire({ icon: 'error', title: 'Cannot load items', text: (xhr.responseJSON && xhr.responseJSON.message) || 'Request failed.' });
            });
    }

    $(document).on('input', '.l-rec, .l-rej', function () { recalcRow($(this).closest('tr')); });
    $(document).on('input', '.l-exp', function () { $(this).closest('tr').data('auto', 0); });
    $('#receivedDate').on('change', function () {
        $('.line-row').each(function () { var t = $(this); if (t.data('auto') == 1 && t.data('shelf') && (parseFloat(t.find('.l-rec').val()) || 0) > 0) t.find('.l-exp').val(addDays($('#receivedDate').val(), t.data('shelf'))); });
    });
    $('#poSelect').on('change', function () { initial = {}; load(); });

    $('.btn-submit').on('click', function () { $('#formAction').val($(this).data('action')); });
    $('#grnForm').on('submit', function (e) {
        var msg = null, any = false;
        $('.line-row').each(function () {
            var tr = $(this), rec = parseFloat(tr.find('.l-rec').val()) || 0, rej = parseFloat(tr.find('.l-rej').val()) || 0;
            if (rec <= 0) return;
            any = true;
            if (rej < 0) msg = msg || 'Rejected quantity cannot be negative.';
            if (rej > rec) msg = msg || 'Rejected quantity cannot exceed received quantity.';
            if (n3(rec - rej) > parseFloat(tr.data('remaining')) + 0.0005) msg = msg || 'Accepted quantity exceeds the remaining PO quantity.';
        });
        if (!any) msg = 'Enter a received quantity for at least one line.';
        if (msg) { e.preventDefault(); Swal.fire({ icon: 'warning', title: 'Check the form', text: msg }); }
    });

    load();
});
</script>
@endpush