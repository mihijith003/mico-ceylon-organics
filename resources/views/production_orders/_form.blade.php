@php
    $order = $order ?? null;
    $initFruit = old('fruit_lines');
    if ($initFruit === null && $order) {
        $initFruit = $order->fruitConsumptions->map(fn($f) => [
            'daily_fruit_batch_id' => $f->daily_fruit_batch_id,
            'gross_picked_qty'     => (float) $f->gross_picked_qty,
            'rotten_qty'           => (float) $f->rotten_qty,
            'peel_qty'             => (float) $f->peel_qty,
            'flesh_qty'            => (float) $f->flesh_qty,
            'remarks'              => $f->remarks,
        ])->values()->all();
    }
    $initFruit = array_values($initFruit ?? []);

    $initPkg = old('packaging_lines');
    if ($initPkg === null && $order) {
        $initPkg = $order->packagingConsumptions->map(fn($p) => [
            'stock_batch_id' => $p->stock_batch_id,
            'qty_used'       => (float) $p->qty_used,
        ])->values()->all();
    }
    $initPkg = array_values($initPkg ?? []);
@endphp

@if($errors->any())
    <div class="alert alert-danger py-2 small">
        <strong>Please fix the following:</strong>
        <ul class="mb-0 pl-3">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
    </div>
@endif

