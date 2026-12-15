@extends('layouts.app')
@section('title', 'Employees — Master Files')

@section('content')
@include('layouts.master_navbar')

<div class="page-header d-flex align-items-center justify-content-between">
    <h1><i class="fas fa-id-badge mr-2 text-info"></i>Employees</h1>
    <button class="btn btn-info btn-sm px-3 font-weight-bold shadow-sm" id="btnAdd">
        <i class="fas fa-plus mr-1"></i> New Employee
    </button>
</div>

<div class="card shadow-sm border-0">
    <div class="card-body p-3">
        <div class="table-responsive">
            <table id="masterTable" class="table table-bordered table-striped table-hover table-sm w-100 mb-0" style="font-size:.875rem;">
                <thead class="thead-light">
                    <tr>
                        <th style="width:40px">#</th><th style="width:120px">CODE</th><th>NAME</th><th>DESIGNATION</th>
                        <th>PHONE</th><th>USER ACCOUNT</th><th style="width:100px">STATUS</th><th style="width:100px" class="text-right">ACTIONS</th>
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
                    <input type="text" class="form-control form-control-sm" name="name" required maxlength="150">
                </div>
                <div class="mb-3">
                    <label class="small font-weight-bold">Designation <span class="text-danger">*</span></label>
                    <select class="form-control form-control-sm" name="designation" required>
                        <option value="">— Select —</option>
                        @foreach($designations as $value => $label)
                            <option value="{{ $value }}">{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="mb-3">
                    <label class="small font-weight-bold">Phone</label>
                    <input type="text" class="form-control form-control-sm" name="phone" maxlength="30">
                </div>
                <div>
                    <label class="small font-weight-bold">User Account</label>
                    <select class="form-control form-control-sm" name="user_id">
                        <option value="">— None —</option>
                        @foreach($users as $u)
                            <option value="{{ $u->id }}">{{ $u->name }} ({{ $u->email }})</option>
                        @endforeach
                    </select>
                    <small class="text-muted">Optional. Admin and Production Staff accounts only.</small>
                </div>
            </div>
            @include('partials.master_modal_footer')
        </form>
    </div>
</div>
@endsection

@include('partials.master_crud', [
    'base' => url('master/employees'), 'noun' => 'Employee',
    'columns' => ['id', 'employee_code', 'name', 'designation', 'phone', 'user', 'status', 'actions'],
])
