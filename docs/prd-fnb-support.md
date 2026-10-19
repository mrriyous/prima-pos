# PrimaPOS Food and Beverage Support

_Shared retail and restaurant platform with menu recipes orders kitchen workflow and ingredient inventory_

| Document | Value |
| --- | --- |
| Status | Draft for review |
| Version | 0.1 |
| Last updated | 13 October 2026 |
| Product | PrimaPOS |
| Owner | PrimaPOS Product and Engineering |
| Intended readers | Product engineering design operations finance and QA |
| Decision requested | Approve the domain boundaries scope and staged delivery plan |

## Document Purpose

This PRD defines how PrimaPOS will support food and beverage businesses without duplicating the retail platform or mixing customer-facing menu concepts into the inventory catalog. It is the source for product review, technical design, delivery planning, and acceptance testing.

## Contents

- 1 Executive Summary
- 2 Context and Product Decision
- 3 Goals Success Measures and Non Goals
- 4 Users Roles and Permissions
- 5 Domain Model and Terminology
- 6 Information Architecture
- 7 Core User Journeys
- 8 Functional Requirements
- 9 Interface Requirements
- 10 Data Requirements
- 11 Business Rules and Invariants
- 12 Integration and API Requirements
- 13 Nonfunctional Requirements
- 14 Reporting and Analytics
- 15 Migration and Rollout
- 16 Delivery Plan
- 17 Acceptance Criteria
- 18 Risks and Mitigations
- 19 Open Product Decisions
- 20 Appendix

### Document Conventions

- `Must` identifies a release requirement. `Should` identifies the recommended behavior when implementation constraints require sequencing. `May` identifies an allowed extension.
- User-facing interface copy is written in Indonesian. Code identifiers routes database columns and file names remain in English.
- The term Product refers to an inventory catalog item. The term Menu Item refers to an item customers order. These terms are intentionally separate.
- Requirements marked Later Phase define architectural compatibility but are not part of the first production release.

## 1 Executive Summary

PrimaPOS will add food and beverage support inside the existing product as a separate domain module. Retail and FnB businesses will share tenancy, locations, staff, permissions, Mesin POS, Shift, payments, sales, refunds, subscriptions, inventory ledger, and financial reporting. FnB will add menu items, variants, recipes, modifier groups, orders, kitchen tickets, table service, and ingredient consumption.

The central product decision is to keep inventory and selling concepts separate. Ingredients remain Products because they are purchased, stocked, costed, received, adjusted, and counted. Menu Items are customer-facing offers. A recipe connects a Menu Item Variant or Modifier Option to one or more Products and specifies the quantity consumed.

The first production release will serve quick-service businesses that take and pay for an order at the counter. It includes menu administration, ingredient products, recipes, modifiers, order capture, payment through the existing sales engine, recipe-based stock deductions, receipts, refunds, and core reports. The data model and APIs must support later activation of kitchen display and table service with either pay-first or pay-later settlement. A table visit may contain multiple orders and multiple payments without replacing the first-release records.

### 1.1 Product Outcome

- A business can choose Retail FnB or Hybrid operation without creating another PrimaPOS installation.
- An operator can sell a customer-facing menu item while PrimaPOS deducts the underlying ingredients from the correct location.
- A recipe edit affects future preparation only. Existing orders sales stock movements and profitability reports retain their original snapshots.
- Retail workflows continue to behave as they do today for every existing business after migration.

### 1.2 Release Recommendation

| Release | Scope | Exit condition |
| --- | --- | --- |
| Foundation | Business vertical capabilities Product usage flags Menu Variants Recipes Modifiers | Admin can configure a complete sellable menu and calculate estimated recipe cost |
| Quick service | Counter order payment receipt inventory consumption refunds reports | A paid menu order is auditable from order through sale and ingredient ledger |
| Kitchen operations | Kitchen tickets item status routing preparation timing | Kitchen receives and completes committed order items without duplicate tickets |
| Table service | Dining areas tables sessions repeat orders transfer pay-first pay-later and optional split settlement | A table session can carry multiple auditable orders and sales from seating through closure |

## 2 Context and Product Decision

### 2.1 Current Platform

PrimaPOS currently supports retail operations with business and location tenancy, product units and barcodes, effective-dated pricing, POS machines, cashier shifts, held transactions, payment methods, completed sales, refunds, stock receiving, stock adjustment, Stock Opname, immutable inventory movements, and moving-average cost. These capabilities represent most of the operational foundation an FnB business also needs.

The current sale checkout path assumes the item sold is the Product whose stock will be deducted. FnB breaks that assumption because the customer buys a Menu Item while inventory consumption occurs against its ingredient Products. The implementation must introduce a sellable-line abstraction and recipe consumption path rather than extending checkout with menu-specific conditionals throughout the retail service.

### 2.2 Product Decision

PrimaPOS will remain one product and one modular codebase. The shared core owns identity, business tenancy, location, access control, device assignment, Shift, payments, sales, refunds, inventory movements, subscriptions, and cross-domain reporting. Retail and FnB modules own their catalog and operational workflows.

| Shared core | Retail module | FnB module |
| --- | --- | --- |
| Business Location Staff Permissions | Products sold directly | Menu Items and Variants |
| Mesin POS Shift Payment Sale Refund | Barcode and SKU lookup | Recipes and ingredient consumption |
| Inventory ledger Costing Subscription | Retail and wholesale prices | Modifiers Orders and Kitchen Tickets |
| Audit activity and reporting primitives | Retail cashier workspace | Counter kitchen and table workspaces |

### 2.3 Business Vertical and Capabilities

Each Business must have a vertical value of retail fnb or hybrid. The vertical determines onboarding defaults and navigation. Capabilities control individual behaviors such as recipes kitchen display table service and split billing. Capabilities are required because two FnB businesses may use different operating models and a Hybrid business may sell packaged retail products beside prepared menu items. When table service is enabled each location separately chooses pay first pay later or flexible as its default settlement mode.

- Existing businesses migrate to retail with all FnB capabilities disabled.
- Selecting FnB enables Menu Recipes and counter ordering by default.
- Selecting Hybrid keeps direct product selling and enables Menu in the same business.
- Changing a vertical must not delete or reinterpret historical transactions.
- Capability enforcement must occur on the server as well as in navigation and client state.

## 3 Goals Success Measures and Non Goals

### 3.1 Business Goals

- Serve cafés bakeries quick-service restaurants food stalls and small table-service businesses from the existing PrimaPOS platform.
- Preserve a single stock and cost record for every ingredient across purchasing receiving adjustments counting preparation and sales.
- Allow one business to operate retail and FnB locations without duplicate staff subscriptions or reporting systems.
- Create a staged path from counter service to kitchen and table operations without blocking the first commercial release.

### 3.2 User Goals

