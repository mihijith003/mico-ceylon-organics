<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\SupplierController;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\UomController;
use App\Http\Controllers\StorageLocationController;
use App\Http\Controllers\ItemCategoryController;
use App\Http\Controllers\ItemController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\SupplierPortalController;
use App\Http\Controllers\CustomerPortalController;
use App\Http\Controllers\PurchaseOrderController;
use App\Http\Controllers\GrnController;
use App\Http\Controllers\StockController;
use App\Http\Controllers\StockBatchController;
use App\Http\Controllers\StockTransactionController;
use App\Http\Controllers\DailyFruitBatchController;
use App\Http\Controllers\ProductionOrderController;
use App\Http\Controllers\VehicleInspectionChecklistController;
use App\Http\Controllers\VehicleInspectionController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\EmployeeController;
use App\Http\Controllers\CutShapeController;
use App\Http\Controllers\DryerController;
use App\Http\Controllers\SalesOrderController;
use App\Http\Controllers\SalesProductionOrderController;
use App\Http\Controllers\ProductionBatchController;
use App\Http\Controllers\CuttingLogController;
use App\Http\Controllers\DryingRunController;
use App\Http\Controllers\TemperatureController;
use App\Http\Controllers\CustomerOrderController;

Route::get('/', function () {
    return redirect()->route('login');
});