<form id="prdForm" method="POST" action="{{ $action }}">
    @csrf
    @if($order) @method('PUT') @endif
    <input type="hidden" name="action" id="formAction" value="draft">

    <div class="card shadow-sm border-0 mb-3">
        <div class="card-header py-2 bg-transparent border-bottom"><h6 class="mb-0 font-weight-bold">Run Details</h6></div>
        <div class="card-body">
            <div class="row">
                <div class="col-md-3 mb-3">
                    <label class="small font-weight-bold">Process Type <span class="text-danger">*</span></label>
                    <select name="process_type" class="form-control form-control-sm @error('process_type') is-invalid @enderror" required>
                        <option value="dehydrated" {{ old('process_type', $order->process_type ?? '') === 'dehydrated' ? 'selected' : '' }}>Dehydrated</option>
                        <option value="bottled" {{ old('process_type', $order->process_type ?? '') === 'bottled' ? 'selected' : '' }}>Bottled</option>
                    </select>
                </div>
                <div class="col-md-3 mb-3">
                    <label class="small font-weight-bold">Production Date <span class="text-danger">*</span></label>
                    <input type="date" name="production_date" class="form-control form-control-sm" value="{{ old('production_date', $order ? $order->production_date->format('Y-m-d') : now()->format('Y-m-d')) }}" required>
                </div>
                <div class="col-md-3 mb-3">
                    <label class="small font-weight-bold">Order Reference</label>
                    <input type="text" name="order_reference" class="form-control form-control-sm" maxlength="100" placeholder="Customer Order # or Batch Ref" value="{{ old('order_reference', $order->order_reference ?? '') }}">
                </div>
                <div class="col-md-3 mb-3">
                    <label class="small font-weight-bold">Customer (Optional)</label>
                    <select name="customer_id" class="form-control form-control-sm">
                        <option value="">— Internal / Stock —</option>
                        @foreach($customers as $c)
                            <option value="{{ $c->id }}" {{ old('customer_id', $order->customer_id ?? '') == $c->id ? 'selected' : '' }}>{{ $c->name }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="col-md-4 mb-3">
                    <label class="small font-weight-bold">Finished Product <span class="text-danger">*</span></label>
                    <select name="finished_item_id" id="finishedItem" class="form-control form-control-sm" required>
                        <option value="">— Select Finished Product —</option>
                        @foreach($finishedItems as $fi)
                            <option value="{{ $fi->id }}" data-uom="{{ $fi->uom->code ?? '' }}" {{ old('finished_item_id', $order->finished_item_id ?? '') == $fi->id ? 'selected' : '' }}>
                                {{ $fi->item_code }} — {{ $fi->name }} ({{ $fi->uom->code ?? '' }})
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-4 mb-3">
                    <label class="small font-weight-bold">Output Qty Produced <span class="text-danger">*</span></label>
                    <input type="number" step="0.001" min="0.001" name="finished_qty_produced" id="finishedQty" class="form-control form-control-sm" value="{{ old('finished_qty_produced', $order ? (float)$order->finished_qty_produced : '') }}" required>
                </div>
                <div class="col-md-4 mb-3">
                    <label class="small font-weight-bold">Target Storage Location <span class="text-danger">*</span></label>
                    <select name="target_storage_location_id" class="form-control form-control-sm" required>
                        <option value="">— Select Location —</option>
                        @foreach($locations as $l)
                            <option value="{{ $l->id }}" {{ old('target_storage_location_id', $order->target_storage_location_id ?? '') == $l->id ? 'selected' : '' }}>{{ $l->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-12">
                    <label class="small font-weight-bold">Notes</label>
                    <input type="text" name="notes" class="form-control form-control-sm" maxlength="5000" value="{{ old('notes', $order->notes ?? '') }}">
                </div>
            </div>
        </div>
    </div>

    {{-- Fruit Sorting & Yield Table --}}
    <div class="card shadow-sm border-0 mb-3">
        <div class="card-header py-2 bg-transparent border-bottom d-flex justify-content-between align-items-center">
            <h6 class="mb-0 font-weight-bold">Fruit Sorting (Ripe / Rotten) &amp; Peel / Flesh Yield</h6>
            <button type="button" id="btnAddFruit" class="btn btn-outline-info btn-sm"><i class="fas fa-plus mr-1"></i> Add Fruit Batch</button>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-sm table-bordered mb-0" style="font-size:.82rem;">
                    <thead class="thead-light">
                        <tr>
                            <th style="min-width:220px">Daily Fruit Batch</th>
                            <th style="width:105px">Gross Picked</th>
                            <th style="width:105px">Rotten Removed</th>
                            <th class="text-right" style="width:85px">Ripe (KG)</th>
                            <th style="width:100px">Peel (KG)</th>
                            <th style="width:100px">Flesh (KG)</th>
                            <th class="text-right" style="width:90px">Seed/Waste</th>
                            <th class="text-right" style="width:75px">Yield %</th>
                            <th class="text-right" style="width:105px">Raw Cost</th>
                            <th class="text-right" style="width:110px">Flesh Cost/KG</th>
                            <th style="width:35px"></th>
                        </tr>
                    </thead>
                    <tbody id="fruitBody"></tbody>
                </table>
            </div>
        </div>
    </div>

    {{-- Packaging & Direct Overheads --}}
    <div class="row">
        <div class="col-lg-7 mb-3">
            <div class="card shadow-sm border-0 h-100">
                <div class="card-header py-2 bg-transparent border-bottom d-flex justify-content-between align-items-center">
                    <h6 class="mb-0 font-weight-bold">Packaging Consumed (Optional)</h6>
                    <button type="button" id="btnAddPkg" class="btn btn-outline-info btn-sm"><i class="fas fa-plus mr-1"></i> Add Packaging</button>
                </div>
                <div class="card-body p-0">
                    <table class="table table-sm table-bordered mb-0" style="font-size:.85rem;">
                        <thead class="thead-light">
                            <tr><th>Packaging Batch</th><th style="width:110px">Qty Used</th><th class="text-right" style="width:110px">Cost (Rs.)</th><th style="width:35px"></th></tr>
                        </thead>
                        <tbody id="pkgBody"></tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="col-lg-5 mb-3">
            <div class="card shadow-sm border-0 h-100">
                <div class="card-header py-2 bg-transparent border-bottom"><h6 class="mb-0 font-weight-bold">Direct Overheads &amp; Cost Summary</h6></div>
                <div class="card-body small">
                    <div class="row mb-2">
                        <div class="col-4">
                            <label class="font-weight-bold">Labor Cost</label>
                            <input type="number" step="0.01" min="0" name="labor_cost" id="laborCost" class="form-control form-control-sm cost-in" value="{{ old('labor_cost', $order ? (float)$order->labor_cost : 0) }}">
                        </div>
                        <div class="col-4">
                            <label class="font-weight-bold">Utility / Energy</label>
                            <input type="number" step="0.01" min="0" name="utility_energy_cost" id="utilityCost" class="form-control form-control-sm cost-in" value="{{ old('utility_energy_cost', $order ? (float)$order->utility_energy_cost : 0) }}">
                        </div>
                        <div class="col-4">
                            <label class="font-weight-bold">Other Overhead</label>
                            <input type="number" step="0.01" min="0" name="other_overhead_cost" id="otherCost" class="form-control form-control-sm cost-in" value="{{ old('other_overhead_cost', $order ? (float)$order->other_overhead_cost : 0) }}">
                        </div>
                    </div>
                    <hr class="my-2">
                    <div class="d-flex justify-content-between mb-1"><span>Raw Fruit Cost</span><strong id="sumRaw">Rs. 0.00</strong></div>
                    <div class="d-flex justify-content-between mb-1"><span>Packaging Cost</span><strong id="sumPkg">Rs. 0.00</strong></div>
                    <div class="d-flex justify-content-between mb-1"><span>Direct Overheads</span><strong id="sumOvh">Rs. 0.00</strong></div>
                    <div class="d-flex justify-content-between mb-1"><span>Effective Flesh Cost / KG</span><strong id="sumFleshCost">Rs. 0.0000</strong></div>
                    <hr class="my-2">
                    <div class="d-flex justify-content-between mb-1"><strong>Total Production Cost</strong><strong id="sumTotal">Rs. 0.00</strong></div>
                    <div class="d-flex justify-content-between text-info font-weight-bold" style="font-size:1rem;">
                        <span>Final Cost per Unit</span><span id="sumUnitCost">Rs. 0.0000</span>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="d-flex justify-content-end mb-4">
        <a href="{{ $order ? route('production-orders.show', $order->id) : route('production-orders.index') }}" class="btn btn-outline-secondary btn-sm mr-2">Cancel</a>
        <button type="submit" data-action="draft" class="btn btn-info btn-sm mr-2 btn-submit"><i class="fas fa-save mr-1"></i> Save as Draft</button>
        <button type="submit" data-action="complete" class="btn btn-success btn-sm btn-submit"><i class="fas fa-check mr-1"></i> Save &amp; Complete</button>
    </div>
</form>

@php
    $fruitBatchesData = $openBatches->map(fn($b) => [
        'id' => $b->id, 'code' => $b->batch_code, 'label' => $b->batch_label,
        'item' => $b->item->name ?? '', 'rem' => (float)$b->qty_remaining, 'cost' => (float)$b->weighted_unit_cost,
    ])->values();
    $pkgBatchesData = $packagingBatches->map(fn($b) => [
        'id' => $b->id, 'no' => $b->batch_no, 'item' => $b->item->name ?? '',
        'uom' => $b->item->uom->code ?? '', 'qty' => (float)$b->qty_on_hand, 'cost' => (float)$b->unit_cost,
    ])->values();
@endphp
@push('scripts')
<script>
$(document).ready(function () {
    var fruitBatches = @json($fruitBatchesData);
    var pkgBatches = @json($pkgBatchesData);
    var initFruit = @json($initFruit);
    var initPkg   = @json($initPkg);
    var fi = 0, pi = 0;

    function esc(s) { return $('<div>').text(s == null ? '' : s).html(); }
    function findFb(id) { return fruitBatches.filter(function (b) { return String(b.id) === String(id); })[0]; }
    function findPb(id) { return pkgBatches.filter(function (b) { return String(b.id) === String(id); })[0]; }

    function fbOptions(sel) {
        var h = '<option value="">— Select Fruit Batch —</option>';
        fruitBatches.forEach(function (b) {
            h += '<option value="' + b.id + '"' + (String(sel) === String(b.id) ? ' selected' : '') + '>' +
                esc(b.code + ' (' + b.label + ') — ' + b.item + ' [' + b.rem.toFixed(3) + ' KG @ Rs.' + b.cost.toFixed(2) + ']') + '</option>';
        });
        return h;
    }

    function pbOptions(sel) {
        var h = '<option value="">— Select Packaging Batch —</option>';
        pkgBatches.forEach(function (b) {
            h += '<option value="' + b.id + '"' + (String(sel) === String(b.id) ? ' selected' : '') + '>' +
                esc(b.no + ' — ' + b.item + ' [' + b.qty.toFixed(3) + ' ' + b.uom + ' @ Rs.' + b.cost.toFixed(2) + ']') + '</option>';
        });
        return h;
    }

    function addFruitRow(d) {
        d = d || {};
        var i = fi++;
        $('#fruitBody').append('<tr class="f-row">' +
            '<td><select name="fruit_lines[' + i + '][daily_fruit_batch_id]" class="form-control form-control-sm f-batch" required>' + fbOptions(d.daily_fruit_batch_id) + '</select></td>' +
            '<td><input type="number" step="0.001" min="0.001" name="fruit_lines[' + i + '][gross_picked_qty]" class="form-control form-control-sm f-gross" value="' + (d.gross_picked_qty ?? '') + '" required></td>' +
            '<td><input type="number" step="0.001" min="0" name="fruit_lines[' + i + '][rotten_qty]" class="form-control form-control-sm f-rotten" value="' + (d.rotten_qty ?? 0) + '"></td>' +
            '<td class="text-right align-middle f-ripe">0.000</td>' +
            '<td><input type="number" step="0.001" min="0" name="fruit_lines[' + i + '][peel_qty]" class="form-control form-control-sm f-peel" value="' + (d.peel_qty ?? 0) + '"></td>' +
            '<td><input type="number" step="0.001" min="0.001" name="fruit_lines[' + i + '][flesh_qty]" class="form-control form-control-sm f-flesh" value="' + (d.flesh_qty ?? '') + '" required></td>' +
            '<td class="text-right align-middle f-seed">0.000</td>' +
            '<td class="text-right align-middle f-yield">0.0%</td>' +
            '<td class="text-right align-middle f-cost">0.00</td>' +
            '<td class="text-right align-middle font-weight-bold f-fcost">0.0000</td>' +
            '<td class="text-center align-middle"><button type="button" class="btn btn-link text-danger btn-sm p-0 btn-rm-f"><i class="fas fa-trash"></i></button></td>' +
            '</tr>');
        recalc();
    }

    function addPkgRow(d) {
        d = d || {};
        var i = pi++;
        $('#pkgBody').append('<tr class="p-row">' +
            '<td><select name="packaging_lines[' + i + '][stock_batch_id]" class="form-control form-control-sm p-batch" required>' + pbOptions(d.stock_batch_id) + '</select></td>' +
            '<td><input type="number" step="0.001" min="0.001" name="packaging_lines[' + i + '][qty_used]" class="form-control form-control-sm p-qty" value="' + (d.qty_used ?? '') + '" required></td>' +
            '<td class="text-right align-middle p-cost">0.00</td>' +
            '<td class="text-center align-middle"><button type="button" class="btn btn-link text-danger btn-sm p-0 btn-rm-p"><i class="fas fa-trash"></i></button></td>' +
            '</tr>');
        recalc();
    }

    function recalc() {
        var raw = 0, fleshSum = 0, pkg = 0;
        $('.f-row').each(function () {
            var r = $(this), fb = findFb(r.find('.f-batch').val());
            var gross = parseFloat(r.find('.f-gross').val()) || 0;
            var rotten = parseFloat(r.find('.f-rotten').val()) || 0;
            var peel = parseFloat(r.find('.f-peel').val()) || 0;
            var flesh = parseFloat(r.find('.f-flesh').val()) || 0;
            var ripe = Math.max(0, gross - rotten);
            var seed = ripe - peel - flesh;
            var yld = gross > 0 ? (flesh / gross) * 100 : 0;
            var rc = fb ? (gross * fb.cost) : 0;
            var fc = flesh > 0 ? (rc / flesh) : 0;
            r.find('.f-ripe').text(ripe.toFixed(3));
            r.find('.f-seed').text(seed.toFixed(3)).toggleClass('text-danger', seed < -0.0005);
            r.find('.f-yield').text(yld.toFixed(1) + '%');
            r.find('.f-cost').text(rc.toFixed(2));
            r.find('.f-fcost').text(fc.toFixed(4));
            raw += rc; fleshSum += flesh;
        });
        $('.p-row').each(function () {
            var r = $(this), pb = findPb(r.find('.p-batch').val());
            var q = parseFloat(r.find('.p-qty').val()) || 0;
            var c = pb ? (q * pb.cost) : 0;
            r.find('.p-cost').text(c.toFixed(2));
            pkg += c;
        });
        var ovh = (parseFloat($('#laborCost').val()) || 0) + (parseFloat($('#utilityCost').val()) || 0) + (parseFloat($('#otherCost').val()) || 0);
        var tot = raw + pkg + ovh;
        var outQty = parseFloat($('#finishedQty').val()) || 0;
        $('#sumRaw').text('Rs. ' + raw.toFixed(2));
        $('#sumPkg').text('Rs. ' + pkg.toFixed(2));
        $('#sumOvh').text('Rs. ' + ovh.toFixed(2));
        $('#sumFleshCost').text('Rs. ' + (fleshSum > 0 ? (raw / fleshSum).toFixed(4) : '0.0000'));
        $('#sumTotal').text('Rs. ' + tot.toFixed(2));
        $('#sumUnitCost').text('Rs. ' + (outQty > 0 ? (tot / outQty).toFixed(4) : '0.0000'));
    }

    $('#btnAddFruit').on('click', function () { addFruitRow(); });
    $('#btnAddPkg').on('click', function () { addPkgRow(); });
    $(document).on('click', '.btn-rm-f', function () { $(this).closest('tr').remove(); recalc(); });
    $(document).on('click', '.btn-rm-p', function () { $(this).closest('tr').remove(); recalc(); });
    $(document).on('input change', '.f-batch, .f-gross, .f-rotten, .f-peel, .f-flesh, .p-batch, .p-qty, .cost-in, #finishedQty', recalc);
    $('.btn-submit').on('click', function () { $('#formAction').val($(this).data('action')); });

    if (initFruit.length) initFruit.forEach(addFruitRow); else addFruitRow();
    initPkg.forEach(addPkgRow);
    recalc();
});
</script>
@endpush