- An Admin can create ingredients menu categories menu items variants prices recipes and reusable modifier groups.
- An operator can build an order quickly and see required choices before adding an item.
- Kitchen staff can identify what to prepare and see item notes without interpreting receipt-level text.
- A Manager can explain stock usage cost and margin from the recipe version used by an order.
- A customer receipt shows ordered menu names variants modifiers quantities and prices rather than raw ingredient names.

### 3.3 Success Measures

| Measure | Initial target | Measurement rule |
| --- | --- | --- |
| Order completion reliability | At least 99.9 percent | Payable quantities settled at most once with no duplicate payment or stock consumption |
| Inventory traceability | 100 percent | Every ingredient deduction references an order item recipe snapshot and location |
| Price authority | 100 percent | Server resolves every charged base and modifier price at confirmation or checkout |
| Configuration completeness | At least 95 percent | Active menu variants have a valid price and either a recipe or an explicit no-stock declaration |
| Retail regression | Zero material behavior change | Existing retail contract tests and core sale inventory tests remain green |

### 3.4 Non Goals for the First Production Release

- Online ordering marketplaces delivery-driver dispatch and marketplace commission reconciliation
- Reservation management customer waitlists loyalty memberships and customer accounts
- Advanced production planning batch manufacturing yield forecasting and central kitchen transfers
- Nutrition allergen and regulatory label calculation
- Automatic purchase orders based on recipe demand
- Dynamic pricing by hour day demand channel or customer segment
- Full table maps pay-later dining split bills and kitchen display unless separately activated in a later delivery phase

## 4 Users Roles and Permissions

| Role | Primary responsibilities | Required access |
| --- | --- | --- |
| Admin | Configure business catalog menu recipes modifiers locations permissions and reports | All FnB management permissions within the business |
| Manager | Manage daily availability review recipes monitor orders approve exceptions and view location reports | Assigned locations and explicit management permissions |
| Operator | Open Shift create orders apply allowed discounts collect payment issue receipts and request cancellations | Active Mesin POS and Shift at one location |
| Kitchen staff | View accepted items start preparation mark ready and read preparation notes | Kitchen station access for assigned location |
| Inventory staff | Receive adjust count and review ingredients | Inventory permissions for assigned locations |
| Reviewer | Inspect order sale stock cost and activity history | Read-only report and audit permissions |

### 4.1 Permission Set

| Permission | Allows |
| --- | --- |
| menu.view | View menu categories items variants modifiers recipes and availability |
| menu.manage | Create edit activate and remove menu configuration |
| recipes.manage | Edit ingredient quantities units yields and recipe notes |
| orders.manage | Create confirm update and settle orders |
| orders.cancel | Cancel unprepared order items within policy |
| orders.approve | Approve restricted discounts price overrides cancellation after preparation and other exceptions |
| kitchen.operate | Process kitchen tickets and preparation states |
| tables.manage | Configure dining areas and tables when table service is enabled |
| reports.fnb | View FnB sales recipe cost modifier and operational reports |

Every query and mutation must remain business-scoped. Location assignment further limits operational orders kitchen tickets tables and inventory. Hiding an action in the interface is not authorization.

## 5 Domain Model and Terminology

| Term | Definition | Example |
| --- | --- | --- |
| Product | An inventory catalog item that may be stocked costed and optionally sold directly | Fresh milk |
| Ingredient | A Product marked for recipe use | Arabica beans |
| Menu Item | A customer-facing offer shown in the FnB selling interface | Café Latte |
| Variant | A sellable version of a Menu Item with its own price and recipe | Large |
| Modifier Group | A reusable choice rule attached to one or more Menu Items | Sugar level |
| Modifier Option | One customer selection that may change price and ingredient usage | Extra shot |
| Recipe | The ingredient quantities consumed by one Variant or Modifier Option | 18 g beans and 200 ml milk |
| Order | The operational record of requested items before and during fulfillment | Counter order 1042 |
| Sale | The finalized financial record created through payment | Invoice POSA2610110042 |
| Kitchen Ticket | A fulfillment instruction generated for committed order items | Bar station ticket |
| Dining Session | One continuous period in which a table is occupied grouping all related Orders and Sales | Table 08 lunch visit |
| Settlement Mode | The payment timing policy selected for a Dining Session | Pay first or pay later |

### 5.1 Product Usage

Ingredients remain in Products. The Product model must support three independent behaviors rather than a single rigid type. A Product may be directly sellable may be available to recipes and may track inventory. Independent flags support cases such as bottled water that is both directly sellable and stock-tracked milk that is sellable and an ingredient or a service fee that is sellable without stock.

| Field | Meaning | Default for existing data |
| --- | --- | --- |
| is_sellable | Available to direct retail selling when it has an active unit and price | True |
| is_ingredient | Available to recipe ingredient search | False |
| track_inventory | Participates in balances receiving adjustment opname and stock movements | True |

### 5.2 Relationship Model

A Menu Item owns one or more Variants. Each Variant has an effective selling price and may own a Recipe. A Recipe contains Product references and quantities expressed in valid Product Units. Modifier Groups attach to Menu Items. Modifier Options may add price and may own a Recipe. An Order Item snapshots the chosen Menu Item Variant and Modifier Options. Inventory consumption expands the frozen recipe snapshots into ingredient movements.

The relationship can be read as Menu Item to Variant to Recipe to Product. Modifier Option to Recipe joins the same ingredient path. Order Item records customer intent. Inventory Transaction records physical stock change. Sale Item records financial outcome.

For table service the Table points to its current open Dining Session through application queries rather than owning an Order directly. One Dining Session belongs to one Table at a time and groups one or more Orders and zero or more Sales. Each Sale Item traces back to its source Order Item, allowing one pay-later Sale to settle items from several Orders and allowing several pay-first Sales to remain grouped under the same table visit.

## 6 Information Architecture

### 6.1 Navigation

| Section | Entries | Visibility |
| --- | --- | --- |
| Katalog | Produk dan Bahan Kategori Produk Menu Kategori Menu Grup Modifier | Menu entries require FnB capability |
| Operasional | Pesanan Dapur Meja dan Area | Dapur and Meja depend on capabilities |
| Inventori | Stok Produk Stock Receiving Stock Adjustment Stock Opname Pergerakan | Shared across Retail FnB and Hybrid |
| Transaksi | Riwayat Transaksi Riwayat Refund | Shared financial records with source filters |
| Laporan | Penjualan Menu Penggunaan Bahan Laba Menu Modifier Waktu Persiapan | FnB reports require reports fnb |

### 6.2 Product and Ingredient Position

The existing Produk page becomes Produk dan Bahan for FnB and Hybrid businesses while Retail businesses may continue seeing Produk. Filters must include Semua Dijual langsung Bahan resep and Keduanya. The form adds a Penggunaan section with Bisa dijual langsung Digunakan sebagai bahan and Pantau stok controls. Direct-sale price and barcode requirements apply only when Bisa dijual langsung is enabled.

