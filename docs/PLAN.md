# Mico Ceylon Organics — Inventory Management System: Implementation Plan

**Stack:** Laravel 10 · Bootstrap 4.6.2 (CDN) · DataTables 1.13.6 (CDN, Bootstrap 4 plugin, server-side) ·
jQuery 3.6.0 · SweetAlert2 · Font Awesome 6.5.1 · Alpine.js (via Breeze) · Vite ·
Spatie laravel-permission ^6.25 · Spatie laravel-activitylog ^4.x · Laravel Breeze ^1.29 ·
Primary colour `#1AC6D9` teal · Single-tenant (no company_id on any table)

---

## 1. Database — Today's Migrations

> Do NOT run `migrate:fresh`, `migrate:reset`, or `db:wipe` without asking.
> Confirm `.env` points to this project's own database before migrating.

### 1.1 `code_counters`
Foundation for all auto-generated codes. Never decrement; never re-use deleted numbers.
CodeGenerator uses `DB::transaction()` + `lockForUpdate()` on this table.

| Column | Type | Notes |
|--------|------|-------|
| id | bigint PK unsigned AI | |
| prefix | varchar(20) UNIQUE | SUP, CUS, ITM, LOC, CAT, UOM, PO, GRN, BAT |
| last_number | int unsigned default 0 | incremented inside locked transaction |
| created_at / updated_at | timestamps | |

### 1.2 `units_of_measure`

| Column | Type | Notes |
|--------|------|-------|
| id | bigint PK unsigned AI | |
| code | varchar(10) | e.g. KG, G, PCS |
| name | varchar(100) | e.g. Kilogram |
| status | tinyint(1) default 1 | 1=active, 0=inactive |
| created_at / updated_at | timestamps | |
| deleted_at | softDeletes | |

### 1.3 `storage_locations`

| Column | Type | Notes |
|--------|------|-------|
| id | bigint PK unsigned AI | |
| location_code | varchar(20) | LOC-0001 |
| name | varchar(150) | |
| type | enum('cold_room','dry_store','finished_goods') | |
| description | text nullable | |
| status | tinyint(1) default 1 | |
| created_at / updated_at | timestamps | |
| deleted_at | softDeletes | |

### 1.4 `item_categories`

| Column | Type | Notes |
|--------|------|-------|
| id | bigint PK unsigned AI | |
| code | varchar(20) | CAT-0001 |
| name | varchar(150) | |
| description | text nullable | |
| status | tinyint(1) default 1 | |
| created_at / updated_at | timestamps | |
| deleted_at | softDeletes | |

### 1.5 `suppliers`

| Column | Type | Notes |
|--------|------|-------|
| id | bigint PK unsigned AI | |
| supplier_code | varchar(20) UNIQUE | SUP-0001 |
| name | varchar(200) | |
| contact_person | varchar(150) nullable | |
| email | varchar(200) nullable | |
| phone | varchar(30) nullable | |
| mobile | varchar(30) nullable | |
| address | text nullable | |
| city | varchar(100) nullable | |
| tax_number | varchar(50) nullable | |
| payment_terms | varchar(255) nullable | e.g. "Net 30 Days" |
| status | tinyint(1) default 1 | |
| notes | text nullable | |
| created_at / updated_at | timestamps | |
| deleted_at | softDeletes | |

### 1.6 `customers`

| Column | Type | Notes |
|--------|------|-------|
| id | bigint PK unsigned AI | |
| customer_code | varchar(20) UNIQUE | CUS-0001 |
| name | varchar(200) | |
| customer_type | varchar(100) nullable | e.g. Wholesale, Retail, Export |
| contact_person | varchar(150) nullable | |
| email | varchar(200) nullable | |
| phone | varchar(30) nullable | |
| mobile | varchar(30) nullable | |
| billing_address | text nullable | |
| delivery_address | text nullable | |
| city | varchar(100) nullable | |
| tax_number | varchar(50) nullable | |
| credit_terms | varchar(255) nullable | e.g. "Net 60 Days" |
| credit_limit | decimal(12,2) default 0 | |
| status | tinyint(1) default 1 | |
| notes | text nullable | |
| created_at / updated_at | timestamps | |
| deleted_at | softDeletes | |

