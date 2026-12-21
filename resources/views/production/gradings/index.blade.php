@extends('layouts.app')
@section('title', 'Grading')

@section('content')
@include('layouts.production_navbar')

<div class="page-header d-flex align-items-center justify-content-between">
    <h1><i class="fas fa-medal mr-2 text-warning"></i>Grading</h1>
    <small class="text-muted">Grade a batch from its page, once its drying is finished.</small>
</div>

<div class="card shadow-sm border-0">
    <div class="card-body p-3">
        <div class="row mb-2">
            <div class="col-md-2 mb-1"><input type="date" id="fFrom" class="form-control form-control-sm" title="Graded from"></div>
            <div class="col-md-2 mb-1"><input type="date" id="fTo" class="form-control form-control-sm" title="Graded to"></div>
            <div class="col-md-2 mb-1">
                <select id="fFruit" class="form-control form-control-sm"><option value="">All Fruit</option>@foreach($fruits as $f)<option value="{{ $f->id }}">{{ $f->name }}</option>@endforeach</select>
            </div>
            <div class="col-md-2 mb-1">
                <select id="fGrade" class="form-control form-control-sm"><option value="">All Grades</option>@foreach($grades as $g)<option value="{{ $g->id }}">{{ $g->code }} {{ $g->name }}</option>@endforeach</select>
            </div>
            <div class="col-md-2 mb-1">
                <select id="fStatus" class="form-control form-control-sm"><option value="">All</option><option value="draft">Draft</option><option value="finalized">Finalized</option></select>
            </div>
            <div class="col-md-1 mb-1"><button id="btnReset" class="btn btn-outline-secondary btn-sm w-100" title="Reset"><i class="fas fa-redo"></i></button></div>
        </div>
        <div class="table-responsive">
            <table id="gradingTable" class="table table-bordered table-striped table-hover table-sm nowrap w-100 mb-0" style="font-size:.85rem;">
                <thead class="thead-light">
                    <tr><th style="width:40px">#</th><th>BATCH</th><th>PRODUCT</th><th>FRUIT</th><th>GRADED</th><th class="text-right">DRIED (KG)</th><th class="text-right">GRADED (KG)</th><th>BY GRADE (KG)</th><th class="text-right">REJECT</th><th>STATUS</th><th></th></tr>
                </thead>
                <tbody></tbody>
            </table>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
$(function () {
    var table = $('#gradingTable').DataTable({
        processing: true, serverSide: true, ordering: false,
        ajax: {
            url: "{{ route('production.gradings.data') }}", type: 'POST',
            headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') },
            data: function (d) { d.from = $('#fFrom').val(); d.to = $('#fTo').val(); d.raw_item_id = $('#fFruit').val(); d.grade_id = $('#fGrade').val(); d.status = $('#fStatus').val(); }
        },
        columns: [
            { data: 'id' }, { data: 'batch' }, { data: 'product' }, { data: 'fruit' }, { data: 'date' },
            { data: 'dried', className: 'text-right' }, { data: 'graded', className: 'text-right' }, { data: 'mix' },
            { data: 'reject', className: 'text-right' }, { data: 'status' }, { data: 'actions', className: 'text-right' }
        ]
    });
    $('#fFrom, #fTo, #fFruit, #fGrade, #fStatus').on('change', function () { table.draw(); });
    $('#btnReset').on('click', function () { $('#fFrom, #fTo, #fFruit, #fGrade, #fStatus').val(''); table.draw(); });
});
</script>
@endpush
