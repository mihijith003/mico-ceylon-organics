@extends('layouts.app')
@section('title', 'Edit Item — Master Files')

@section('content')
@include('layouts.master_navbar')

<div class="page-header d-flex align-items-center justify-content-between">
    <div>
        <h1><i class="fas fa-boxes mr-2 text-info"></i>Edit Item</h1>
        <small class="text-muted">{{ $item->item_code }}</small>
    </div>
    <a href="{{ route('master.items.index') }}" class="btn btn-outline-secondary btn-sm">
        <i class="fas fa-arrow-left mr-1"></i> Back
    </a>
</div>

<form id="itemEditForm" method="POST" action="{{ route('master.items.update', $item) }}">
    @csrf @method('PUT')
    <div class="row">
        <div class="col-lg-8">
            <div class="card shadow-sm border-0 mb-3">
                <div class="card-header py-2 bg-transparent border-bottom">
                    <h6 class="mb-0 font-weight-bold">Item Details</h6>
                </div>
                <div class="card-body">
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="small font-weight-bold">Name <span class="text-danger">*</span></label>
                            <input type="text" class="form-control form-control-sm @error('name') is-invalid @enderror"
                                name="name" value="{{ old('name', $item->name) }}" required maxlength="200">
                            @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="small font-weight-bold">Item Type <span class="text-danger">*</span></label>
                            <select class="form-control form-control-sm @error('item_type') is-invalid @enderror" name="item_type" required>
                                <option value="">— Select Type —</option>
                                <option value="raw_fruit" {{ old('item_type', $item->item_type) == 'raw_fruit' ? 'selected' : '' }}>Raw Fruit</option>
                                <option value="finished_product" {{ old('item_type', $item->item_type) == 'finished_product' ? 'selected' : '' }}>Finished Product</option>
                                <option value="packaging" {{ old('item_type', $item->item_type) == 'packaging' ? 'selected' : '' }}>Packaging</option>
                            </select>
                            @error('item_type')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="small font-weight-bold">Category</label>
                            <select class="form-control form-control-sm @error('item_category_id') is-invalid @enderror" name="item_category_id">
                                <option value="">— None —</option>
                                @foreach($categories as $cat)
                                    <option value="{{ $cat->id }}" {{ old('item_category_id', $item->item_category_id) == $cat->id ? 'selected' : '' }}>
                                        {{ $cat->code }} — {{ $cat->name }}
                                    </option>
                                @endforeach
                            </select>
                            @error('item_category_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="small font-weight-bold">Unit of Measure <span class="text-danger">*</span></label>
                            <select class="form-control form-control-sm @error('uom_id') is-invalid @enderror" name="uom_id" required>
                                <option value="">— Select UOM —</option>
                                @foreach($uoms as $uom)
                                    <option value="{{ $uom->id }}" {{ old('uom_id', $item->uom_id) == $uom->id ? 'selected' : '' }}>
                                        {{ $uom->code }} — {{ $uom->name }}
                                    </option>
                                @endforeach
                            </select>
                            @error('uom_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="small font-weight-bold">Fruit Variety</label>
                            <input type="text" class="form-control form-control-sm @error('fruit_variety') is-invalid @enderror"
                                name="fruit_variety" value="{{ old('fruit_variety', $item->fruit_variety) }}" maxlength="150">
                            @error('fruit_variety')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="small font-weight-bold">Shelf Life (days)</label>
                            <input type="number" class="form-control form-control-sm @error('shelf_life_days') is-invalid @enderror"
                                name="shelf_life_days" value="{{ old('shelf_life_days', $item->shelf_life_days) }}" min="0">
                            @error('shelf_life_days')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        @include('items._production_fields')
                        <div class="col-12 mb-3">
                            <label class="small font-weight-bold">Description</label>
                            <textarea class="form-control form-control-sm @error('description') is-invalid @enderror"
                                name="description" rows="2">{{ old('description', $item->description) }}</textarea>
                            @error('description')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-lg-4">
            <div class="card shadow-sm border-0 mb-3">
                <div class="card-header py-2 bg-transparent border-bottom">
                    <h6 class="mb-0 font-weight-bold">Pricing & Stock</h6>
                </div>
                <div class="card-body">
                    <div class="mb-3">
                        <label class="small font-weight-bold">Standard Cost (Rs.)</label>
                        <input type="number" step="0.0001" min="0" class="form-control form-control-sm @error('standard_cost') is-invalid @enderror"
                            name="standard_cost" value="{{ old('standard_cost', $item->standard_cost) }}">
                        @error('standard_cost')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="mb-3">
                        <label class="small font-weight-bold">Selling Price (Rs.)</label>
                        <input type="number" step="0.0001" min="0" class="form-control form-control-sm @error('selling_price') is-invalid @enderror"
                            name="selling_price" value="{{ old('selling_price', $item->selling_price) }}">
                        @error('selling_price')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="mb-3">
                        <label class="small font-weight-bold">Reorder Level</label>
                        <input type="number" step="0.001" min="0" class="form-control form-control-sm @error('reorder_level') is-invalid @enderror"
                            name="reorder_level" value="{{ old('reorder_level', $item->reorder_level) }}">
                        @error('reorder_level')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                </div>
            </div>

            <div class="card shadow-sm border-0 mb-3">
                <div class="card-body d-flex justify-content-end">
                    <a href="{{ route('master.items.index') }}" class="btn btn-outline-secondary btn-sm mr-2">Cancel</a>
                    <button type="submit" class="btn btn-info btn-sm font-weight-bold px-4">
                        <i class="fas fa-save mr-1"></i> Save Changes
                    </button>
                </div>
            </div>
        </div>
    </div>
</form>
@endsection