### 1.7 `items`
Replaces separate Fruit, Product tables. `item_type` determines what it is.

| Column | Type | Notes |
|--------|------|-------|
| id | bigint PK unsigned AI | |
| item_code | varchar(20) UNIQUE | ITM-0001 |
| name | varchar(200) | |
| description | text nullable | |
| item_type | enum('raw_fruit','finished_product','packaging') | |
| item_category_id | bigint FK → item_categories nullable | |
| uom_id | bigint FK → units_of_measure | |
| fruit_variety | varchar(150) nullable | e.g. Tommy Atkins, Kent (for raw_fruit and finished_product) |
| reorder_level | decimal(12,3) default 0 | trigger low-stock alert |
| shelf_life_days | int unsigned nullable | |
| standard_cost | decimal(12,4) default 0 | |
| selling_price | decimal(12,4) default 0 | |
| status | tinyint(1) default 1 | |
| created_at / updated_at | timestamps | |
| deleted_at | softDeletes | |

### 1.8 `supplier_items`
Replaces supplier_fruits. Which supplier supplies which item.

| Column | Type | Notes |
|--------|------|-------|
| id | bigint PK unsigned AI | |
| supplier_id | bigint FK → suppliers | |
| item_id | bigint FK → items | |
| last_price | decimal(12,4) nullable | updated when a GRN is received |
| lead_time_days | int unsigned nullable | |
| notes | text nullable | |
| created_at / updated_at | timestamps | |
| UNIQUE(supplier_id, item_id) | | prevents duplicate pairs |

### 1.9 `users` — additional columns on top of Breeze defaults
Migration adds to the Breeze-generated users table:

| Column | Type | Notes |
|--------|------|-------|
| is_active | tinyint(1) default 1 | disable without deleting |
| supplier_id | bigint FK → suppliers nullable | links Supplier portal user |
| customer_id | bigint FK → customers nullable | links Customer portal user |

### 1.10 Spatie permission tables
Installed via `php artisan vendor:publish --provider="Spatie\Permission\PermissionServiceProvider"`.
Creates: `permissions`, `roles`, `model_has_permissions`, `model_has_roles`, `role_has_permissions`.

### 1.11 Spatie activitylog table
Installed via `php artisan vendor:publish --provider="Spatie\Activitylog\ActivitylogServiceProvider" --tag="activitylog-migrations"`.
Creates: `activity_log`.

---

## 2. Database — Design Only (migrations created in a later phase)

### 2.1 `stock_batches`
One row per physical batch received. `qty_on_hand` is decremented on each issue.

| Column | Type | Notes |
|--------|------|-------|
| id | bigint PK unsigned AI | |
| batch_no | varchar(20) UNIQUE | BAT-0001 |
| item_id | bigint FK → items | |
| storage_location_id | bigint FK → storage_locations | location_id shorthand |
| uom_id | bigint FK → units_of_measure | |
| grn_id | bigint FK → grns nullable | set when batch is received |
| grn_item_id | bigint FK → grn_items nullable | the specific line that created this batch |
| expiry_date | date nullable | |
| unit_cost | decimal(12,4) | cost at time of receipt |
| qty_on_hand | decimal(12,3) default 0 | |
| status | enum('active','exhausted') | |
| created_at / updated_at | timestamps | |
| deleted_at | softDeletes | |

### 2.2 `stock_transactions`
Append-only ledger. Never updated or soft-deleted.