### 6.3 Menu Position

Menu is a separate catalog entry because menu identity category description image variants modifiers and preparation behavior do not belong to inventory. The Menu list shows image name category active variants starting price recipe readiness location availability and status. The primary action is Tambah Menu.

## 7 Core User Journeys

### 7.1 Configure an Ingredient

1. Admin opens Produk dan Bahan and selects Tambah Produk.
2. Admin enters the ingredient name SKU base unit purchase units minimum stock and cost information.
3. Admin enables Digunakan sebagai bahan and Pantau stok. Bisa dijual langsung remains disabled unless the item is also sold to customers.
4. The system validates unit conversions and creates location inventory balances according to existing inventory rules.
5. The ingredient becomes available in recipe search but does not appear in the direct-selling catalog when is_sellable is false.

### 7.2 Configure a Menu Item

1. Admin creates or selects a Menu Category.
2. Admin creates a Menu Item with name code description image and location availability.
3. Admin adds at least one Variant with a selling price and selects the default Variant.
4. Admin builds a Recipe for each stock-consuming Variant by selecting ingredient Products units and quantities.
5. Admin attaches reusable Modifier Groups and reviews required-choice rules price effects and recipe effects.
6. The system calculates estimated recipe cost and margin from current moving-average ingredient costs.
7. Admin activates the Menu Item after all readiness checks pass.

### 7.3 Complete a Counter Order

1. Operator searches or browses Menu Items by category.
2. Selecting a Menu Item opens configuration only when a variant modifier or note decision is required.
3. Operator selects the Variant required Modifier Options quantity and optional preparation note.
4. The order summary shows customer-facing item names and price effects. Ingredient details remain hidden from the operator unless troubleshooting permission allows them.
5. Operator reviews discounts and chooses Bayar.
6. The server re-resolves prices validates menu availability freezes recipe and modifier snapshots allocates payments and creates the Sale idempotently.
7. Inventory consumption deducts ingredients once and the receipt prints Menu Item Variant and chargeable Modifier Options.

### 7.4 Change a Recipe

1. Authorized user opens a Menu Item and selects a Variant recipe.
2. The editor shows current ingredient quantities units estimated cost and margin.
3. User changes ingredients and records an optional reason.
4. The system creates a new Recipe Version instead of overwriting the active version.
5. Future order items use the new version. Existing held open confirmed and completed records keep their frozen snapshots according to their order state.

### 7.5 Cancel or Refund

Before payment an authorized operator may remove an unprepared item. Once preparation has started cancellation requires the configured approval and a stock disposition. After payment a financial return follows the existing refund workflow. Ingredients are not automatically returned to stock because prepared food is usually not reusable. A permitted disposition may restore stock only when operations confirms the ingredients remain usable.

### 7.6 Serve a Table with Pay First

1. Operator creates an Order and collects payment through the normal checkout flow.
2. Operator assigns a vacant Table before payment or immediately afterward. The system opens a Dining Session and links the paid Order and Sale to it.
3. The Table becomes Terisi even though the first Order has no outstanding balance.
4. When the guest adds items the operator opens the same Table and selects Tambah Pesanan. The new Order is linked to the existing Dining Session and paid independently.
5. Each payment creates its own immutable Sale while all Orders Sales kitchen activity and receipts remain visible within the Dining Session.
6. Operator selects Tutup Meja after service is complete and no active kitchen work remains. Closing the Table is an operational action and is not implied by payment.

### 7.7 Serve a Table with Pay Later

1. Operator selects a vacant Table enters the guest count and opens a Dining Session using Bayar di akhir.
2. Operator adds and confirms the first Order. Confirmed items may be sent to the kitchen without payment.
3. Additional requests create new Orders under the same Dining Session so previously confirmed or served items are not rewritten.
4. The Table workspace shows the combined unpaid balance while retaining order-level and item-level history.
5. At checkout the operator selects unpaid items and completes settlement. One Sale may contain Sale Items sourced from several Orders.
6. The system permits Tutup Meja only when the outstanding amount is zero all required kitchen work is resolved and any cancellation exceptions are approved.

## 8 Functional Requirements

### 8.1 Business Setup

- The Business record must store vertical as retail fnb or hybrid and expose enabled capabilities through authenticated web and device bootstrap responses.
- Onboarding must ask the business type in plain language and explain that it changes available workflows rather than historical accounting.
- An Admin may change the vertical and capabilities only after the system shows affected navigation devices and configuration requirements.
- Disabling a capability must hide future operational entry points but preserve and expose historical records through their history screens.

### 8.2 Products and Ingredients

- Ingredient search must return only active non-deleted Products where is_ingredient is true and track_inventory is true unless the recipe line is explicitly non-stock.
- Every recipe quantity must use a Product Unit with a valid conversion to the Product base unit.
- A Product used by an active recipe cannot be removed or have its required unit removed until the dependency is resolved. The interface must name the affected Menu Items.
- Soft-deleted Products remain resolvable from recipe order sale and inventory history but cannot be selected for new recipes.
- A non-stock Product may be directly sellable but cannot be selected as a normal ingredient. Operational charges belong in the pricing or charge model rather than fake stock.

### 8.3 Menu Categories

- Menu Categories are business-scoped and separate from Product Categories.
- Each category stores name optional code display order active status and optional location availability.
- Category order controls the counter workspace and must be manually reorderable.
- Removing a category uses Hapus and is a soft delete. Historical order snapshots retain the category name when captured.

### 8.4 Menu Items and Variants

- A Menu Item requires business name category active state and at least one non-deleted Variant before activation.
- A Variant requires name display order default state and at least one current effective price for every location where it is available.
- Exactly one active Variant must be the default for a multi-variant Menu Item. A single Variant is automatically default.
- Variants may have different prices recipes preparation stations and availability.
- The server must prevent sale when the Menu Item Variant price or location availability is no longer valid.
- Images follow the existing product image storage and transformation conventions but remain associated with Menu Items.

### 8.5 Menu Pricing

- Variant prices must support a business-wide fallback and optional location overrides using the same effective-period semantics as product pricing.
- Modifier Option price adjustments may be zero or positive in the first release. Negative adjustments require a later explicit discount design.
- The server resolves base price and modifier adjustments using Variant location and order time. Client-submitted expected prices are concurrency checks rather than authority.
- Completed Order Items and Sale Items must snapshot the resolved base amount modifier amounts discount allocation and final line total.
- Price changes while an order is still editable must be shown before payment. Confirmed kitchen items retain their confirmed price unless an authorized reprice flow is used.

### 8.6 Recipes

