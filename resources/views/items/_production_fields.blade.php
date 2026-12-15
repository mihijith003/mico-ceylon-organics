{{-- Source fruit and yield; only used for finished products. Expects $rawFruits, optional $item. --}}
<div class="col-md-6 mb-3 production-field d-none">
    <label class="small font-weight-bold">Source Fruit <span class="text-danger">*</span></label>
    <select class="form-control form-control-sm select2-source @error('source_item_id') is-invalid @enderror" name="source_item_id" style="width:100%">
        <option value="">— Select raw fruit —</option>
        @foreach($rawFruits as $fruit)
            <option value="{{ $fruit->id }}" {{ old('source_item_id', $item->source_item_id ?? null) == $fruit->id ? 'selected' : '' }}>
                {{ $fruit->item_code }} — {{ $fruit->name }}
            </option>
        @endforeach
    </select>
    @error('source_item_id')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
</div>
<div class="col-md-6 mb-3 production-field d-none">
    <label class="small font-weight-bold">Yield Ratio <span class="text-danger">*</span></label>
    <input type="number" step="0.001" min="0.001" class="form-control form-control-sm @error('yield_ratio') is-invalid @enderror"
        name="yield_ratio" value="{{ old('yield_ratio', isset($item) && $item->yield_ratio ? (float) $item->yield_ratio : 15) }}">
    <small class="text-muted">kg of raw fruit needed for 1 kg of this product. Production needs the unit to be KG.</small>
    @error('yield_ratio')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
</div>

@push('scripts')
<script>
$(function () {
    $('.select2-source').select2({ theme: 'bootstrap4', width: '100%' });
    $('select[name="item_type"]').on('change', function () {
        var finished = $(this).val() === 'finished_product';
        $('.production-field').toggleClass('d-none', !finished).find('select, input').prop('required', finished);
    }).trigger('change');
});
</script>
@endpush
