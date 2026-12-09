{{-- Stock Adjustment Modal --}}
<div class="modal fade" id="adjustModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" role="document">
        <div class="modal-content">
            <div class="modal-header py-2 bg-light">
                <h6 class="modal-title font-weight-bold"><i class="fas fa-sliders-h mr-1 text-info"></i> Stock Adjustment — <span id="adjBatchLabel"></span></h6>
                <button type="button" class="close" data-dismiss="modal"><span>&times;</span></button>
            </div>
            <form id="adjustForm">
                <input type="hidden" name="stock_batch_id" id="adjBatchId">
                <div class="modal-body small">
                    <div class="mb-2 text-muted">Current On Hand: <strong id="adjCurrentQty">0</strong></div>
                    <div class="form-group mb-2">
                        <label class="font-weight-bold">Adjustment Type <span class="text-danger">*</span></label>
                        <select name="adjustment_type" id="adjType" class="form-control form-control-sm" required>
                            <option value="ADJUSTMENT_OUT">Deduct Stock (ADJUSTMENT_OUT)</option>
                            <option value="ADJUSTMENT_IN">Add Stock (ADJUSTMENT_IN)</option>
                        </select>
                    </div>
                    <div class="form-group mb-2">
                        <label class="font-weight-bold">Quantity <span class="text-danger">*</span></label>
                        <input type="number" step="0.001" min="0.001" name="qty" id="adjQty" class="form-control form-control-sm" required>
                    </div>
                    <div class="form-group mb-0">
                        <label class="font-weight-bold">Reason / Notes <span class="text-danger">*</span></label>
                        <textarea name="notes" id="adjNotes" rows="3" class="form-control form-control-sm" required minlength="3" maxlength="1000" placeholder="e.g. Spoilage, physical stock count variance..."></textarea>
                    </div>
                </div>
                <div class="modal-footer py-2">
                    <button type="button" class="btn btn-outline-secondary btn-sm" data-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-info btn-sm font-weight-bold">Apply Adjustment</button>
                </div>
            </form>
        </div>
    </div>
</div>

