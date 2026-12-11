@php
    $vi = $vi ?? null;
    $existingResults = [];
    if (old('results')) {
        $existingResults = old('results');
    } elseif ($vi) {
        foreach ($vi->results as $r) {
            $existingResults[$r->checklist_item_id] = [
                'is_compliant' => $r->is_compliant ? '1' : '0',
                'comments'     => $r->comments,
            ];
        }
    }
    $selPo  = old('purchase_order_id', $vi->purchase_order_id ?? ($selectedPoId ?? ''));
    $selGrn = old('grn_id', $vi->grn_id ?? ($selectedGrnId ?? ''));
    $selSup = old('supplier_id', $vi->supplier_id ?? ($selectedSupplierId ?? ''));
@endphp

@if($errors->any())
    <div class="alert alert-danger py-2 small">
        <strong>Please fix the following:</strong>
        <ul class="mb-0 pl-3">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
    </div>
@endif

<form method="POST" action="{{ $action }}">
    @csrf
    @if($vi) @method('PUT') @endif

    <div class="card shadow-sm border-0 mb-3">
        <div class="card-header py-2 bg-transparent border-bottom"><h6 class="mb-0 font-weight-bold">Vehicle &amp; Delivery Details</h6></div>
        <div class="card-body">
            <div class="row">
                <div class="col-md-3 mb-3">
                    <label class="small font-weight-bold">Vehicle Registration No <span class="text-danger">*</span></label>
                    <input type="text" name="vehicle_number" class="form-control form-control-sm text-uppercase" placeholder="e.g. PY-6629" maxlength="30" value="{{ old('vehicle_number', $vi->vehicle_number ?? '') }}" required>
                </div>
                <div class="col-md-3 mb-3">
                    <label class="small font-weight-bold">Inspection Date <span class="text-danger">*</span></label>
                    <input type="date" name="inspection_date" class="form-control form-control-sm" value="{{ old('inspection_date', $vi ? $vi->inspection_date->format('Y-m-d') : now()->format('Y-m-d')) }}" required>
                </div>
                <div class="col-md-3 mb-3">
                    <label class="small font-weight-bold">Driver Name</label>
                    <input type="text" name="driver_name" class="form-control form-control-sm" maxlength="150" value="{{ old('driver_name', $vi->driver_name ?? '') }}">
                </div>
                <div class="col-md-3 mb-3">
                    <label class="small font-weight-bold">Driver Contact</label>
                    <input type="text" name="driver_contact" class="form-control form-control-sm" maxlength="30" value="{{ old('driver_contact', $vi->driver_contact ?? '') }}">
                </div>

                <div class="col-md-3 mb-3">
                    <label class="small font-weight-bold">Supplier</label>
                    <select name="supplier_id" class="form-control form-control-sm">
                        <option value="">— Optional —</option>
                        @foreach($suppliers as $s)
                            <option value="{{ $s->id }}" {{ (string)$selSup === (string)$s->id ? 'selected' : '' }}>{{ $s->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-3 mb-3">
                    <label class="small font-weight-bold">Purchase Order</label>
                    <select name="purchase_order_id" class="form-control form-control-sm">
                        <option value="">— Optional —</option>
                        @foreach($orders as $o)
                            <option value="{{ $o->id }}" {{ (string)$selPo === (string)$o->id ? 'selected' : '' }}>{{ $o->po_number }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-3 mb-3">
                    <label class="small font-weight-bold">Linked GRN</label>
                    <select name="grn_id" class="form-control form-control-sm">
                        <option value="">— Optional —</option>
                        @foreach($grns as $g)
                            <option value="{{ $g->id }}" {{ (string)$selGrn === (string)$g->id ? 'selected' : '' }}>{{ $g->grn_number }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-3 mb-3">
                    <label class="small font-weight-bold">Overall Outcome <span class="text-danger">*</span></label>
                    <select name="overall_result" class="form-control form-control-sm" required>
                        <option value="passed" {{ old('overall_result', $vi->overall_result ?? 'passed') === 'passed' ? 'selected' : '' }}>Accepted (Passed)</option>
                        <option value="conditional" {{ old('overall_result', $vi->overall_result ?? '') === 'conditional' ? 'selected' : '' }}>Accepted with Remarks</option>
                        <option value="rejected" {{ old('overall_result', $vi->overall_result ?? '') === 'rejected' ? 'selected' : '' }}>Rejected</option>
                    </select>
                </div>
                <div class="col-md-12">
                    <label class="small font-weight-bold">General Remarks <small class="text-muted">(required if Rejected)</small></label>
                    <textarea name="general_remarks" rows="2" class="form-control form-control-sm" maxlength="2000">{{ old('general_remarks', $vi->general_remarks ?? '') }}</textarea>
                </div>
            </div>
        </div>
    </div>

    <div class="card shadow-sm border-0 mb-3">
        <div class="card-header py-2 bg-transparent border-bottom d-flex justify-content-between align-items-center">
            <h6 class="mb-0 font-weight-bold">Vehicle Inspection Check List</h6>
            <button type="button" id="btnMarkAllYes" class="btn btn-outline-success btn-sm"><i class="fas fa-check-double mr-1"></i> Mark All Yes</button>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-sm table-bordered mb-0" style="font-size:.875rem;">
                    <thead class="thead-light">
                        <tr>
                            <th style="width:45px">#</th>
                            <th>Checklist Item</th>
                            <th class="text-center" style="width:75px">Yes</th>
                            <th class="text-center" style="width:75px">No</th>
                            <th style="min-width:220px">Comments</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($checklistItems as $idx => $item)
                            @php
                                $val = $existingResults[$item->id]['is_compliant'] ?? '1';
                                $cmt = $existingResults[$item->id]['comments'] ?? '';
                            @endphp
                            <tr>
                                <td class="text-muted align-middle">{{ $idx + 1 }}</td>
                                <td class="align-middle font-weight-bold">
                                    {{ $item->name }}
                                    @if($item->is_critical)<span class="badge badge-danger ml-1">Critical</span>@endif
                                </td>
                                <td class="text-center align-middle">
                                    <input type="radio" class="vi-yes" name="results[{{ $item->id }}][is_compliant]" value="1" {{ (string)$val === '1' ? 'checked' : '' }} required>
                                </td>
                                <td class="text-center align-middle">
                                    <input type="radio" class="vi-no" name="results[{{ $item->id }}][is_compliant]" value="0" {{ (string)$val === '0' ? 'checked' : '' }}>
                                </td>
                                <td>
                                    <input type="text" name="results[{{ $item->id }}][comments]" class="form-control form-control-sm" maxlength="500" value="{{ $cmt }}" placeholder="Optional remarks...">
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="d-flex justify-content-end mb-4">
        <a href="{{ $vi ? route('vehicle-inspections.show', $vi->id) : route('vehicle-inspections.index') }}" class="btn btn-outline-secondary btn-sm mr-2">Cancel</a>
        <button type="submit" class="btn btn-info btn-sm font-weight-bold px-4"><i class="fas fa-save mr-1"></i> Save Inspection</button>
    </div>
</form>

@push('scripts')
<script>
$(document).on('click', '#btnMarkAllYes', function () {
    $('.vi-yes').prop('checked', true);
});
</script>
@endpush
