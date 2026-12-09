# Mico Ceylon Organics — Inventory Management System

> Internal web application for managing raw fruit intake, dehydrated product stock, suppliers, customers, purchase orders, and goods receiving.

---

## Tech Stack

| Layer | Technology |
|---|---|
| Framework | Laravel 10 (PHP) |
| Frontend | Bootstrap 4.6.2, jQuery 3.6.0, DataTables 1.13.6 |
| Auth | Laravel Breeze (session-based, no self-registration) |
| Roles | Spatie laravel-permission (Admin / Supplier / Customer) |
| Audit log | Spatie laravel-activitylog (every master record change is logged) |
| Database | MySQL 8.4 |
| Server | WampServer (local dev), Apache + PHP 8.x |

---

## Users & Access

| Role | Access |
|---|---|
| **Admin** | Full access — all master files, purchase orders, GRNs, stock, user management |
| **Supplier** | Supplier portal only (future: view their POs and confirm deliveries) |
| **Customer** | Customer portal only (future: view orders and invoices) |

- Self-registration is disabled. Only an Admin can create users.
- Supplier and Customer portal users can be linked to their respective master records.

---

## What's Built (Phase 1 — Master Files)

### Database Tables
| Table | Purpose |
|---|---|
| `users` | System users with role assignment and portal linking |
| `units_of_measure` | e.g. KG, G, PCS |
| `storage_locations` | Physical locations — Cold Room, Dry Store, Finished Goods |
| `item_categories` | Grouping for items |
| `suppliers` | Supplier master with payment terms |
| `customers` | Customer master with credit terms and limits |
| `items` | Unified item table — Raw Fruit, Finished Product, Packaging |
| `supplier_items` | Which supplier supplies which item, at what price |
| `code_counters` | Concurrency-safe auto-code generator (SUP-0001, ITM-0001, etc.) |

### Screens
| Screen | Features |
|---|---|
| **Dashboard** | Live counts — active suppliers, customers, items, locations |
| **Suppliers** | List (DataTables), Add, Edit, View, Activate/Deactivate |
| **Customers** | List, Add, Edit, View, Activate/Deactivate; credit limit tracking |
| **Units of Measure** | List, Add, Edit, Activate/Deactivate |
| **Storage Locations** | List, Add, Edit, Activate/Deactivate; type (Cold Room / Dry Store / Finished Goods) |
| **Item Categories** | List, Add, Edit, Activate/Deactivate |
| **Items** | List with type filter, Create, Edit, View with linked suppliers; pricing and reorder levels |
| **Users** | List, Create, Edit, Activate/Deactivate; role-aware Supplier/Customer linking |

### Other
- All list screens use **server-side DataTables** (fast with large datasets)
- All modals and forms have **client-side + server-side validation**
- **Deactivation guard** — prevents deactivating a master record that is still referenced (e.g. cannot deactivate a Supplier that has linked items or users)
- **SweetAlert2** confirmation dialogs on all destructive actions
- **Activity log** — every create/update/deactivate on every master record is logged with who did it and what changed

---

## What's Coming (Phases 2–4)

### Phase 2 — Purchase Orders
- Raise POs against suppliers with line items
- Status flow: `Draft → Issued → Partially Received → Received` (or `Cancelled`)
- PDF generation (future)

### Phase 3 — Goods Received Notes (GRN)
- Receive against an issued PO
- Record qty accepted vs qty rejected per line
- Assign storage location and expiry date per batch
- On completion: automatically creates stock batches and posts stock-in transactions

### Phase 4 — Stock
- Stock batch list (view what batches are on hand, where, with how much qty)
- Stock transaction ledger (append-only — every movement recorded)
- Current stock summary by item

---

## Auto-Generated Codes

Every master record gets a unique, sequential code that is never reused — even if a record is deleted.

| Code | Entity | Example |
|---|---|---|
| SUP-XXXX | Supplier | SUP-0001 |
| CUS-XXXX | Customer | CUS-0042 |
| ITM-XXXX | Item | ITM-0007 |
| LOC-XXXX | Storage Location | LOC-0003 |
| CAT-XXXX | Item Category | CAT-0002 |
| UOM-XXXX | Unit of Measure | UOM-0001 |
| PO-XXXX | Purchase Order | PO-0015 |
| GRN-XXXX | Goods Receipt Note | GRN-0008 |
| BAT-XXXX | Stock Batch | BAT-0101 |

---

## Development Notes

- **Local URL:** `http://localhost/mico/public`
- **Database:** `mico_inventory` (MySQL, port 3308)
- **Test database:** `mico_inventory_test` (isolated — running tests never touches dev data)
- **Admin login:** `admin@mico.lk` / `password`
- All 17 database migrations have run. 4 feature tests passing.