- A Recipe belongs to one Variant or one Modifier Option and has version effective state yield quantity optional preparation notes creator and reason.
- Recipe Items contain Product Product Unit entered quantity normalized base quantity and optional waste factor reserved for a later enabled policy.
- Publishing a recipe version validates positive quantities unit ownership ingredient activity and business ownership.
- The system must calculate estimated cost using current location moving-average cost. The estimate is informational and must identify the location and calculation time.
- An active stock-tracked Variant must have a published Recipe or an explicit no-stock declaration requiring recipes.manage permission.
- Recipe versions are immutable after use by a committed Order Item. Corrections create a new version.

### 8.7 Modifier Groups and Options

- A Modifier Group stores name selection mode single or multiple minimum selections maximum selections required state and display order.
- A Modifier Option stores name active state display order price adjustment optional Recipe and optional kitchen label.
- Modifier Groups are reusable across Menu Items. Attachment order may differ by Menu Item without duplicating the group.
- The server validates minimum maximum and permitted options during order confirmation and checkout.
- A selected Modifier Option must snapshot its name price and recipe contribution on the Order Item.
- Examples include Tingkat gula Pilihan susu Tambahan and Tingkat pedas. Size belongs to Variant when it changes the core price or recipe.

### 8.8 Availability

- Menu Items Variants Modifier Options and categories may be unavailable globally or at selected locations.
- The first release supports manual availability and sold-out state. Time-of-day scheduling may be added later.
- A Manager may mark a Variant Habis for an assigned location without editing its recipe or permanent active state.
- The counter workspace must remove or clearly disable unavailable entries and explain Habis when the item remains visible.
- Checkout must reject a newly unavailable item and return a line-specific Indonesian message.

### 8.9 Orders

Orders must be separate from Sales. An Order represents operational intent and fulfillment. A Sale represents finalized money. Counter service may create and settle both in one user flow but the records remain distinct so later kitchen and table capabilities do not overload Sale status.

| Order status | Meaning | Allowed next states |
| --- | --- | --- |
| draft | Editable order not committed to fulfillment | confirmed cancelled |
| confirmed | Prices choices and recipes frozen for fulfillment | preparing ready served completed cancelled |
| preparing | At least one item is being prepared | ready served completed cancelled with approval |
| ready | All required items are ready | served completed |
| served | Items handed to customer or table | completed |
| completed | Operational fulfillment is complete; payment state remains separate | Terminal |
| cancelled | Order ended without normal completion | Terminal |

- Order Items have their own preparation state so one slow item does not block status detail for the rest.
- Every mutation requires an idempotency key from the client when network retries could duplicate an action.
- Held retail transactions remain separate from FnB Orders. Migration may reuse storage primitives only if the domain behavior remains explicit.
- The order number must be location-scoped human-readable and independent from the final invoice number.
- A table Dining Session may contain multiple Orders. Adding a request creates a new Order rather than reopening or mutating a completed or paid Order.
- An Order may exist without a Dining Session for takeaway and counter service. A dine-in Order must link to one Dining Session before it is committed to fulfillment.
- Fulfillment status and payment status are independent. A pay-later Order may be served or completed while its payable items remain outstanding on the Dining Session.

### 8.10 Kitchen Workflow Later Phase

- Menu Variants and Modifier Options may route to a preparation station such as Bar Hot Kitchen or Pastry.
- Confirming an Order creates Kitchen Tickets per station from frozen Order Item snapshots.
- Kitchen screens show order number elapsed time item quantity variant modifiers and preparation note. Prices and payments remain hidden.
- Accept Start Ready and Recall actions are idempotent and record actor and timestamps.
- Updates to an already-ticketed item generate an explicit addition cancellation or change event. The system must never silently replace the original ticket.

### 8.11 Table Service Later Phase

- Dining Areas contain ordered Tables with name or number capacity and active status.
- Table occupancy belongs to a Dining Session rather than to an Order or Sale. A Table may have at most one open Dining Session, enforced transactionally in application code.
- Dining Session status is open closed or cancelled. Closing and cancellation record actor time and reason and never remove linked Orders Sales or activity history.
- Each location configures a default settlement mode of pay_first pay_later or flexible. The selected value is copied to the Dining Session so later setting changes do not reinterpret an active visit.
- In flexible mode the operator selects Bayar di awal or Bayar di akhir when opening the Dining Session. Changing the mode after a committed Order requires authorized exception handling and must not alter existing Sales.
- A pay-first Dining Session may be opened before checkout or created by assigning a paid Order to a vacant Table immediately after checkout.
- Payment does not release a pay-first Table. It remains Terisi until an authorized user explicitly selects Tutup Meja after fulfillment is complete.
- A pay-later Dining Session may commit several Orders before payment. Its outstanding amount is derived from unpaid Order Item quantities less settled and cancelled quantities.
- Authorized staff can open transfer and close Dining Sessions with activity history. Transfer changes the Table while retaining the same session Orders and Sales.
- Merging sessions requires an explicit later design because it affects audit history settlement and table occupancy. The source sessions must never disappear.
- Split billing operates on remaining payable item quantities and amounts without mutating already paid Sale Items. The first table-service release may require full settlement if split billing is not yet enabled.
- Pay-later sessions require clear unpaid state Shift handover behavior and manager controls before Shift closure.
- A session can close only when there is no outstanding amount no unresolved kitchen work and no unapproved cancellation. A zero balance alone never auto-closes a Table.

### 8.12 Payment and Sale Creation

- FnB payment uses the existing Payment Method resolution allocation cash change Shift and invoice services.
- One fully paid counter Order creates one Sale in the first release.
- A Dining Session may link to many Sales. Under pay first each additional Order normally creates a separate Sale. Under pay later one Sale may settle unpaid items from several Orders.
- Sale Items snapshot Menu Item Variant Modifier labels prices quantities recipe cost and source Order Item identity. This source link is the settlement allocation and prevents the same payable quantity from being charged twice.
- A completed Sale is immutable. Adding another table Order creates new payable items and never appends lines to an earlier Sale.
- Financial totals follow the existing gross subtotal item discount receipt discount payment and refund semantics.
- The checkout transaction must prevent duplicate Sale payment and inventory consumption under retries or concurrent requests.

### 8.13 Ingredient Consumption

The first release posts ingredient consumption when payment completes for counter service. The inventory transaction uses the Sale or Order as its reference and deducts each frozen recipe component from the location inventory. Kitchen and pay-later modes will move the operational consumption trigger to committed preparation while preserving exactly-once posting and financial cost snapshots.

- Normalized consumption equals ordered quantity multiplied by Variant Recipe quantity plus every selected Modifier Recipe quantity.
- Consumption uses the Product base quantity and location moving-average cost at the configured posting time.
- The system creates immutable inventory transaction lines and updates balances inside one transaction with row locking.
- A Sale Item stores ingredient cost total and gross profit snapshots. Detailed component snapshots remain accessible for audit.
- Insufficient stock follows business policy. The recommended first release warns but allows sale for authorized locations because physical recipe usage can lead system balances. A later strict-stock capability may block.

