@extends('layouts.app')
@section('title', 'Edit User — Master Files')

@section('content')
@include('layouts.master_navbar')

<div class="page-header d-flex align-items-center justify-content-between">
    <h1><i class="fas fa-user-cog mr-2 text-dark"></i>Edit User</h1>
    <a href="{{ route('master.users.index') }}" class="btn btn-outline-secondary btn-sm">
        <i class="fas fa-arrow-left mr-1"></i> Back
    </a>
</div>

<div class="row justify-content-center">
    <div class="col-lg-7">
        <div class="card shadow-sm border-0">
            <div class="card-header py-2 bg-transparent border-bottom d-flex justify-content-between align-items-center">
                <h6 class="mb-0 font-weight-bold">User Details</h6>
                <small class="text-muted">{{ $user->email }}</small>
            </div>
            <div class="card-body">
                <form method="POST" action="{{ route('master.users.update', $user) }}">
                    @csrf @method('PUT')
                    <div class="mb-3">
                        <label class="small font-weight-bold">Full Name <span class="text-danger">*</span></label>
                        <input type="text" class="form-control form-control-sm @error('name') is-invalid @enderror"
                            name="name" value="{{ old('name', $user->name) }}" required maxlength="255">
                        @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="mb-3">
                        <label class="small font-weight-bold">Email <span class="text-danger">*</span></label>
                        <input type="email" class="form-control form-control-sm @error('email') is-invalid @enderror"
                            name="email" value="{{ old('email', $user->email) }}" required maxlength="255">
                        @error('email')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="small font-weight-bold">New Password <small class="text-muted">(leave blank to keep)</small></label>
                            <input type="password" class="form-control form-control-sm @error('password') is-invalid @enderror"
                                name="password" minlength="8">
                            @error('password')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="small font-weight-bold">Confirm Password</label>
                            <input type="password" class="form-control form-control-sm" name="password_confirmation">
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="small font-weight-bold">Role <span class="text-danger">*</span></label>
                        @php $currentRole = $user->roles->first()?->name; @endphp
                        <select class="form-control form-control-sm @error('role') is-invalid @enderror"
                            name="role" id="roleSelect" required>
                            <option value="">— Select Role —</option>
                            <option value="Admin" {{ old('role', $currentRole) == 'Admin' ? 'selected' : '' }}>Admin</option>
                            <option value="Supplier" {{ old('role', $currentRole) == 'Supplier' ? 'selected' : '' }}>Supplier</option>
                            <option value="Customer" {{ old('role', $currentRole) == 'Customer' ? 'selected' : '' }}>Customer</option>
                            <option value="Production Staff" {{ old('role', $currentRole) == 'Production Staff' ? 'selected' : '' }}>Production Staff</option>
                        </select>
                        @error('role')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="mb-3 d-none" id="supplierLinkGroup">
                        <label class="small font-weight-bold">Link to Supplier</label>
                        <select class="form-control form-control-sm @error('supplier_id') is-invalid @enderror" name="supplier_id">
                            <option value="">— None —</option>
                            @foreach($suppliers as $s)
                                <option value="{{ $s->id }}" {{ old('supplier_id', $user->supplier_id) == $s->id ? 'selected' : '' }}>
                                    {{ $s->supplier_code }} — {{ $s->name }}
                                </option>
                            @endforeach
                        </select>
                        @error('supplier_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="mb-3 d-none" id="customerLinkGroup">
                        <label class="small font-weight-bold">Link to Customer <span class="text-danger">*</span></label>
                        <select class="form-control form-control-sm @error('customer_id') is-invalid @enderror" name="customer_id">
                            <option value="">— None —</option>
                            @foreach($customers as $c)
                                <option value="{{ $c->id }}" {{ old('customer_id', $user->customer_id) == $c->id ? 'selected' : '' }}>
                                    {{ $c->customer_code }} — {{ $c->name }}
                                </option>
                            @endforeach
                        </select>
                        @error('customer_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="d-flex justify-content-end">
                        <a href="{{ route('master.users.index') }}" class="btn btn-outline-secondary btn-sm mr-2">Cancel</a>
                        <button type="submit" class="btn btn-dark btn-sm font-weight-bold px-4">
                            <i class="fas fa-save mr-1"></i> Save Changes
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
$('#roleSelect').on('change', function () {
    var v = $(this).val();
    $('#supplierLinkGroup').toggleClass('d-none', v !== 'Supplier');
    $('#customerLinkGroup').toggleClass('d-none', v !== 'Customer');
    $('#customerLinkGroup select').prop('required', v === 'Customer');
}).trigger('change');
</script>
@endpush