{{-- Stock Transfer Modal --}}
<div class="modal fade" id="transferModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" role="document">
        <div class="modal-content">
            <div class="modal-header py-2 bg-light">
                <h6 class="modal-title font-weight-bold"><i class="fas fa-exchange-alt mr-1 text-info"></i> Transfer Stock — <span id="trBatchLabel"></span></h6>
                <button type="button" class="close" data-dismiss="modal"><span>&times;</span></button>
            </div>
            <form id="transferForm">
                <input type="hidden" name="stock_batch_id" id="trBatchId">
                <input type="hidden" id="trSourceLocId">
                <div class="modal-body small">
                    <div class="mb-2 text-muted">From Location: <strong id="trFromLoc"></strong> | Available: <strong id="trAvailable">0</strong></div>
                    <div class="form-group mb-2">
                        <label class="font-weight-bold">Target Storage Location <span class="text-danger">*</span></label>
                        <select name="target_storage_location_id" id="trTargetLoc" class="form-control form-control-sm" required>
                            <option value="">— Select Location —</option>
                            @foreach($locations as $loc)
                                <option value="{{ $loc->id }}">{{ $loc->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="form-group mb-2">
                        <label class="font-weight-bold">Quantity to Transfer <span class="text-danger">*</span></label>
                        <input type="number" step="0.001" min="0.001" name="qty" id="trQty" class="form-control form-control-sm" required>
                    </div>
                    <div class="form-group mb-0">
                        <label class="font-weight-bold">Notes</label>
                        <textarea name="notes" id="trNotes" rows="2" class="form-control form-control-sm" maxlength="1000"></textarea>
                    </div>
                </div>
                <div class="modal-footer py-2">
                    <button type="button" class="btn btn-outline-secondary btn-sm" data-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-info btn-sm font-weight-bold">Confirm Transfer</button>
                </div>
            </form>
        </div>
    </div>
</div>

@push('scripts')
<script>
$(document).ready(function () {
    var csrf = $('meta[name="csrf-token"]').attr('content');

    $(document).on('click', '.btn-open-adjust', function () {
        var b = $(this);
        $('#adjBatchId').val(b.data('id'));
        $('#adjBatchLabel').text(b.data('batch'));
        $('#adjCurrentQty').text(parseFloat(b.data('qty')).toFixed(3));
        $('#adjCurrentQty').data('val', parseFloat(b.data('qty')));
        $('#adjQty').val(''); $('#adjNotes').val('');
        $('#adjustModal').modal('show');
    });

    $(document).on('click', '.btn-open-transfer', function () {
        var b = $(this);
        $('#trBatchId').val(b.data('id'));
        $('#trBatchLabel').text(b.data('batch'));
        $('#trSourceLocId').val(b.data('loc-id'));
        $('#trFromLoc').text(b.data('loc-name'));
        $('#trAvailable').text(parseFloat(b.data('qty')).toFixed(3));
        $('#trAvailable').data('val', parseFloat(b.data('qty')));
        $('#trTargetLoc option').prop('disabled', false);
        $('#trTargetLoc option[value="' + b.data('loc-id') + '"]').prop('disabled', true);
        $('#trTargetLoc').val(''); $('#trQty').val(''); $('#trNotes').val('');
        $('#transferModal').modal('show');
    });

    $('#adjustForm').on('submit', function (e) {
        e.preventDefault();
        var qty = parseFloat($('#adjQty').val()) || 0;
        var cur = parseFloat($('#adjCurrentQty').data('val')) || 0;
        if (qty <= 0) { Swal.fire({ icon: 'warning', title: 'Invalid quantity' }); return; }
        if ($('#adjType').val() === 'ADJUSTMENT_OUT' && qty > cur) {
            Swal.fire({ icon: 'warning', title: 'Exceeds stock', text: 'Cannot deduct more than ' + cur.toFixed(3) }); return;
        }
        $.ajax({
            url: "{{ route('stock.adjust') }}", type: 'POST', data: $(this).serialize(),
            headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json' },
            success: function (res) {
                $('#adjustModal').modal('hide');
                Swal.fire({ icon: 'success', title: 'Done', text: res.message, timer: 1400, showConfirmButton: false });
                setTimeout(function () { location.reload(); }, 1500);
            },
            error: function (xhr) {
                Swal.fire({ icon: 'error', title: 'Error', text: (xhr.responseJSON && xhr.responseJSON.message) || 'Adjustment failed.' });
            }
        });
    });

    $('#transferForm').on('submit', function (e) {
        e.preventDefault();
        var qty = parseFloat($('#trQty').val()) || 0;
        var avail = parseFloat($('#trAvailable').data('val')) || 0;
        if (qty <= 0 || qty > avail) {
            Swal.fire({ icon: 'warning', title: 'Invalid quantity', text: 'Enter a quantity between 0 and ' + avail.toFixed(3) }); return;
        }
        if ($('#trTargetLoc').val() == $('#trSourceLocId').val()) {
            Swal.fire({ icon: 'warning', title: 'Select a different target location' }); return;
        }
        $.ajax({
            url: "{{ route('stock.transfer') }}", type: 'POST', data: $(this).serialize(),
            headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json' },
            success: function (res) {
                $('#transferModal').modal('hide');
                Swal.fire({ icon: 'success', title: 'Done', text: res.message, timer: 1400, showConfirmButton: false });
                setTimeout(function () { location.reload(); }, 1500);
            },
            error: function (xhr) {
                Swal.fire({ icon: 'error', title: 'Error', text: (xhr.responseJSON && xhr.responseJSON.message) || 'Transfer failed.' });
            }
        });
    });
});
</script>
@endpush