### 8.14 Cancellation Refund and Stock Disposition

- Removing a draft Order Item creates no inventory reversal because no consumption has posted.
- A paid refund creates its own financial document using the existing return model and never rewrites the original Sale total.
- Refunding prepared food defaults to no stock restoration. The user must not be offered automatic ingredient restock.
- An authorized reviewer may record a separate inventory adjustment when reusable ingredients were not consumed. The adjustment must reference the cancellation or refund reason.
- Cancellation after kitchen preparation starts requires approval and a disposition such as belum dibuat bahan dapat dikembalikan or terbuang. Exact labels require operational review before kitchen release.

### 8.15 Offline and Synchronization

- Counter ordering must retain the current device bootstrap and offline sale strategy where practical.
- Bootstrap payloads include vertical capabilities menu categories items variants effective prices modifier rules availability and recipe version identifiers required for validation. Full ingredient recipes need not be exposed to ordinary operator interfaces unless offline consumption requires them.
- Offline payment stores immutable menu and modifier snapshots and syncs with idempotency keys. The server validates that referenced business location device and Shift remain valid.
- A stale price or availability change produces an actionable conflict. The system must not silently charge a different amount during background sync.
- Kitchen and pay-later workflows require online connectivity in their first release unless a separate conflict design is approved.

## 9 Interface Requirements

### 9.1 Design System

- Authenticated pages use app-page app-page-header app-page-title app-card app-card-header app-card-body app-form-stack and app-form-field.
- Emerald remains the primary color. Cards stay flat with borders and no hover shadows. Shadows are limited to transient layers.
- Inputs Buttons Labels CurrencyInput date pickers dialogs and other controls reuse shared primitives.
- Required fields use Label required and validation uses InputError.
- Status labels communicate through text border and background without decorative colored dots.
- All interfaces support keyboard focus reduced motion and responsive layouts.

### 9.2 Menu List

The page title is Menu with the primary action Tambah Menu. Search matches menu name code variant and category. Filters include category location recipe readiness and status. The table columns are Menu Kategori Varian Mulai dari Resep Ketersediaan Status and an unlabeled actions column. Mobile uses stacked rows with the same information order rather than hiding readiness or availability.

### 9.3 Menu Form

The form uses one app-card divided into sections rather than separate cards. Sections appear in this order Informasi Menu Varian dan Harga Resep Modifier Ketersediaan and an in-card action footer. Recipe editing switches by Variant. Estimated cost and margin identify the location used for current cost.

| Section | Primary controls | Validation emphasis |
| --- | --- | --- |
| Informasi Menu | Image name code category description | Name and category required |
| Varian dan Harga | Variant rows default state prices and location scope | One default and effective selling price |
| Resep | Ingredient combobox quantity unit cost estimate | Valid ingredient unit positive quantity |
| Modifier | Attached reusable groups order and override | Required choice rules remain satisfiable |
| Ketersediaan | Locations active state sold-out state | At least one location when active |

### 9.4 Product and Ingredient Form

The form adds Penggunaan near the main identity fields. Enabling Bisa dijual langsung reveals selling unit price and barcode requirements. Enabling Digunakan sebagai bahan makes the item searchable by recipe editors. Disabling Pantau stok while active recipes use the item must show dependencies and require resolution.

### 9.5 Modifier Management

The Grup Modifier list shows group name selection rule option count attached menu count and status. The form edits group rules followed by option rows with name additional price recipe indicator and status. Reuse must be visible so an Admin understands which Menu Items will receive an option change.

### 9.6 Counter Workspace

- The primary workspace shows category navigation menu search menu results active order lines and a payment summary that remains reachable.
- A Menu Item opens a configuration dialog only when required. Single-variant items with no required modifiers can be added directly.
- The configuration dialog places Variant first required Modifier Groups next optional groups next preparation note and quantity last.
- Order lines show Menu Item Variant quantity charged modifiers notes discounts and line total. Ingredient names do not appear.
- Availability or price conflicts appear near the affected line and prevent payment until resolved.

### 9.7 Kitchen Workspace Later Phase

The kitchen interface is organized by station and preparation state rather than by payment. Tickets show order number age service type item quantity variant modifiers and notes. Actions use Terima Mulai and Siap. Color supports priority but the text and layout remain understandable without color.

### 9.8 Table Workspace Later Phase

- The Meja page groups Tables by Dining Area and shows the table name capacity session age settlement mode outstanding amount and fulfillment state.
- Empty Tables show Kosong and the action Buka Meja. Active Tables show Terisi plus Bayar di awal or Bayar di akhir as text labels rather than color-only indicators.
- Opening a Table asks for guest count and settlement mode only when the location default is flexible. The default is preselected and visible.
- The Table detail header shows Table Dining Session number elapsed time guest count assigned operator and settlement mode. Primary actions are Tambah Pesanan Bayar Pindah Meja and Tutup Meja according to state and permission.
- The activity area groups lines by Order and shows its number time operator fulfillment status payment status and linked receipt. A summary shows total ordered total paid refund and outstanding amount across the Dining Session.
- For pay first Tambah Pesanan leads to an independent checkout and returns to the same occupied Table. For pay later it adds payable items to the session balance without forcing payment.
- Tutup Meja is disabled with a clear Indonesian reason when money or fulfillment remains unresolved. The interface must never imply that Lunas means the Table is automatically available.

### 9.9 Interface Copy

- Use Menu Varian Resep Bahan Grup Modifier Pilihan Tambahan Pesanan Dapur Meja Sesi Meja Bayar di awal Bayar di akhir Tambah Pesanan Tutup Meja and Hapus.
- Keep POS Shift Hold Recall Stock Receiving Stock Adjustment and Stock Opname according to existing product vocabulary.
- Never expose implementation terms such as polymorphic price recipe snapshot or soft delete to users.
- Removal actions always use Hapus rather than archive wording.

## 10 Data Requirements

The tables below define conceptual records and critical fields. Technical design may split audit snapshots into child tables or JSON only when queryability integrity and migration safety are demonstrated. Persistent operational models use SoftDeletes and AppActivityLog unless a documented exception applies. Migrations must not add database foreign-key constraints or unique indexes. Application services enforce uniqueness among non-deleted rows.

### 10.1 Existing Records to Extend