// -- Admin --
Route::middleware(['auth', 'role:Admin'])->group(function () {

    Route::get('/dashboard', [DashboardController::class, 'index'])->name('master.dashboard');

    // Suppliers
    Route::get    ('/master/suppliers',                  [SupplierController::class, 'index']       )->name('master.suppliers.index');
    Route::post   ('/master/suppliers/data',             [SupplierController::class, 'getData']     )->name('master.suppliers.data');
    Route::post   ('/master/suppliers',                  [SupplierController::class, 'store']       )->name('master.suppliers.store');
    Route::get    ('/master/suppliers/{id}',             [SupplierController::class, 'show']        )->name('master.suppliers.show');
    Route::put    ('/master/suppliers/{id}',             [SupplierController::class, 'update']      )->name('master.suppliers.update');
    Route::post   ('/master/suppliers/{id}/toggle',      [SupplierController::class, 'toggleStatus'])->name('master.suppliers.toggle');
    Route::get    ('/master/suppliers/{id}/edit-data',   [SupplierController::class, 'editData']    )->name('master.suppliers.edit-data');

    // Customers
    Route::get    ('/master/customers',                  [CustomerController::class, 'index']       )->name('master.customers.index');
    Route::post   ('/master/customers/data',             [CustomerController::class, 'getData']     )->name('master.customers.data');
    Route::post   ('/master/customers',                  [CustomerController::class, 'store']       )->name('master.customers.store');
    Route::get    ('/master/customers/{id}',             [CustomerController::class, 'show']        )->name('master.customers.show');
    Route::put    ('/master/customers/{id}',             [CustomerController::class, 'update']      )->name('master.customers.update');
    Route::post   ('/master/customers/{id}/toggle',      [CustomerController::class, 'toggleStatus'])->name('master.customers.toggle');
    Route::get    ('/master/customers/{id}/edit-data',   [CustomerController::class, 'editData']    )->name('master.customers.edit-data');

    // Units of Measure
    Route::get    ('/master/uoms',                       [UomController::class, 'index']            )->name('master.uoms.index');
    Route::post   ('/master/uoms/data',                  [UomController::class, 'getData']          )->name('master.uoms.data');
    Route::post   ('/master/uoms',                       [UomController::class, 'store']            )->name('master.uoms.store');
    Route::put    ('/master/uoms/{id}',                  [UomController::class, 'update']           )->name('master.uoms.update');
    Route::post   ('/master/uoms/{id}/toggle',           [UomController::class, 'toggleStatus']     )->name('master.uoms.toggle');
    Route::get    ('/master/uoms/{id}/edit-data',        [UomController::class, 'editData']         )->name('master.uoms.edit-data');

    // Storage Locations
    Route::get    ('/master/storage-locations',                  [StorageLocationController::class, 'index']        )->name('master.storage-locations.index');
    Route::post   ('/master/storage-locations/data',             [StorageLocationController::class, 'getData']      )->name('master.storage-locations.data');
    Route::post   ('/master/storage-locations',                  [StorageLocationController::class, 'store']        )->name('master.storage-locations.store');
    Route::put    ('/master/storage-locations/{id}',             [StorageLocationController::class, 'update']       )->name('master.storage-locations.update');
    Route::post   ('/master/storage-locations/{id}/toggle',      [StorageLocationController::class, 'toggleStatus'] )->name('master.storage-locations.toggle');
    Route::get    ('/master/storage-locations/{id}/edit-data',   [StorageLocationController::class, 'editData']     )->name('master.storage-locations.edit-data');

    // Item Categories
    Route::get    ('/master/item-categories',                  [ItemCategoryController::class, 'index']        )->name('master.item-categories.index');
    Route::post   ('/master/item-categories/data',             [ItemCategoryController::class, 'getData']      )->name('master.item-categories.data');
    Route::post   ('/master/item-categories',                  [ItemCategoryController::class, 'store']        )->name('master.item-categories.store');
    Route::put    ('/master/item-categories/{id}',             [ItemCategoryController::class, 'update']       )->name('master.item-categories.update');
    Route::post   ('/master/item-categories/{id}/toggle',      [ItemCategoryController::class, 'toggleStatus'] )->name('master.item-categories.toggle');
    Route::get    ('/master/item-categories/{id}/edit-data',   [ItemCategoryController::class, 'editData']     )->name('master.item-categories.edit-data');

    // Items (full pages)
    Route::get    ('/master/items',                  [ItemController::class, 'index']        )->name('master.items.index');
    Route::post   ('/master/items/data',             [ItemController::class, 'getData']      )->name('master.items.data');
    Route::get    ('/master/items/create',           [ItemController::class, 'create']       )->name('master.items.create');
    Route::post   ('/master/items',                  [ItemController::class, 'store']        )->name('master.items.store');
    Route::get    ('/master/items/{id}',             [ItemController::class, 'show']         )->name('master.items.show');
    Route::get    ('/master/items/{id}/edit',        [ItemController::class, 'edit']         )->name('master.items.edit');
    Route::put    ('/master/items/{id}',             [ItemController::class, 'update']       )->name('master.items.update');
    Route::post   ('/master/items/{id}/toggle',      [ItemController::class, 'toggleStatus'] )->name('master.items.toggle');

    // Purchase Orders
    Route::get    ('/purchase-orders',                                  [PurchaseOrderController::class, 'index']          )->name('purchase-orders.index');
    Route::post   ('/purchase-orders/data',                             [PurchaseOrderController::class, 'getData']        )->name('purchase-orders.data');
    Route::get    ('/purchase-orders/create',                           [PurchaseOrderController::class, 'create']         )->name('purchase-orders.create');
    Route::post   ('/purchase-orders',                                  [PurchaseOrderController::class, 'store']          )->name('purchase-orders.store');
    Route::get    ('/purchase-orders/supplier/{supplierId}/items',      [PurchaseOrderController::class, 'getSupplierItems'])->name('purchase-orders.supplier-items');
    Route::get    ('/purchase-orders/{id}',                             [PurchaseOrderController::class, 'show']           )->name('purchase-orders.show');
    Route::get    ('/purchase-orders/{id}/edit',                        [PurchaseOrderController::class, 'edit']           )->name('purchase-orders.edit');
    Route::put    ('/purchase-orders/{id}',                             [PurchaseOrderController::class, 'update']         )->name('purchase-orders.update');
    Route::post   ('/purchase-orders/{id}/issue',                       [PurchaseOrderController::class, 'issue']          )->name('purchase-orders.issue');
    Route::post   ('/purchase-orders/{id}/cancel',                      [PurchaseOrderController::class, 'cancel']         )->name('purchase-orders.cancel');

    // Goods Received Notes
    Route::get    ('/grns',                    [GrnController::class, 'index']     )->name('grns.index');
    Route::post   ('/grns/data',               [GrnController::class, 'getData']   )->name('grns.data');
    Route::get    ('/grns/create',             [GrnController::class, 'create']    )->name('grns.create');
    Route::post   ('/grns',                    [GrnController::class, 'store']     )->name('grns.store');
    Route::get    ('/grns/po/{poId}/items',    [GrnController::class, 'getPoItems'])->name('grns.po-items');
    Route::get    ('/grns/{id}',               [GrnController::class, 'show']      )->name('grns.show');
    Route::get    ('/grns/{id}/edit',          [GrnController::class, 'edit']      )->name('grns.edit');
    Route::put    ('/grns/{id}',               [GrnController::class, 'update']    )->name('grns.update');
    Route::post   ('/grns/{id}/complete',      [GrnController::class, 'complete']  )->name('grns.complete');
    Route::delete ('/grns/{id}',               [GrnController::class, 'destroy']   )->name('grns.destroy');

    // Stock & Inventory
    Route::get    ('/stock',                   [StockController::class, 'index']               )->name('stock.index');
    Route::post   ('/stock/data',              [StockController::class, 'getData']             )->name('stock.data');
    Route::get    ('/stock/item/{itemId}',     [StockController::class, 'showItem']            )->name('stock.item.show');
    Route::post   ('/stock/adjust',            [StockController::class, 'adjust']              )->name('stock.adjust');
    Route::post   ('/stock/transfer',          [StockController::class, 'transfer']            )->name('stock.transfer');
    Route::get    ('/stock/batches',           [StockBatchController::class, 'index']          )->name('stock.batches.index');
    Route::post   ('/stock/batches/data',      [StockBatchController::class, 'getData']        )->name('stock.batches.data');
    Route::get    ('/stock/batches/{id}',      [StockBatchController::class, 'show']           )->name('stock.batches.show');
    Route::get    ('/stock/transactions',      [StockTransactionController::class, 'index']    )->name('stock.transactions.index');
    Route::post   ('/stock/transactions/data', [StockTransactionController::class, 'getData']  )->name('stock.transactions.data');
    Route::get('/stock/print-summary', [StockController::class, 'printSummary'])->name('stock.print-summary');
    // Daily Fruit Batches
    Route::get    ('/daily-batches',               [DailyFruitBatchController::class, 'index']      )->name('daily-batches.index');
    Route::post   ('/daily-batches/data',          [DailyFruitBatchController::class, 'getData']    )->name('daily-batches.data');
    Route::post   ('/daily-batches/consolidate',   [DailyFruitBatchController::class, 'consolidate'])->name('daily-batches.consolidate');
    Route::get    ('/daily-batches/{id}',          [DailyFruitBatchController::class, 'show']       )->name('daily-batches.show');
    Route::put    ('/daily-batches/{id}',          [DailyFruitBatchController::class, 'updateLabel'])->name('daily-batches.update');

    // Production & Costing Orders
    Route::get    ('/production-orders',                [ProductionOrderController::class, 'index']   )->name('production-orders.index');
    Route::post   ('/production-orders/data',           [ProductionOrderController::class, 'getData'] )->name('production-orders.data');
    Route::get    ('/production-orders/create',         [ProductionOrderController::class, 'create']  )->name('production-orders.create');
    Route::post   ('/production-orders',                [ProductionOrderController::class, 'store']   )->name('production-orders.store');
    Route::get    ('/production-orders/{id}',           [ProductionOrderController::class, 'show']    )->name('production-orders.show');
    Route::get    ('/production-orders/{id}/edit',      [ProductionOrderController::class, 'edit']    )->name('production-orders.edit');
    Route::put    ('/production-orders/{id}',           [ProductionOrderController::class, 'update']  )->name('production-orders.update');
    Route::post   ('/production-orders/{id}/complete',  [ProductionOrderController::class, 'complete'])->name('production-orders.complete');
    Route::post   ('/production-orders/{id}/cancel',    [ProductionOrderController::class, 'cancel']  )->name('production-orders.cancel');

    // Inspection Checklist Master
    Route::get    ('/master/inspection-checklist',               [VehicleInspectionChecklistController::class, 'index']       )->name('master.inspection-checklist.index');
    Route::post   ('/master/inspection-checklist/data',          [VehicleInspectionChecklistController::class, 'getData']     )->name('master.inspection-checklist.data');
    Route::post   ('/master/inspection-checklist',               [VehicleInspectionChecklistController::class, 'store']       )->name('master.inspection-checklist.store');
    Route::get    ('/master/inspection-checklist/{id}/edit-data',[VehicleInspectionChecklistController::class, 'editData']    )->name('master.inspection-checklist.edit-data');
    Route::put    ('/master/inspection-checklist/{id}',          [VehicleInspectionChecklistController::class, 'update']      )->name('master.inspection-checklist.update');
    Route::post   ('/master/inspection-checklist/{id}/toggle',   [VehicleInspectionChecklistController::class, 'toggleStatus'])->name('master.inspection-checklist.toggle');

    // Vehicle Inspections
    Route::get    ('/vehicle-inspections',         [VehicleInspectionController::class, 'index']  )->name('vehicle-inspections.index');
    Route::post   ('/vehicle-inspections/data',    [VehicleInspectionController::class, 'getData'])->name('vehicle-inspections.data');
    Route::get    ('/vehicle-inspections/create',  [VehicleInspectionController::class, 'create'] )->name('vehicle-inspections.create');
    Route::post   ('/vehicle-inspections',         [VehicleInspectionController::class, 'store']  )->name('vehicle-inspections.store');
    Route::get    ('/vehicle-inspections/{id}',    [VehicleInspectionController::class, 'show']   )->name('vehicle-inspections.show');
    Route::get    ('/vehicle-inspections/{id}/edit',[VehicleInspectionController::class, 'edit']  )->name('vehicle-inspections.edit');
    Route::put    ('/vehicle-inspections/{id}',    [VehicleInspectionController::class, 'update'] )->name('vehicle-inspections.update');
    Route::delete ('/vehicle-inspections/{id}',    [VehicleInspectionController::class, 'destroy'])->name('vehicle-inspections.destroy');
    Route::get    ('/vehicle-inspections/{id}/print', [VehicleInspectionController::class, 'printPdf'])->name('vehicle-inspections.print');
    // Production masters
    foreach ([
        'employees'  => EmployeeController::class,
        'cut-shapes' => CutShapeController::class,
        'dryers'     => DryerController::class,
    ] as $master => $controller) {
        Route::get ("/master/{$master}",                  [$controller, 'index']       )->name("master.{$master}.index");
        Route::post("/master/{$master}/data",             [$controller, 'getData']     )->name("master.{$master}.data");
        Route::post("/master/{$master}",                  [$controller, 'store']       )->name("master.{$master}.store");
        Route::get ("/master/{$master}/{id}/edit-data",   [$controller, 'editData']    )->name("master.{$master}.edit-data");
        Route::put ("/master/{$master}/{id}",             [$controller, 'update']      )->name("master.{$master}.update");
        Route::post("/master/{$master}/{id}/toggle",      [$controller, 'toggleStatus'])->name("master.{$master}.toggle");
    }

    // Sales Orders
    Route::get ('/sales-orders',                         [SalesOrderController::class, 'index']  )->name('sales-orders.index');
    Route::post('/sales-orders/data',                    [SalesOrderController::class, 'getData'])->name('sales-orders.data');
    Route::get ('/sales-orders/create',                  [SalesOrderController::class, 'create'] )->name('sales-orders.create');
    Route::post('/sales-orders',                         [SalesOrderController::class, 'store']  )->name('sales-orders.store');
    Route::get ('/sales-orders/{salesOrder}',            [SalesOrderController::class, 'show']   )->name('sales-orders.show');
    Route::get ('/sales-orders/{salesOrder}/edit',       [SalesOrderController::class, 'edit']   )->name('sales-orders.edit');
    Route::put ('/sales-orders/{salesOrder}',            [SalesOrderController::class, 'update'] )->name('sales-orders.update');
    Route::post('/sales-orders/{salesOrder}/submit',     [SalesOrderController::class, 'submit'] )->name('sales-orders.submit');
    Route::post('/sales-orders/{salesOrder}/approve',    [SalesOrderController::class, 'approve'])->name('sales-orders.approve');
    Route::post('/sales-orders/{salesOrder}/reject',     [SalesOrderController::class, 'reject'] )->name('sales-orders.reject');
    Route::post('/sales-orders/{salesOrder}/cancel',     [SalesOrderController::class, 'cancel'] )->name('sales-orders.cancel');

    // Production orders (Admin)
    Route::get ('/production/orders',                       [SalesProductionOrderController::class, 'index']     )->name('production.orders.index');
    Route::post('/production/orders/data',                  [SalesProductionOrderController::class, 'getData']   )->name('production.orders.data');
    Route::post('/production/orders',                       [SalesProductionOrderController::class, 'store']     )->name('production.orders.store');
    Route::get ('/production/orders/{order}',               [SalesProductionOrderController::class, 'show']      )->name('production.orders.show');
    Route::post('/production/orders/{order}/batches',       [SalesProductionOrderController::class, 'storeBatch'])->name('production.orders.batches.store');
    Route::post('/production/orders/{order}/close',         [SalesProductionOrderController::class, 'close']     )->name('production.orders.close');
    Route::post('/production/orders/{order}/cancel',        [SalesProductionOrderController::class, 'cancel']    )->name('production.orders.cancel');
    Route::post('/production/batches/{batch}/issue-raw',    [ProductionBatchController::class, 'issueRaw']       )->name('production.batches.issue-raw');
    Route::post('/production/batches/{batch}/cancel',       [ProductionBatchController::class, 'cancel']         )->name('production.batches.cancel');
    Route::post('/production/batches/{batch}/complete',     [ProductionBatchController::class, 'complete']       )->name('production.batches.complete');
    Route::post('/production/drying/{run}/abort',           [DryingRunController::class, 'abort']                )->name('production.drying.abort');

    // Users
    Route::get    ('/master/users',                  [UserController::class, 'index']        )->name('master.users.index');
    Route::post   ('/master/users/data',             [UserController::class, 'getData']      )->name('master.users.data');
    Route::get    ('/master/users/create',           [UserController::class, 'create']       )->name('master.users.create');
    Route::post   ('/master/users',                  [UserController::class, 'store']        )->name('master.users.store');
    Route::get    ('/master/users/{id}/edit',        [UserController::class, 'edit']         )->name('master.users.edit');
    Route::put    ('/master/users/{id}',             [UserController::class, 'update']       )->name('master.users.update');
    Route::post   ('/master/users/{id}/toggle',      [UserController::class, 'toggleStatus'] )->name('master.users.toggle');
});