| Column | Type | Notes |
|--------|------|-------|
| id | bigint PK unsigned AI | |
| item_id | bigint FK → items | |
| stock_batch_id | bigint FK → stock_batches nullable | |
| storage_location_id | bigint FK → storage_locations | |
| transaction_type | enum('GRN_IN','PRODUCTION_IN','PRODUCTION_OUT','SALE_OUT','ADJUSTMENT_IN','ADJUSTMENT_OUT','TRANSFER_IN','TRANSFER_OUT') | |
| reference_type | varchar(50) nullable | e.g. "GRN", "PO" |
| reference_id | bigint unsigned nullable | |
| reference_number | varchar(50) nullable | human-readable ref |
| qty_in | decimal(12,3) default 0 | |
| qty_out | decimal(12,3) default 0 | |
| balance_qty_after | decimal(12,3) | snapshot of batch qty after this row |
| unit_cost | decimal(12,4) | |
| notes | text nullable | |
| created_by | bigint FK → users | |
| created_at / updated_at | timestamps | (no softDeletes — ledger is immutable) |

### 2.3 `purchase_orders`

| Column | Type | Notes |
|--------|------|-------|
| id | bigint PK unsigned AI | |
| po_number | varchar(20) UNIQUE | PO-0001 |
| supplier_id | bigint FK → suppliers | |
| order_date | date | |
| expected_delivery_date | date nullable | |
| created_by | bigint FK → users | |
| subtotal | decimal(12,2) | |
| tax_amount | decimal(12,2) | |
| discount_amount | decimal(12,2) default 0 | |
| grand_total | decimal(12,2) | |
| status | enum('draft','issued','partially_received','received','cancelled') | |
| terms_conditions | text nullable | |
| notes | text nullable | |
| created_at / updated_at | timestamps | |
| deleted_at | softDeletes | |

### 2.4 `purchase_order_items`

| Column | Type | Notes |
|--------|------|-------|
| id | bigint PK unsigned AI | |
| purchase_order_id | bigint FK → purchase_orders | |
| item_id | bigint FK → items | |
| uom_id | bigint FK → units_of_measure | |
| qty_ordered | decimal(12,3) | |
| qty_received | decimal(12,3) default 0 | |
| unit_price | decimal(12,4) | |
| tax_rate | decimal(5,2) default 0 | |
| tax_amount | decimal(12,2) | |
| line_total | decimal(12,2) | |
| remarks | text nullable | |
| created_at / updated_at | timestamps | |

### 2.5 `grns`

| Column | Type | Notes |
|--------|------|-------|
| id | bigint PK unsigned AI | |
| grn_number | varchar(20) UNIQUE | GRN-0001 |
| purchase_order_id | bigint FK → purchase_orders | |
| received_date | date | |
| received_by | bigint FK → users | |
| storage_location_id | bigint FK → storage_locations | |
| notes | text nullable | |
| status | enum('draft','completed') | |
| created_at / updated_at | timestamps | |
| deleted_at | softDeletes | |

### 2.6 `grn_items`

| Column | Type | Notes |
|--------|------|-------|
| id | bigint PK unsigned AI | |
| grn_id | bigint FK → grns | |
| purchase_order_item_id | bigint FK → purchase_order_items | |
| item_id | bigint FK → items | |
| uom_id | bigint FK → units_of_measure | |
| stock_batch_id | bigint FK → stock_batches nullable | set when GRN is completed |
| qty_received | decimal(12,3) | total physically received |
| qty_rejected | decimal(12,3) default 0 | failed QC |
| qty_accepted | decimal(12,3) | qty_received - qty_rejected; ONLY this adds to stock |
| unit_cost | decimal(12,4) | |
| expiry_date | date nullable | |
| notes | text nullable | |
| created_at / updated_at | timestamps | |

---

## 3. Routes (all named)

> Breeze's public `/register` route is **disabled**. Only Admin creates users.
> Every admin route group uses `role:Admin` middleware. Supplier/Customer users
> receive 403 on every `/master/*` and admin URL.

### Auth (Breeze — login only)
| Verb | URI | Name |
|------|-----|------|
| GET | /login | login |
| POST | /login | login.post |
| POST | /logout | logout |