| Record | Proposed fields or relation | Purpose |
| --- | --- | --- |
| businesses | vertical | Retail FnB or Hybrid onboarding and navigation default |
| business settings or capability table | recipes kitchen table_service split_billing | Feature activation without overloading vertical |
| location FnB settings | default_settlement_mode | Default pay_first pay_later or flexible behavior for new Dining Sessions |
| products | is_sellable is_ingredient track_inventory | Independent direct-sale recipe and stock behavior |
| sales | dining_session_id nullable | Group table payments while preserving Sale as the immutable financial document |
| sale_items | source_type source_id source_order_item_id menu snapshots recipe_cost | Allocate payment to Order Item quantities and preserve financial snapshots |
| inventory_transactions | FnB order consumption reference type | Trace ingredient deduction to its operational source |

### 10.2 Menu Catalog Records

| Record | Critical fields |
| --- | --- |
| menu_categories | business_id name code display_order is_active timestamps deleted_at |
| menu_items | business_id menu_category_id name code description image_key is_active timestamps deleted_at |
| menu_item_variants | business_id menu_item_id name code is_default display_order preparation_station_id is_active timestamps deleted_at |
| menu_variant_prices | business_id variant_id location_id amount starts_at ends_at reason created_by timestamps deleted_at |
| menu_item_locations | business_id menu_item_id location_id is_available sold_out_at sold_out_by timestamps deleted_at |

### 10.3 Recipe Records

| Record | Critical fields |
| --- | --- |
| recipes | business_id recipeable_type recipeable_id version yield_quantity status effective_at reason created_by timestamps deleted_at |
| recipe_items | recipe_id product_id product_unit_id quantity base_quantity display_order timestamps deleted_at |
| order_item_recipe_snapshots | order_item_id source_recipe_id source_version component snapshots total_cost calculation time |

### 10.4 Modifier Records

| Record | Critical fields |
| --- | --- |
| modifier_groups | business_id name selection_mode minimum_selections maximum_selections is_required display_order is_active timestamps deleted_at |
| modifier_options | business_id modifier_group_id name code price_adjustment display_order is_active timestamps deleted_at |
| menu_item_modifier_groups | menu_item_id modifier_group_id display_order optional rule override timestamps deleted_at |

### 10.5 Order and Kitchen Records

| Record | Critical fields |
| --- | --- |
| dining_areas | business_id location_id name display_order is_active timestamps deleted_at |
| tables | business_id location_id dining_area_id name code display_order capacity is_active timestamps deleted_at |
| dining_sessions | business_id location_id table_id session_number settlement_mode status guest_count opened_by opened_at closed_by closed_at timestamps deleted_at |
| orders | business_id location_id dining_session_id nullable order_number service_type shift_id operator_id status totals notes opened_at confirmed_at completed_at timestamps deleted_at |
| order_items | order_id menu_item_id variant_id names and price snapshots quantity status notes totals recipe_cost idempotency key timestamps deleted_at |
| order_item_modifiers | order_item_id group and option references name price quantity and recipe snapshots timestamps deleted_at |
| kitchen_tickets | business_id location_id station_id order_id sequence status printed_at accepted_at ready_at timestamps deleted_at |
| kitchen_ticket_items | ticket_id order_item_id quantity status notes event timestamps deleted_at |

### 10.6 Snapshot Requirements

- Order Item snapshots include menu name variant name category name service type base price quantity notes and applied discounts.
- Modifier snapshots include group name option name price adjustment quantity and ingredient contribution.
- Recipe snapshots include Product identity unit conversion entered quantity normalized base quantity unit cost and cost total.
- Changing deleting or restoring catalog records must not alter completed order receipt cost stock or report history.
- Snapshot data must remain queryable enough to explain a line without loading soft-deleted current configuration.

## 11 Business Rules and Invariants

1. A Menu Item is never an inventory balance. Only Products hold stock.
2. A recipe consumes Products through valid Product Units and stores normalized base quantity.
3. A customer receipt never substitutes ingredient names for the ordered Menu Item.
4. A recipe version used by a committed Order Item is immutable.
5. A Sale is the financial document. An Order is the operational document. Their statuses must not be merged.
6. Every paid amount belongs to one Sale Payment record and every Sale links to its source Order when applicable.
7. Every ingredient deduction posts exactly once despite retries device reconnection or concurrent requests.
8. A refund does not rewrite the original Sale or automatically restore prepared ingredients.
9. Price recipe name modifier and cost history are snapshots and remain stable after catalog changes.
10. Business and location scope apply to every catalog order sale kitchen inventory and report query.
11. Soft-deleted records remain visible through historical relationships but cannot be selected for new configuration.
12. Application services enforce non-deleted uniqueness. Database migrations do not add unique indexes or foreign-key constraints.
13. A Table is occupied by a Dining Session not by an Order or Sale and may have at most one open Dining Session.
14. One Dining Session may group many Orders and many Sales while each Sale remains an immutable financial document.
15. Payment does not close a Dining Session. Pay-first Tables remain occupied until operational closure.
16. A pay-later Dining Session cannot close while any payable quantity or required fulfillment work remains unresolved.
17. Additional ordering creates a new Order and never mutates an earlier completed Sale.

## 12 Integration and API Requirements

### 12.1 Service Boundaries

| Domain service | Responsibility |
| --- | --- |
| Menu Catalog Service | Menu categories items variants availability and readiness |
| Menu Pricing Service | Effective Variant and Modifier price resolution by location and time |
| Recipe Service | Recipe validation versioning cost estimation and frozen snapshots |
| Order Service | Order lifecycle item choices totals state transitions and idempotency |
| Dining Session Service | Table occupancy settlement mode repeat ordering transfer closure and outstanding balance |
| Kitchen Service | Ticket routing event transitions and station views |
| FnB Inventory Consumption Service | Expand recipe snapshots and post ingredient movements exactly once |
| Sale Checkout Service | Shared payment allocation financial snapshots invoice and receipt coordination |

Controllers remain thin. Validated Form Requests own input rules. Services own transactional business logic. API Resources own response shapes. Frontend API clients own mutations. Cross-domain orchestration may call services but must not duplicate their invariants.

### 12.2 Device Bootstrap

- Return business vertical enabled capabilities location machine Shift user and permission context.
- Return a versioned menu payload or delta token with categories items variants prices modifier rules and availability.
- Include server time and pricing version information required for stale-client detection.
- Exclude recipe cost and sensitive inventory values from ordinary operator payloads unless required for offline consumption.

### 12.3 Order and Checkout Contracts

- Order requests identify Menu Item Variant selected Modifier Options quantity note expected prices and a client-generated idempotency key.
- Dine-in Order requests identify the Dining Session. Opening a session identifies Table guest count settlement mode and a client-generated idempotency key.
- The server returns normalized prices validation messages and a stable Order Item identifier.
- Checkout accepts one or more payable Order Item quantities payment lines discount data completion time and checkout idempotency key. It revalidates all authoritative values and links every resulting Sale Item to its source Order Item.
- Table closure uses a separate idempotent command and revalidates outstanding settlement kitchen and cancellation conditions. Checkout must not close a Dining Session implicitly.
- Conflict responses identify the affected line and reason including price changed unavailable modifier invalid recipe unavailable or Shift invalid.
- API contract snapshots must cover Retail and FnB payloads so adding one vertical cannot silently remove fields from another.

