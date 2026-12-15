@extends('layouts.app')
@section('title', 'Dryers — Master Files')

@section('content')
@include('layouts.master_navbar')

<div class="page-header d-flex align-items-center justify-content-between">
    <h1><i class="fas fa-fire mr-2 text-info"></i>Dryers</h1>
    <button class="btn btn-info btn-sm px-3 font-weight-bold shadow-sm" id="btnAdd">
        <i class="fas fa-plus mr-1"></i> New Dryer
    </button>
</div>

<div class="card shadow-sm border-0">
    <div class="card-body p-3">
        <div class="table-responsive">
            <table id="masterTable" class="table table-bordered table-striped table-hover table-sm w-100 mb-0" style="font-size:.875rem;">
                <thead class="thead-light">
                    <tr>
                        <th style="width:40px">#</th><th style="width:100px">CODE</th><th>NAME</th><th>CAPACITY (KG)</th>
                        <th>TEMPERATURE RANGE</th><th>STATE</th><th style="width:100px">STATUS</th><th style="width:100px" class="text-right">ACTIONS</th>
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
                <div class="mb-3">
                    <label class="small font-weight-bold">Capacity (kg)</label>
                    <input type="number" step="0.001" min="0" class="form-control form-control-sm" name="capacity_kg">
                </div>
                <div class="form-row mb-3">
                    <div class="col">
                        <label class="small font-weight-bold">Min Temperature (°C)</label>
                        <input type="number" step="0.1" min="0" max="300" class="form-control form-control-sm" name="min_temp_c">
                    </div>
                    <div class="col">
                        <label class="small font-weight-bold">Max Temperature (°C)</label>
                        <input type="number" step="0.1" min="0" max="300" class="form-control form-control-sm" name="max_temp_c">
                    </div>
                </div>
                <div>
                    <label class="small font-weight-bold">State</label>
                    <select class="form-control form-control-sm" name="status">
                        <option value="available">Available</option>
                        <option value="maintenance">Maintenance</option>
                    </select>
                </div>
            </div>
            @include('partials.master_modal_footer')
        </form>
    </div>
</div>
@endsection

@include('partials.master_crud', [
    'base' => url('master/dryers'), 'noun' => 'Dryer',
    'columns' => ['id', 'dryer_code', 'name', 'capacity', 'range', 'state', 'status', 'actions'],
])