### Admin group — middleware: auth, role:Admin
| Verb | URI | Controller@Method | Route Name |
|------|-----|-------------------|------------|
| GET | /dashboard | DashboardController@index | master.dashboard |
| — | — | — | — |
| GET | /master/suppliers | SupplierController@index | master.suppliers.index |
| POST | /master/suppliers/data | SupplierController@getData | master.suppliers.data |
| POST | /master/suppliers | SupplierController@store | master.suppliers.store |
| GET | /master/suppliers/{id} | SupplierController@show | master.suppliers.show |
| PUT | /master/suppliers/{id} | SupplierController@update | master.suppliers.update |
| POST | /master/suppliers/{id}/toggle | SupplierController@toggleStatus | master.suppliers.toggle |
| GET | /master/suppliers/{id}/edit-data | SupplierController@editData | master.suppliers.edit-data |
| — | — | — | — |
| GET | /master/customers | CustomerController@index | master.customers.index |
| POST | /master/customers/data | CustomerController@getData | master.customers.data |
| POST | /master/customers | CustomerController@store | master.customers.store |
| GET | /master/customers/{id} | CustomerController@show | master.customers.show |
| PUT | /master/customers/{id} | CustomerController@update | master.customers.update |
| POST | /master/customers/{id}/toggle | CustomerController@toggleStatus | master.customers.toggle |
| GET | /master/customers/{id}/edit-data | CustomerController@editData | master.customers.edit-data |
| — | — | — | — |
| GET | /master/uoms | UomController@index | master.uoms.index |
| POST | /master/uoms/data | UomController@getData | master.uoms.data |
| POST | /master/uoms | UomController@store | master.uoms.store |
| PUT | /master/uoms/{id} | UomController@update | master.uoms.update |
| POST | /master/uoms/{id}/toggle | UomController@toggleStatus | master.uoms.toggle |
| GET | /master/uoms/{id}/edit-data | UomController@editData | master.uoms.edit-data |
| — | — | — | — |
| GET | /master/storage-locations | StorageLocationController@index | master.storage-locations.index |
| POST | /master/storage-locations/data | StorageLocationController@getData | master.storage-locations.data |
| POST | /master/storage-locations | StorageLocationController@store | master.storage-locations.store |
| PUT | /master/storage-locations/{id} | StorageLocationController@update | master.storage-locations.update |
| POST | /master/storage-locations/{id}/toggle | StorageLocationController@toggleStatus | master.storage-locations.toggle |
| GET | /master/storage-locations/{id}/edit-data | StorageLocationController@editData | master.storage-locations.edit-data |
| — | — | — | — |
| GET | /master/item-categories | ItemCategoryController@index | master.item-categories.index |
| POST | /master/item-categories/data | ItemCategoryController@getData | master.item-categories.data |
| POST | /master/item-categories | ItemCategoryController@store | master.item-categories.store |
| PUT | /master/item-categories/{id} | ItemCategoryController@update | master.item-categories.update |
| POST | /master/item-categories/{id}/toggle | ItemCategoryController@toggleStatus | master.item-categories.toggle |
| GET | /master/item-categories/{id}/edit-data | ItemCategoryController@editData | master.item-categories.edit-data |
| — | — | — | — |
| GET | /master/items | ItemController@index | master.items.index |
| POST | /master/items/data | ItemController@getData | master.items.data |
| GET | /master/items/create | ItemController@create | master.items.create |
| POST | /master/items | ItemController@store | master.items.store |
| GET | /master/items/{id} | ItemController@show | master.items.show |
| GET | /master/items/{id}/edit | ItemController@edit | master.items.edit |
| PUT | /master/items/{id} | ItemController@update | master.items.update |
| POST | /master/items/{id}/toggle | ItemController@toggleStatus | master.items.toggle |
| — | — | — | — |
| GET | /master/users | UserController@index | master.users.index |
| GET | /master/users/create | UserController@create | master.users.create |
| POST | /master/users | UserController@store | master.users.store |
| GET | /master/users/{id}/edit | UserController@edit | master.users.edit |
| PUT | /master/users/{id} | UserController@update | master.users.update |
| POST | /master/users/{id}/toggle | UserController@toggleStatus | master.users.toggle |