## 13 Nonfunctional Requirements

### 13.1 Reliability and Transactions

- Order confirmation payment Sale creation inventory consumption and receipt coordination use explicit database transactions appropriate to their boundary.
- Idempotency covers order creation item mutation checkout kitchen events and offline sync.
- Inventory balances use row locking and immutable ledger records according to the existing inventory service.
- A failure after payment authorization but before local persistence must be recoverable without charging or consuming stock twice.

### 13.2 Performance

| Operation | Target under normal load |
| --- | --- |
| Menu search or category browse | Visible response within 300 ms from local cache and within 800 ms from API |
| Add configured item | Local interface update within 150 ms |
| Server order validation | 95th percentile below 750 ms excluding network |
| Checkout | 95th percentile below 2 seconds excluding external payment-provider delay |
| Kitchen event update | Visible at station within 2 seconds while online |

### 13.3 Security and Audit

- Every mutation requires authenticated actor device business and location context as applicable.
- Permissions are checked on the server. Supervisor approval uses the existing Supervisor Mode pattern when performed on a cashier device.
- Activity logs record menu recipe modifier availability order cancellation kitchen exception and capability changes.
- Sensitive payment fields follow the current Payment Method field handling and are not copied into kitchen or recipe data.
- Exports and reports respect business location and role scope.

### 13.4 Accessibility and Localization

- Primary interface copy is Indonesian and uses established retail and operational terms.
- All interactive controls have visible keyboard focus accessible names and touch targets appropriate to cashier devices.
- Status cannot depend on color alone. Reduced-motion preferences are respected.
- Currency uses Indonesian separators while stored values remain numeric. Dates use shared Indonesian date controls and API-safe values.

## 14 Reporting and Analytics

| Report | Required dimensions | Primary measures |
| --- | --- | --- |
| Penjualan Menu | Date location menu category item variant operator service type | Quantity gross sales discount net sales refunds |
| Laba Menu | Date location item variant | Net sales recipe cost snapshot gross profit margin |
| Penggunaan Bahan | Date location Product Menu Item source | Expected base quantity consumed cost and adjustment variance |
| Penjualan Modifier | Date location group option Menu Item | Selection count additional revenue ingredient cost |
| Kinerja Dapur | Date location station service type | Ticket count accept time preparation time ready time cancellations |
| Pesanan Terbuka | Location table Dining Session settlement mode Shift operator age | Open amount item count order count paid amount oldest update and unpaid exposure |

- Reports use transaction snapshots rather than current menu recipe or ingredient configuration.
- Recipe variance compares expected consumption with ledger and count outcomes. It must be labeled as expected usage and not presented as confirmed waste without supporting operational data.
- Retail and FnB sales combine in shared financial totals while preserving a source dimension for analysis.
- Dashboard additions must remain compact and location-aware. Detailed operational metrics belong in reports rather than the global header.

## 15 Migration and Rollout

### 15.1 Database Migration

1. Add business vertical and capability storage with retail defaults for every existing Business.
2. Add Product usage flags with is_sellable true is_ingredient false and track_inventory true for existing Products.
3. Create FnB catalog recipe modifier order and optional kitchen tables using business indexes soft deletion and no database foreign-key or unique constraints.
4. Add source linkage and FnB snapshot fields without changing existing Retail Sale Item interpretation.
5. Backfill only deterministic defaults. Do not infer ingredients menus or recipes from retail Product names.

### 15.2 Compatibility

- Retail businesses receive identical routes navigation cashier payloads checkout inventory and reporting behavior unless they enable Hybrid or FnB.
- Existing device application versions continue receiving compatible bootstrap and Product payloads during a defined support window.
- New response fields are additive. Breaking contract changes require a versioned endpoint or coordinated device release.
- Rollback disables FnB capabilities and preserves created records. It must not delete orders sales recipe snapshots or stock movements.

### 15.3 Pilot Rollout

1. Use an internal demo business to validate menu configuration and recipe costing with representative ingredients units and modifiers.
2. Pilot one quick-service location with online checkout and non-blocking low-stock policy.
3. Reconcile a full operating day across orders sales payments ingredient movements Shift totals receipts refunds and reports.
4. Run Stock Opname after the pilot period and compare actual variance with expected recipe consumption.
5. Enable additional locations only after duplicate protection cost snapshots and operator workflows pass review.

## 16 Delivery Plan

| Phase | Included | Not included | Verification gate |
| --- | --- | --- | --- |
| 1 Foundation | Vertical capabilities Product usage Menu Variant pricing Recipe Modifier admin UI | Order payment kitchen tables | Admin config creates valid active menu and cost estimate |
| 2 Quick service | Counter order checkout Sale receipt ingredient consumption refund reports | Kitchen display table service split bills | End-to-end paid order reconciles financial and inventory records |
| 3 Kitchen | Stations tickets item states elapsed time change events | Tables split billing | No duplicate or lost ticket under retries |
| 4 Table service | Areas tables Dining Sessions repeat orders pay-first pay-later transfer closure and optional split settlement | Reservations delivery marketplaces | Both settlement modes reconcile Orders Sales table occupancy and Shift totals |

### 16.1 Engineering Sequence for Phase 1

1. Introduce vertical capabilities and Product usage fields with regression coverage.
2. Create menu category item variant price and availability models services requests resources and permissions.
3. Create versioned Recipe and Modifier domains with dependency checks and cost estimation.
4. Build management routes pages dialogs and API clients using the PrimaPOS design system.
5. Add contract and feature tests for business scoping soft-deleted dependencies location pricing and recipe version immutability.

## 17 Acceptance Criteria

### 17.1 Foundation

- Given an existing business after migration its vertical is retail and its cashier behavior is unchanged.
- Given an FnB business an Admin sees Menu Kategori Menu and Grup Modifier while a user without menu.view does not.
- Given a Product marked only as an ingredient it appears in recipe search and does not appear in direct-selling Product results.
- Given a Product used by an active Recipe attempts to remove the Product or required Unit fail with affected Menu names.
- Given a Recipe is used by a committed Order Item editing it creates a new version and does not change the snapshot.

### 17.2 Menu and Modifier

- An active Menu Item cannot exist without an active Variant current location price and valid availability.
- A required single-select Modifier Group rejects zero selections and more than one selection.
- A multi-select group rejects selections outside its minimum and maximum.
- A Modifier Option with a recipe adds both its price and ingredient consumption exactly once.
- Changing a current price while an editable order is open produces a line-specific conflict before payment.