// -- Production floor --
Route::middleware(['auth', 'role:Admin|Production Staff'])->group(function () {
    // Temporary landing page until the floor screens are built.
    Route::view('/production/home', 'production.home')->name('production.home');

    Route::get ('/production/batches',          [ProductionBatchController::class, 'index']  )->name('production.batches.index');
    Route::post('/production/batches/data',     [ProductionBatchController::class, 'getData'])->name('production.batches.data');
    Route::get ('/production/batches/{batch}',  [ProductionBatchController::class, 'show']   )->name('production.batches.show');

    Route::get ('/production/cutting',                [CuttingLogController::class, 'index']  )->name('production.cutting.index');
    Route::post('/production/cutting/data',           [CuttingLogController::class, 'getData'])->name('production.cutting.data');
    Route::post('/production/batches/{batch}/cutting',[CuttingLogController::class, 'start']  )->name('production.cutting.start');
    Route::post('/production/cutting/{log}/finish',   [CuttingLogController::class, 'finish'] )->name('production.cutting.finish');
    Route::put ('/production/cutting/{log}/times',    [CuttingLogController::class, 'correct'])->name('production.cutting.correct');

    Route::get ('/production/drying',                 [DryingRunController::class, 'index']   )->name('production.drying.index');
    Route::post('/production/drying/data',            [DryingRunController::class, 'getData'] )->name('production.drying.data');
    Route::post('/production/batches/{batch}/drying', [DryingRunController::class, 'load']     )->name('production.drying.load');
    Route::post('/production/drying/{run}/unload',    [DryingRunController::class, 'unload']  )->name('production.drying.unload');

    Route::get ('/production/temperature',            [TemperatureController::class, 'index'] )->name('production.temperature.index');
    Route::post('/production/temperature',            [TemperatureController::class, 'store'] )->name('production.temperature.store');
});