### Supplier portal — middleware: auth, role:Supplier
| Verb | URI | Name |
|------|-----|------|
| GET | /supplier/dashboard | supplier.dashboard |

### Customer portal — middleware: auth, role:Customer
| Verb | URI | Name |
|------|-----|------|
| GET | /customer/dashboard | customer.dashboard |

---

## 4. Deactivation Guard
`toggleStatus` on every master controller checks whether the record is referenced
by any FK before deactivating. If referenced, it returns a JSON error with a clear
message (e.g. "Cannot deactivate: 3 items are linked to this category."). The check
covers all direct FK relationships listed in Section 1.

---

## 5. Feature Test — Role Access (403 Guard)
`tests/Feature/RoleAccessTest.php` asserts:
- A Supplier user hitting any `/master/*` URL receives HTTP 403.
- A Customer user hitting any `/master/*` URL receives HTTP 403.
- An unauthenticated request to any `/master/*` URL redirects to `/login`.

---

## 6. CodeGenerator
`app/Services/CodeGenerator.php`

```
CodeGenerator::next('SUP', 4) → "SUP-0001"
```

- Uses `code_counters` table, `DB::transaction()` + `lockForUpdate()`
- Soft-deleted rows are never re-used (counter only ever increments; it never reads
  live row counts)
- Safe under concurrent requests (no TOCTOU race)

Prefix map:
| Prefix | Entity |
|--------|--------|
| SUP | Supplier |
| CUS | Customer |
| ITM | Item |
| LOC | Storage Location |
| CAT | Item Category |
| UOM | Unit of Measure |
| PO | Purchase Order |
| GRN | Goods Receipt Note |
| BAT | Stock Batch |

---

## 7. Spatie Activity Log
Every master model uses `LogsActivity` with `logOnly(...)` and `logOnlyDirty()`.
Models: Supplier, Customer, Uom, StorageLocation, ItemCategory, Item, User.

---

## 8. Folder Tree