### 17.3 Quick Service Checkout

- Paying an Order creates one completed Sale one set of Sale Payments one set of Sale Items and one ingredient consumption transaction.
- Retrying the same checkout idempotency key returns the original result without duplicate invoice payment or stock movement.
- The receipt shows Menu Item Variant chargeable Modifier Options discounts and totals and does not list ingredients.
- The inventory ledger shows each ingredient base quantity location cost and source Order or Sale.
- Gross profit uses the frozen ingredient cost and remains unchanged after ingredient cost or recipe updates.

### 17.4 Refund

- A refund creates a separate return document and leaves the original Sale total unchanged.
- Default refund behavior does not add recipe ingredients back to stock.
- Any stock restoration occurs through an explicit authorized inventory movement with a reason and source reference.

### 17.5 Table Service

- Given a pay-first location a paid Order can be assigned to a vacant Table and opens a Dining Session without creating another Sale.
- Given a paid Order in an open pay-first Dining Session selecting Tambah Pesanan creates a new Order and a new Sale while the earlier Sale remains unchanged.
- Given a fully paid pay-first Dining Session its Table remains Terisi until an authorized user explicitly closes it.
- Given a pay-later location opening a Table creates a Dining Session before payment and several confirmed Orders may be added to it.
- Paying a pay-later Dining Session may create one Sale whose Sale Items reference unpaid Order Items from more than one Order.
- Retrying settlement cannot charge an already settled Order Item quantity or create a duplicate Sale.
- A Dining Session cannot close with an outstanding amount active kitchen work or an unapproved cancellation.
- Two concurrent attempts to open the same Table result in one open Dining Session and one clear conflict response.
- Changing the location default settlement mode does not change the mode stored on an active Dining Session.

### 17.6 Verification Suite

- Feature tests cover authorization tenancy location scope soft-deleted dependencies validation and state transitions.
- Contract tests snapshot Retail and FnB device payloads.
- Concurrency tests cover checkout idempotency inventory row locking duplicate kitchen events and simultaneous price changes.
- UI tests cover keyboard operation mobile layout required modifier validation price conflicts empty states and Indonesian copy.
- Before Laravel tests run an isolated nonexistent APP_CONFIG_CACHE path is used and the effective database is verified as SQLite.

## 18 Risks and Mitigations

| Risk | Effect | Mitigation |
| --- | --- | --- |
| Retail assumptions remain inside checkout | Menu additions create conditional logic and regressions | Introduce sellable-line contracts and domain services before FnB checkout |
| Recipes change after an order | Historical cost and stock cannot be explained | Version recipes and freeze component snapshots at commitment |
| Duplicate network actions | Double charge duplicate ticket or double stock deduction | Idempotency keys unique application checks and transactional source markers |
| Unit conversion errors | Ingredient balances drift silently | Require Product Units normalize to base quantity and test decimal precision |
| Pay-later complexity enters too early | First release becomes difficult to reconcile | Ship paid counter orders before table and split workflows |
| Table occupancy is coupled to payment | Paid guests disappear from the table view or repeat orders mutate old Sales | Model one Dining Session per table visit and keep closure explicit |
| Repeat orders are combined without source allocation | Duplicate charges and unclear refunds | Link every Sale Item to its source Order Item and settle only remaining quantities |
| Low stock blocks valid operations | Operators cannot sell while recipe balances lag reality | Start with warning policy and make strict mode an explicit capability |
| Menu and Product concepts blur | Warehouse and receipt data become misleading | Separate Menu records and keep Ingredients in Products |

## 19 Open Product Decisions

| Decision | Recommended default | Needed before |
| --- | --- | --- |
| Business vertical storage | Enum retail fnb hybrid plus capability records | Foundation implementation |
| Ingredient shortage policy | Warn and allow with audit | Quick-service pilot |
| Recipe commitment point | Payment for counter service preparation start for kitchen or pay-later | Kitchen design |
| Service charge and tax | Keep outside ingredient Product records and define charge calculation separately | Commercial FnB launch |
| Variant price model | Effective-dated fallback and location override matching Product pricing semantics | Menu price implementation |
| Modifier price inheritance | Business-wide price first then location override if required by pilot | Modifier implementation |
| Kitchen connectivity | Online required for first kitchen release | Kitchen pilot |
| Order numbering | Location and local-date sequence separate from invoice | Quick-service implementation |
| Default table settlement mode | Configure pay_first pay_later or flexible per location and snapshot the selected mode on each Dining Session | Table-service implementation |
| Pay-first table assignment timing | Allow Table selection before payment or immediately after successful payment | Table-service interaction design |
| First table settlement scope | Full settlement first; enable item split only after allocation and refund rules pass review | Table-service implementation |

## 20 Appendix

### 20.1 Example Menu Configuration

| Level | Configuration |
| --- | --- |
| Product | Biji Kopi base unit gram is_ingredient true track_inventory true |
| Product | Susu Segar base unit milliliter is_ingredient true track_inventory true |
| Menu Item | Café Latte category Kopi |
| Variant Regular | Rp25.000 recipe 18 g Biji Kopi and 200 ml Susu Segar |
| Variant Large | Rp31.000 recipe 24 g Biji Kopi and 300 ml Susu Segar |
| Modifier Group | Tambahan multiple select minimum 0 maximum 3 |
| Modifier Option | Extra Shot plus Rp7.000 recipe 18 g Biji Kopi |

### 20.2 Example Cost Snapshot

For one Regular Café Latte with Extra Shot the frozen recipe consumes 36 g coffee beans and 200 ml milk. If the location moving-average costs at commitment are Rp240 per gram and Rp22 per milliliter the component cost is Rp8.640 plus Rp4.400 for a total recipe cost of Rp13.040. The Sale Item stores Rp13.040 even when later receiving changes either moving-average cost.

### 20.3 Readiness Checklist

- Domain boundaries approved by Product and Engineering
- Counter-service first release confirmed
- Service charge and tax behavior documented
- Business vertical and capability migration reviewed
- Menu recipe modifier and order schemas reviewed
- Retail API and checkout compatibility tests defined
- Pilot menu ingredient units costs and expected reports prepared
- Operational rules for cancellations refunds waste and low stock approved
- Location defaults and permissions for pay-first pay-later and flexible settlement approved
- Dining Session closure Shift handover repeat-order and concurrent table-opening scenarios approved

### 20.4 Implementation Reference

Implementation must follow the PrimaPOS Engineering Guide. Use validated Form Requests thin controllers transactional services model accessors for derived values API Resources for response shapes frontend API clients for mutations AppActivityLog and SoftDeletes. Domain services belong under Catalog Inventory Pos Sales and a dedicated FnB domain folder as agreed during technical design. Shared helpers remain cross-cutting only when both Retail and FnB use the same invariant.