// -- Supplier portal --
Route::middleware(['auth', 'role:Supplier'])->group(function () {
    Route::get('/supplier/dashboard', [SupplierPortalController::class, 'index'])->name('supplier.dashboard');
});

// -- Customer portal --
Route::middleware(['auth', 'role:Customer'])->group(function () {
    Route::get('/customer/dashboard', [CustomerPortalController::class, 'index'])->name('customer.dashboard');

    Route::get ('/customer/orders',                      [CustomerOrderController::class, 'index']  )->name('customer.orders.index');
    Route::post('/customer/orders/data',                 [CustomerOrderController::class, 'getData'])->name('customer.orders.data');
    Route::get ('/customer/orders/create',               [CustomerOrderController::class, 'create'] )->name('customer.orders.create');
    Route::post('/customer/orders',                      [CustomerOrderController::class, 'store']  )->name('customer.orders.store');
    Route::get ('/customer/orders/{salesOrder}',         [CustomerOrderController::class, 'show']   )->name('customer.orders.show');
    Route::get ('/customer/orders/{salesOrder}/edit',    [CustomerOrderController::class, 'edit']   )->name('customer.orders.edit');
    Route::put ('/customer/orders/{salesOrder}',         [CustomerOrderController::class, 'update'] )->name('customer.orders.update');
    Route::post('/customer/orders/{salesOrder}/submit',  [CustomerOrderController::class, 'submit'] )->name('customer.orders.submit');
    Route::post('/customer/orders/{salesOrder}/cancel',  [CustomerOrderController::class, 'cancel'] )->name('customer.orders.cancel');
});

Route::middleware(['auth'])->group(function () {
    Route::post('/account/update', [ProfileController::class, 'updateAccount'])->name('account.update');
});

require __DIR__ . '/auth.php';
