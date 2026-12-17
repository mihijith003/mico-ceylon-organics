@extends('layouts.app')
@section('title', 'Grades — Master Files')

@section('content')
@include('layouts.master_navbar')

<div class="page-header d-flex align-items-center justify-content-between">
    <h1><i class="fas fa-medal mr-2 text-info"></i>Grades</h1>
    <button class="btn btn-info btn-sm px-3 font-weight-bold shadow-sm" id="btnAdd">
        <i class="fas fa-plus mr-1"></i> New Grade
    </button>
</div>

<div class="alert alert-warning small py-2">
    <i class="fas fa-exclamation-triangle mr-1"></i>
    <strong>The factory must confirm the real grade definitions.</strong>
    Grades A, B and C use the factory's wording (Perfect, Slightly damaged, Heavy damage); how each one is judged in practice still needs to be agreed. Everything here can be edited.
    A grade is either <em>Sellable</em> (becomes stock) or <em>Reject</em> (waste, never stock). A lower order number means a better grade; the best sellable grade is the one counted as "A-grade" in reports.
</div>

<div class="card shadow-sm border-0">
    <div class="card-body p-3">
        <div class="table-responsive">
            <table id="masterTable" class="table table-bordered table-striped table-hover table-sm w-100 mb-0" style="font-size:.875rem;">
                <thead class="thead-light">
                    <tr>
                        <th style="width:40px">#</th><th style="width:110px">CODE</th><th>NAME</th><th>DESCRIPTION</th>
                        <th style="width:130px">TYPE</th><th style="width:70px">ORDER</th>
                        <th style="width:100px">STATUS</th><th style="width:100px" class="text-right">ACTIONS</th>
                    </tr>
                </thead>
                <tbody></tbody>
            </table>
        </div>
    </div>
</div>

<div class="modal fade" id="masterModal" tabindex="-1">
    <div class="modal-dialog">
        <form class="modal-content" id="masterForm">
            <div class="modal-header py-2">
                <h5 class="modal-title font-weight-bold"></h5>
                <button type="button" class="close" data-dismiss="modal"><span>&times;</span></button>
            </div>
            <div class="modal-body">
                <div class="form-row">
                    <div class="form-group col-5">
                        <label class="small font-weight-bold">Code <span class="text-danger">*</span></label>
                        <input type="text" class="form-control form-control-sm text-uppercase" name="code" required maxlength="20" placeholder="GRD-A">
                    </div>
                    <div class="form-group col-7">
                        <label class="small font-weight-bold">Name <span class="text-danger">*</span></label>
                        <input type="text" class="form-control form-control-sm" name="name" required maxlength="100" placeholder="Grade A">
                    </div>
                </div>
                <div class="form-group">
                    <label class="small font-weight-bold">Description</label>
                    <textarea class="form-control form-control-sm" name="description" rows="2" maxlength="1000"></textarea>
                </div>
                <div class="form-row">
                    <div class="form-group col-7">
                        <label class="small font-weight-bold">Type <span class="text-danger">*</span></label>
                        <select class="form-control form-control-sm" name="type" required>
                            <option value="sellable">Sellable (becomes stock)</option>
                            <option value="reject">Reject (waste, no stock)</option>
                        </select>
                    </div>
                    <div class="form-group col-5">
                        <label class="small font-weight-bold">Order <span class="text-danger">*</span></label>
                        <input type="number" class="form-control form-control-sm" name="sort_order" required min="0" max="65535" value="0">
                    </div>
                </div>
                <small class="text-muted">Code and type cannot be changed once the grade has been used.</small>
            </div>
            @include('partials.master_modal_footer')
        </form>
    </div>
</div>
@endsection

@include('partials.master_crud', [
    'base' => url('master/grades'), 'noun' => 'Grade',
    'columns' => ['id', 'code', 'name', 'description', 'type', 'sort_order', 'status', 'actions'],
])