```
D:\Tools\wamp64\www\mico\
├── app/
│   ├── Http/
│   │   ├── Controllers/
│   │   │   ├── DashboardController.php
│   │   │   ├── SupplierController.php
│   │   │   ├── CustomerController.php
│   │   │   ├── UomController.php
│   │   │   ├── StorageLocationController.php
│   │   │   ├── ItemCategoryController.php
│   │   │   ├── ItemController.php
│   │   │   ├── UserController.php
│   │   │   ├── SupplierPortalController.php
│   │   │   └── CustomerPortalController.php
│   │   └── Requests/
│   │       ├── StoreSupplierRequest.php
│   │       ├── UpdateSupplierRequest.php
│   │       ├── StoreCustomerRequest.php
│   │       ├── UpdateCustomerRequest.php
│   │       ├── StoreUomRequest.php
│   │       ├── UpdateUomRequest.php
│   │       ├── StoreStorageLocationRequest.php
│   │       ├── UpdateStorageLocationRequest.php
│   │       ├── StoreItemCategoryRequest.php
│   │       ├── UpdateItemCategoryRequest.php
│   │       ├── StoreItemRequest.php
│   │       ├── UpdateItemRequest.php
│   │       ├── StoreUserRequest.php
│   │       └── UpdateUserRequest.php
│   ├── Models/
│   │   ├── User.php
│   │   ├── Supplier.php
│   │   ├── Customer.php
│   │   ├── Uom.php
│   │   ├── StorageLocation.php
│   │   ├── ItemCategory.php
│   │   ├── Item.php
│   │   ├── SupplierItem.php
│   │   ├── CodeCounter.php
│   │   ├── PurchaseOrder.php          (stub — no migration yet)
│   │   ├── PurchaseOrderItem.php      (stub — no migration yet)
│   │   ├── Grn.php                    (stub — no migration yet)
│   │   ├── GrnItem.php                (stub — no migration yet)
│   │   ├── StockBatch.php             (stub — no migration yet)
│   │   └── StockTransaction.php       (stub — no migration yet)
│   └── Services/
│       └── CodeGenerator.php
│
├── database/
│   ├── migrations/
│   │   ├── 2014_10_12_000000_create_users_table.php          (Breeze)
│   │   ├── 2014_10_12_100000_create_password_reset_tokens_table.php
│   │   ├── 2019_08_19_000000_create_failed_jobs_table.php
│   │   ├── 2019_12_14_000001_create_personal_access_tokens_table.php
│   │   ├── xxxx_create_code_counters_table.php
│   │   ├── xxxx_create_units_of_measure_table.php
│   │   ├── xxxx_create_storage_locations_table.php
│   │   ├── xxxx_create_item_categories_table.php
│   │   ├── xxxx_create_suppliers_table.php
│   │   ├── xxxx_create_customers_table.php
│   │   ├── xxxx_create_items_table.php
│   │   ├── xxxx_create_supplier_items_table.php
│   │   ├── xxxx_add_portal_columns_to_users_table.php
│   │   ├── xxxx_create_permission_tables.php                  (Spatie)
│   │   └── xxxx_create_activity_log_table.php                 (Spatie activitylog)
│   └── seeders/
│       ├── DatabaseSeeder.php
│       ├── RolePermissionSeeder.php
│       └── AdminSeeder.php
│
├── resources/
│   └── views/
│       ├── layouts/
│       │   ├── app.blade.php              (top navbar + sidebar shell, Mico branding)
│       │   ├── sidebar.blade.php          (items array, collapsed icon rail, routeIs active)
│       │   ├── guest.blade.php            (login wrapper)
│       │   └── master_navbar.blade.php    (tab strip for Master Files section)
│       ├── components/
│       │   └── stat-card.blade.php
│       ├── dashboard.blade.php
│       ├── suppliers/
│       │   └── index.blade.php            (DataTables + Add modal + Edit modal)
│       ├── customers/
│       │   └── index.blade.php            (DataTables + Add modal + Edit modal)
│       ├── uoms/
│       │   └── index.blade.php            (DataTables + Add modal + Edit modal)
│       ├── storage_locations/
│       │   └── index.blade.php            (DataTables + Add modal + Edit modal)
│       ├── item_categories/
│       │   └── index.blade.php            (DataTables + Add modal + Edit modal)
│       ├── items/
│       │   ├── index.blade.php
│       │   ├── create.blade.php
│       │   ├── edit.blade.php
│       │   └── show.blade.php
│       ├── users/
│       │   ├── index.blade.php
│       │   ├── create.blade.php
│       │   └── edit.blade.php
│       ├── supplier_portal/
│       │   └── index.blade.php            (placeholder)
│       └── customer_portal/
│           └── index.blade.php            (placeholder)
│
├── routes/
│   └── web.php
│
├── tests/
│   └── Feature/
│       └── RoleAccessTest.php             (403 guard assertions)
│
└── docs/
    └── PLAN.md                            (this file)
```

---

## 9. Build Order (after "go")

1. `composer create-project laravel/laravel:^10.0 .` inside `mico/`
2. Install Breeze, Spatie permission, Spatie activitylog
3. Configure `.env` (new `mico_inventory` database, port 3308)
4. Disable `/register` route in Breeze
5. Publish and run Spatie migrations, then custom migrations, then seeders
6. Layouts (app, sidebar, guest, master_navbar) + stat-card component
7. Auth redirects by role
8. Master files: modal-based (UOM, Storage Locations, Item Categories, Suppliers, Customers) → full-page (Items) → Users
9. Dashboard with real counts
10. Supplier portal placeholder + Customer portal placeholder
11. `RoleAccessTest.php`
