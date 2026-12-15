@extends('layouts.app')
@section('title', 'Cut Shapes — Master Files')

@section('content')
@include('layouts.master_navbar')

<div class="page-header d-flex align-items-center justify-content-between">
    <h1><i class="fas fa-shapes mr-2 text-info"></i>Cut Shapes</h1>
    <button class="btn btn-info btn-sm px-3 font-weight-bold shadow-sm" id="btnAdd">
        <i class="fas fa-plus mr-1"></i> New Cut Shape
    </button>
</div>

<div class="card shadow-sm border-0">
    <div class="card-body p-3">
        <div class="table-responsive">
            <table id="masterTable" class="table table-bordered table-striped table-hover table-sm w-100 mb-0" style="font-size:.875rem;">
                <thead class="thead-light">
                    <tr>
                        <th style="width:40px">#</th><th style="width:120px">CODE</th><th>NAME</th><th>DESCRIPTION</th>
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
                <div class="mb-3">
                    <label class="small font-weight-bold">Name <span class="text-danger">*</span></label>
                    <input type="text" class="form-control form-control-sm" name="name" required maxlength="100">
                </div>
                <div>
                    <label class="small font-weight-bold">Description</label>
                    <textarea class="form-control form-control-sm" name="description" rows="2" maxlength="1000"></textarea>
                </div>
            </div>
            @include('partials.master_modal_footer')
        </form>
    </div>
</div>
@endsection

@include('partials.master_crud', [
    'base' => url('master/cut-shapes'), 'noun' => 'Cut Shape',
    'columns' => ['id', 'code', 'name', 'description', 'status', 'actions'],
])
