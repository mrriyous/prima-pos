# Implementation Plan: MAV, FIFO, and Inbound Delivery Cost

Status: Implemented in both working trees; final release acceptance gates remain open (see execution notes below).
Prepared: 26 October 2026.
Repositories: Laravel backend/web portal `prima-pos`; Flutter cashier app `PrimaPosCashier`.

## 1. Outcome and agreed requirements

- Support Moving Average (MAV) and FIFO from the initial product implementation.
- Retain one inventory balance per product per inventory location.
- Provide a management settings page for the COGS method.
- Calculate authoritative COGS on the server when a synced sale is posted to inventory.
- Snapshot the actual costing method on every sale item.
- Record inbound delivery separately, allocate it to receiving items, and include it in inventory value and COGS while retaining a reporting breakdown.
- Cover web receiving and cashier-app receiving, sales sync, returns, Stock Adjustment, Stock Opname, opening stock, and reports.
- Do not build legacy-business reconstruction, historical FIFO replay, or data migration tooling. Add normal forward schema migrations; never modify an already applied migration or clear user data.

## 2. Proposed first-release boundaries

These are explicit scope decisions for the implementation, rather than assumptions hidden in code:

- One method per business; MAV is the explicit default. Quantities and values remain scoped to each inventory location. The original location-selection request is deferred, not discarded.
- Authorized users can change the COGS method at any time. Each change affects future inventory postings only; it never recalculates posted sales, historical allocations, or previously recognized COGS. Location overrides remain deferred.
- Resolve and snapshot the current business policy inside the inventory-posting transaction, when COGS is actually calculated. A sale accepted before a change but still pending uses the method active when it is posted. Device sale time, sync acceptance time, and cached app settings do not select the method. Once posted, retries use the original posting and method.
- FIFO uses committed server posting order, not device sale time. Store business occurrence time separately from posting time. Late offline sales do not replay previous allocations.
- Delivery is confirmed before completing receiving. Completed acquisition costs are immutable; late freight invoices require a future adjustment document.
- Delivery allocation uses merchandise value. Zero delivery is valid. Positive delivery with zero total merchandise value is rejected with a clear validation message; no arbitrary equal allocation.
- Retain offline selling and negative stock. Missing inventory produces an explicit provisional cost shortfall, not a rejected commercial sale or silently final zero cost.
- COGS method administration belongs to the web management portal. The app receives method metadata read-only; Supervisor Mode does not grant accounting-policy editing.
- New stock-transfer, PO, supplier-master, batch/expiry, and accounting-journal modules are outside this feature. Define transfer extension contracts, but do not claim transfers are implemented.

## 3. Current code and required changes

### Backend

- `app/Services/Inventory/InventoryService.php`: MAV formulas, negative-stock corrections, historical `saleCost()`, issue/restore/adjust/opname paths, row locking, and legacy product mirrors.
- `app/Services/Sales/OfflineSaleSyncService.php` and `SaleCheckoutService.php`: currently calculate estimated historical MAV cost before stock is posted. Replace that with pending costing metadata; policy/method remain unset until inventory posting.
- `app/Services/Sales/SaleStockProcessor.php`: currently deducts stock later using the saved cost. Make it the authoritative allocation/costing boundary and update each sale item atomically with its stock posting.
- `app/Services/Inventory/StockReceivingService.php`: allocate delivery across the whole completed document before posting its lines.
- `app/Services/Sales/SaleReturnService.php`: reverse original cost components using allocation provenance, including partial returns and voids.
- `app/Services/Sales/Reports/GrossProfitReport.php`: currently sums sale snapshots and sellable-return reversals. Add cost components, unresolved-cost coverage, and posted cost-correction entries; the current report does not include those corrections.
- `app/Models/BusinessSetting.php`, `routes/settings.php`, settings controllers/requests/resources, and settings navigation: inventory settings page.
- Inventory overview, movement resources, exports, imports, and receiving/sale detail resources: remove assumptions that every valuation is MAV.

### Cashier app

- `lib/data/remote/api_client.dart`: receiving requests/detail and sync response parsing.
- `lib/app_controller.dart`: receiving submission/update and bootstrap refresh.
- `lib/features/inventory/inventory_page.dart`: delivery input, draft restoration, authoritative allocation detail and document totals.
- `lib/data/models/inventory_operation.dart`: receiving charge and cost breakdown models.
- `lib/data/models/store_metadata.dart`: bootstrap policy metadata and capabilities.
- `lib/data/models/sale_history.dart`: optional server costing state and permitted cost detail.
- `lib/data/models/sale_receipt.dart`, `lib/repositories/sale_repository.dart`, and `lib/data/local/app_database.dart`: verify queued commercial snapshots remain stable. Local schema is currently version 10; bump only if persisted local structure actually changes.

## 4. Data model

Final field names should be checked against existing casts and API conventions before coding. Monetary totals use decimal(18,2); quantities use decimal(15,4); per-base-unit costs use suitable decimal precision. Use exact decimal arithmetic or scaled integers, not accumulated binary float arithmetic.

### Business policy

Add `inventory_costing_policies` with business_id, method (`mav`, `fifo`), effective_at, ended_at, created_by, and reason. Every actual method change ends the current policy and creates a new immutable version; saving the same method is a no-op. One current policy per business is enforced in a service while holding the business row lock. Posted transactions and costed sale items store policy_id and costing_method. Pending sale items have neither until costing occurs.

Policy changes and all inventory postings acquire the same business-row lock before product/location balance locks. This establishes a single committed ordering: an operation already holding the lock finishes with the old policy; subsequent postings use the new policy. Keep transactions short and monitor contention. There is no permanent policy lock or stock-history restriction in the UI.

### Continuous layers and prospective method changes

Maintain receipt layers continuously under both MAV and FIFO. Every available inbound quantity has its own source layer; every issue consumes layer quantities oldest first. The selected costing method determines the recognized cost, independently of this quantity-provenance order.

- FIFO recognizes the carrying values removed from the oldest remaining layers.
- MAV recognizes the issue quantity's share of the balance's merchandise and delivery pools. Record which source quantities were consumed, then reconcile remaining layer carrying values to the remaining MAV pools through explicit valuation adjustments.
- Original receipt quantities and acquisition values remain immutable. Remaining carrying values may differ from original purchase values after MAV issues; adjustments must explain that difference.
- Switching FIFO to MAV or MAV to FIFO creates only a policy version. Preserve all open layer identities, quantities, ordering, and carrying values. Do not close layers, collapse receipts into a synthetic opening layer, or reconstruct purchase history on a method switch.
- No movement means no quantity or valuation adjustment, regardless of how many times the method changes. The next posting reads the active policy and uses the same reconciled layer state.
- Open shortfalls retain their originating method and provisional basis and remain settleable under a later policy. Keep available layers and shortfalls separate.
- Past sales remain unchanged. Returns reverse original sale components but add sellable inventory through the current method. Distinguish original_sale_costing_method from the return inventory-posting method.

The settings explanation must disclose that FIFO after MAV uses the retained layers' current carrying values, which may include documented MAV adjustments. It does not reset layers to original supplier prices or retroactively calculate pure FIFO for prior MAV periods. Reports can group sales by their stored method and inspect original acquisition costs separately.

### Receiving

- Header: delivery_cost, allocation_method (`merchandise_value`), merchandise_total, landed_total, allocation_version.
- Item: merchandise_total, allocated_delivery_cost, landed_total; preserve existing unit_cost as supplier price per selected purchase unit. Base quantity and conversion are immutable posting snapshots.
- Return allocation amounts and formatted labels through resources. Drafts may be incomplete; final completion computes and persists the authoritative allocation once.

### Inventory balance

- Keep quantity, stock_value, average_cost initially to minimize dependent changes.
- Add merchandise_value and delivery_value. stock_value always equals their sum.
- For positive stock, average_cost is combined carrying value divided by quantity. Under FIFO it is a display summary, never the next issue cost.
- Retain a last-known valid component unit-cost basis for provisional shortfalls; use catalog merchandise cost and zero delivery only when no actual acquisition basis exists, recording the fallback source.
- Zero quantity has zero component values; retained last-known costs are separate from current valuation.

### Acquisition layers and issue allocations

Add `inventory_cost_layers`: business/location/product scope, source transaction line, posting sequence, received/posted timestamps, original and remaining base quantity, immutable original merchandise/delivery values, remaining merchandise/delivery carrying values, and source kind. Create and maintain these layers for both methods.

Add `inventory_cost_allocations`: outbound transaction line, source layer, base quantity, merchandise_cost_total, delivery_cost_total, cost_total, allocation sequence, and optional original-allocation reference for reversals.

Add append-only `inventory_layer_value_adjustments`: layer_id, triggering transaction line, policy_id, signed merchandise/delivery deltas, and reason. These explain carrying-value redistribution after MAV withdrawals and any other supported pool valuation change. They do not represent additional expense or a second COGS entry.

Allocation records distinguish removed layer carrying values from recognized cost components. For FIFO these match. For MAV the recognized allocation components sum to the issue's MAV COGS, while removed carrying values and subsequent layer adjustments explain the inventory movement. Reconcile open layers under both methods; balances are summaries of this same state, never a separate competing valuation ledger.

MAV issue algorithm: calculate target remaining component pools from the pre-issue MAV basis; consume oldest layer quantities and their proportional carrying values; redistribute each target available component value across surviving layers in proportion to their post-consumption carrying value for that component. If component weights total zero, use remaining base quantities. Use largest-remainder monetary allocation with stable layer-id tie breaking; retain nonnegative values and allocate residuals exactly. Record every nonzero delta. Separate shortfall liabilities from available component targets. Full layer consumption removes its exact remaining component values; full stock exhaustion leaves no residual. This rule also applies when a return or other supported posting changes a MAV pool in a way not already represented by its inbound layer.

Updating many surviving layers on each MAV withdrawal can be expensive. Benchmark this explicit implementation before release; if needed, use a mathematically equivalent lazy adjustment representation with tested materialization and reconciliation. Do not omit reconciliation for performance.

Add explicit `inventory_cost_shortfalls` linked to sale item and issue line: outstanding base quantity, provisional component values, basis/source, settled quantity, status. Settlement records link receipts to shortfalls and cost-correction entries, permitting partial settlement and idempotent retries.

### Movement and sale snapshots

- Inventory transaction lines: policy_id, costing_method, component totals, total cost, component values after posting, and posting timestamp/sequence. Keep occurrence time distinct.
- Sale items: policy_id, costing_method, costing_status (`pending`, `provisional`, `final`), merchandise_cost_total, delivery_cost_total, unit_cost, cost_total, gross_profit, costed_at.
- Pending costs are absent/null, not known zero. Audit all existing sums/casts/accessors that assume non-null cost. A known zero acquisition cost remains valid.
- unit_cost remains combined cost per base unit; cost_total is authoritative. Never reconstruct total cost by multiplying a rounded blended unit cost.
- Sale return items snapshot both original component reversals and method; retain links needed to prevent the same allocation quantity/value being returned twice.
- Corrections are append-only financial entries with both cost components and recognition date; keep original sale snapshots intact. Reports add corrections rather than overwriting historical sale costs.

New persistent operational models follow AppActivityLog and SoftDeletes. Posted cost records cannot be edited/deleted through ordinary CRUD; correction documents preserve audit history. Add ordinary composite indexes, no foreign-key constraints or new unique indexes. Enforce ownership and idempotency under stable parent-row locks.

## 5. Posting rules

### Receiving and freight

1. Validate the document, selected-unit quantities/prices, delivery amount, ownership, and completion permission.
2. Compute merchandise totals from captured quantities and prices.
3. Allocate delivery proportionally by merchandise value using integer minor units and largest remainders; break equal remainders by stable item position/id.
4. Assert sum of item allocations equals header delivery exactly, and sum of landed totals equals merchandise plus delivery.
5. Lock affected balances in deterministic product/location order. Settle prior shortfalls first; create receipt layers for remaining available quantities under either method. Record receipt provenance and any cost-correction components.
6. Commit completion, valuation, and all movement rows in one transaction. A retry returns existing posting; it cannot charge delivery or create layers twice.

Draft edit/reopen preserves entered supplier prices and delivery charge. Draft allocation previews are estimates until completion. Reject updates to financial fields of completed documents.

### Sales sync and worker

1. Accept and validate the existing immutable commercial payload; preserve its idempotency fingerprint. Reject/ignore client-authored COGS according to the documented contract; never use it for valuation.
2. Mark items pending without assigning an authoritative costing method. Sync acknowledgement means sale accepted, not necessarily cost finalized.
3. Worker acquires the shared business-policy lock, resolves current policy, then locks sale items, balances, and affected layers. It derives authoritative base quantity from the stored sale snapshot, not the current unit conversion.
4. Consume layer quantities in FIFO order under either method; calculate FIFO carrying-cost or MAV pooled-cost withdrawals as selected. Persist issues, allocations, MAV layer-value adjustments, shortfalls, balance updates, and sale component costs in the same transaction.
5. Set final when fully covered, provisional when an unresolved shortfall remains. Keep stock_processed distinct from costing_status: inventory may be deducted while COGS is provisional.
6. Retried/concurrent workers do not duplicate issues, allocations, or finalization. Posting order is assigned under the balance/location lock and reflects successful commits, not reservation of an auto-increment id before lock acquisition.

For large layer histories fetch bounded open layers until quantity is covered; index open-layer lookup and avoid loading every historical layer. Inventory guards and policy locks must participate in the same posting transaction.

### Negative stock and settlement

- Allocate available stock first; value only the uncovered quantity provisionally using the recorded fallback basis.
- Track negative component values separately from positive available layers. The balance includes both available layers and open shortfall liabilities.
- A receipt settles oldest outstanding shortfalls before adding new available quantity. Post actual-minus-provisional corrections per component for the settled quantity.
- Partial receipts leave the remainder provisional. Mark the sale item final after all shortfalls close; its original provisional snapshot remains explainable through linked corrections.
- Report final effective cost as original cost plus signed corrections, without both rewriting the original and adding the correction.

### Returns and voids

- Process pending stock before returning a sale, as the existing service does.
- Partial FIFO returns reverse allocation portions in a documented deterministic order (original allocation sequence), capped by unreturned quantity and remaining original component values. Final reversal takes monetary residuals.
- A sellable return creates a new inbound layer under either method at the reversed original components and updates the balance; it does not reopen an old receipt layer.
- Unsellable returns refund revenue without adding sellable inventory or reversing original sale COGS a second time.
- A return against an unresolved shortfall first cancels its uncovered quantity and provisional value. Split covered/uncovered portions explicitly. Later receipts settle only the outstanding obligation; avoid creating positive layers for never-received returned stock.
- Voids use the same reversal engine, preserve original method snapshots, and retain current report conventions for excluding voided commercial sales without leaving orphan cost corrections.

### Stock Adjustment and Stock Opname

- Decreases use the selected issue strategy and component allocation.
- Surpluses use an explicit valuation rule disclosed on the adjustment form and Stock Opname approval confirmation: current merchandise carrying cost, or catalog fallback when stock is empty, with zero new delivery charge. The posting snapshots the applied cost for audit. Do not ask blind cashier counting to estimate acquisition costs. A manually entered surplus-cost override is outside the initial UI.
- Preserve existing campaign freeze and approval idempotency. A zero delta creates no value movement.
- Opening-stock and seed/import paths use the same receipt engine; no direct nonzero balance writes bypass layers.

## 6. Backend contracts and UI

Keep existing API routes wherever practical. Add fields rather than replacing commercial sale request fields.

- Bootstrap: inventory_costing.method, policy_id, method_label, effective_at; receiving_delivery_cost capability/version. Cached metadata is informational; server is authoritative. Refresh on normal bootstrap sync after settings changes.
- Receiving create/update: optional delivery_cost default zero; completion calculates allocations. List/detail responses include document totals and per-item allocated delivery and landed totals.
- Sale response/history: per-item method/status and permitted cost breakdown; do not expose confidential COGS to cashier roles merely because the server stores it. Only authorized reporting/detail responses expose amounts.
- Sync response can acknowledge pending/provisional/final status; app upload success remains independent of final costing. Server history refresh supplies later state; do not introduce a costing polling loop for normal checkout.
- Document request/response fixtures and update `tests/Feature/Api/snapshots/cashier-api-contract.json` deliberately.

Web settings route: `/settings/inventory`, authorized through the existing management/store-settings ability. New thin controller + Form Request + Resource call policy service. UI: Metode HPP, Rata-rata Bergerak (MAV), FIFO, current effective time and change history. Explain that changes affect future inventory calculations and existing stock carries its current value forward. Allow changes regardless of stock quantity or history. Use existing single-card form rhythm and shared controls.

Web receiving: show merchandise subtotal, Biaya pengiriman masuk, Nilai persediaan total, and per-line allocation in detail. Do not silently alter the visible purchase price. All display formatting and labels come from model accessors/resources.

## 7. Cashier-app work

- Extend API client/controller parameters and models for delivery cost; preserve zero/default compatibility for older responses.
- Add delivery input to Stock Receiving, restore it from saved server drafts, and include it on update as well as create.
- Show authoritative document totals and allocation detail after save/completion. Local preview can calculate draft totals but must be labeled and must not become authoritative COGS.
- Retain current inventory connectivity and Supervisor Mode rules. This feature does not add a new offline receiving queue.
- Do not add FIFO layers or a local costing engine to SQLite. Do not send cached policy or calculated COGS as sale financial authority.
- Keep queued receipt JSON/fingerprints unchanged. If optional server costing metadata is cached locally, store it outside the immutable outbound receipt payload. Bump SQLite version only for an actual persisted change and test upgrade from version 10 plus a fresh install.
- Keep COGS off customer receipts, checkout, and ordinary cashier screens. Add pending-cost indicators only where management reporting actually requires them.
- Verify receiving form, draft editing, and detail totals at 960×600; preserve all fields, horizontal table access, shared toast behavior, and touch targets.

## 8. Reporting and reconciliation

Report merchandise COGS, allocated inbound delivery, total COGS, margin before inbound delivery, and gross profit after delivery. Include component reversals and posted shortfall corrections once.

Show full revenue with explicit pending/provisional item counts and amounts. Never compute apparently final profit by counting pending COGS as zero. Final-only metrics use revenue and costs from the same finalized cohort; all-sales estimated figures must be visibly provisional.

Separate receiving acquisition charges from charges recognized on sold stock. Freight attached to unsold stock remains part of inventory, not a second period expense. Corrections are recognized by posting date; show links to source sales for analysis rather than silently restating prior dates.

Reconciliation invariants:

- Every valued record: merchandise component + delivery component = total.
- Both methods: available layer quantities minus outstanding shortfall quantities = balance quantity; available layer carrying values minus outstanding provisional shortfall values = balance component values.
- MAV pools also reconcile to opening pools + component inflows − recognized component issues + applicable inventory corrections. Internal layer redistribution is value-neutral across the complete issue reconciliation and never adds COGS twice.
- Layer acquisition values, carrying withdrawals, and signed value adjustments reconcile to remaining carrying values. Zero remaining quantity has zero carrying value.
- Sale item, issue, and its allocations agree on originating policy/method. Return reversals and corrections preserve source policy references, while any new inventory posting separately snapshots the current policy. Policy changes alone do not mutate layers or balances.
- Sale issue quantity equals stored base quantity, even after product unit edits.

Add a read-only reconciliation command under the Inventory domain, with business/location filters and nonzero exit on discrepancies. It must report evidence, never auto-repair valuation.

## 9. Delivery sequence and progress

Each stage should be separately reviewable across the two repositories where applicable.

- [x] Inspect current backend and cashier-app touchpoints.
- [x] Record requirements, proposed boundaries, contracts, and verification fixtures.
- [x] Stage 1: policy/schema and exact monetary allocation. Versioned method changes, posting serialization, receiving component fields, allocation helper, and foundational tests.
- [x] Stage 2: shared costing engine. Continuous receipt layers, quantity allocations under both methods, MAV carrying-value adjustments, FIFO costing, movement component snapshots, shortfalls, and reconciliation command. Import callers use the current product-unit contract and their acceptance tests pass; eager MAV layer adjustment performance remains a release check.
- [x] Stage 3: sales and reversals. Authoritative COGS in SaleStockProcessor; statuses, per-item method, receipt settlements, corrections, explicit return-cost source reversals, and retries. Commercial sale payloads remain unchanged; confidential costs stay server-side.
- [x] Stage 4: management web UI and reporting. Inventory settings/history, receiving charge input/detail, method-neutral balance labels/exports, cost breakdowns, and pending/provisional coverage. Also corrected date-range handling that excluded date-cast sales at the end boundary.
- [x] Stage 5: Flutter client. Receiving delivery input/draft/detail and bootstrap/model compatibility. No SQLite schema change: policy metadata uses the existing JSON cache and no receipt payload changes. All 217 app tests passed.
- [ ] Stage 6: cross-repository acceptance. Exercise real app → sync → worker → receiving settlement → return → report/reconciliation; verify permissions, layout, concurrency, and failure recovery.

Do not release partially implemented costing writers. Keep rollout behind a coherent feature capability until receipt, sale, return, adjustment, and opname all obey the same invariants.

## 10. Verification fixtures

### Exact example: FIFO versus MAV, including freight

Receipt 1: 10 units at Rp8,000 merchandise/unit plus Rp10,000 delivery. Receipt 2: 5 units at Rp11,000 merchandise/unit plus Rp5,000 delivery. Total available: 15 units, merchandise Rp135,000, freight Rp15,000, combined Rp150,000.

Sell 12 units:

- FIFO: merchandise COGS Rp102,000; delivery COGS Rp12,000; total Rp114,000. Remaining: 3 units, merchandise Rp33,000, delivery Rp3,000, total Rp36,000.
- MAV: merchandise COGS Rp108,000; delivery COGS Rp12,000; total Rp120,000. Remaining: 3 units, merchandise Rp27,000, delivery Rp3,000, total Rp30,000.

### Additional required tests

- Delivery Rp1 split across three equal-value lines: deterministic residual distribution; no lost or duplicated cents.
- Box receiving and fractional base-unit sales; final issue clears all component residuals.
- Duplicate sync, concurrent worker, failure after allocation before commit, worker retry, and simultaneous receiving/sale.
- Method change races with receiving/sale/worker: committed ordering selects exactly one policy; cross-business policy/layer access rejected.
- FIFO to MAV with stock on hand, MAV to FIFO with stock on hand, zero and negative stock transitions: quantity and both component values preserved, historical sale snapshots unchanged.
- Repeated FIFO/MAV switches with and without intervening movements: receipt layer ids and order persist; no synthetic carry-forward layer, collapsed receipt, reset to acquisition values, or policy-change effect on quantity/value/COGS.
- MAV mixed-layer withdrawals: recognized cost follows the pooled average, quantity provenance follows oldest receipts, surviving carrying values reconcile through explicit adjustments, and original acquisition values stay unchanged. Subsequent FIFO uses those adjusted carrying values.
- Large MAV layer counts: measure lock duration, adjustment row growth, posting throughput, and reconciliation query performance against a representative catalog/receipt workload before selecting eager versus equivalent lazy adjustment storage.
- Sale accepted before switch but posted after switch uses the new method; already posted sale retried after switch retains its original method. Returns and outstanding shortfall settlement across switches preserve original cost components.
- Late offline sales follow documented posting order without recalculating previous sales.
- Sell before receiving; partial settlement at changed merchandise/freight costs; corrections included exactly once.
- Partial return spanning two FIFO layers; repeat returns; void after corrections; unsellable returns; return before shortfall settlement.
- Stock Adjustment and Stock Opname shortage/surplus/zero delta; unchanged campaign freeze enforcement.
- Zero purchase cost with no freight; positive freight with zero allocation denominator rejected.
- Delivery survives web/app draft edit; completed documents immutable; old requests without delivery remain valid.
- SQLite fresh creation and real upgrade only if schema changes; queued sale payload and fingerprint unchanged.
- Authorized report totals reconcile; restricted cashier responses never expose acquisition costs.
- Import/opening stock produces traceable acquisition records, not unexplained balance writes.

Backend testing: before every Laravel test run set APP_CONFIG_CACHE to an isolated nonexistent path under /tmp and verify the effective test connection/database is SQLite. Never trust phpunit.xml with an optimized local cache. Run touched inventory, receiving, sales sync, returns, settings, reports, tenancy, and API contract tests; run MySQL concurrency checks in an isolated disposable database because SQLite cannot establish InnoDB row-lock behavior. Run Pint on touched PHP then rerun affected tests; run frontend type checks/build for changed Vue.

App testing: targeted model/controller/API/widget tests, relevant SQLite upgrade tests, Flutter analyze, and real tablet acceptance. Treat hit-test warnings as failures for fit-sensitive widget tests.

Documentation-only validation for this plan: check patch whitespace, referenced current paths, scope consistency, and arithmetic. Runtime verification belongs to implementation stages; no application behavior is claimed by this document.

## 11. Completion criteria

- Both methods calculate traceable COGS and inventory value through every supported stock writer.
- Sale items retain their actual policy/method and cost components; pending and provisional values are never presented as final.
- Web and app receiving capture delivery without changing the supplier purchase price or charging freight twice.
- Partial returns and negative-stock settlements reconcile in both methods.
- Authorized users can change methods at any time; only future postings use the new version, with quantity/value-preserving transitions. Unauthorized users cannot change policies or access confidential costs.
- Reports, exports, movement detail, acquisition records, and balances reconcile per business/location/product.
- Acceptance fixtures pass in both repositories and the app works at supported tablet dimensions.

## 12. Deferred extensions

Per-location policy overrides; retroactive method conversion or historical recalculation; freight added after receipt completion; multiple acquisition charge types and allocation bases (weight, volume, quantity, manual); stock transfers and in-transit layers; strict event-time replay; accounting journal integration. Prospective method changes with existing stock are included in the first release. Deferred extensions require separate design and acceptance criteria.

## 13. Execution notes and remaining acceptance gates

- Implementation uses LayerCostingEngine, InventoryValuationService, InventoryCostingPolicyService, and SaleReturnCostService under app/Services/Inventory. Merchandise/delivery allocation uses scaled integers; existing commercial input boundaries still normalize quantities and unit prices before posting.
- Added three forward migrations for policies, layers, allocations, MAV value adjustments, balance/sale/receiving components, negative-stock shortfalls, receipt settlements, and explicit return reversals. These have run in isolated SQLite and a guarded disposable local MySQL database; no migration has been applied to the user's application database.
- Method changes preserve receipt ids and original acquisition values. FIFO consumes current carrying values after MAV adjustments. Posted sale snapshots stay immutable; settlement corrections are separate records included by the gross-profit report.
- Partial returns record their original allocation/settlement portions. Returning uncovered sellable stock cancels its original obligation rather than creating available stock. Unsellable provisional returns reserve their subsequent settlement portions so later returns cannot reuse them.
- The app retains existing online inventory submission and Supervisor Mode. It stores read-only method metadata in the existing bootstrap cache. Receiving detail shows merchandise, allocated freight, and landed totals; customer receipt and queued commercial payload formats are unchanged.
- Verified: core/new costing tests, receiving/adjustment/opname tests, sale integrity/history tests, report tests, settings authorization, PHP static analysis for the new costing core, web type check/build, Flutter analysis, and the full 217-test app suite.
- Aligned the three import callers (without changing the concurrent ProductCatalogService implementation) with its current `units` array contract. All 20 import tests pass, including an explicit opening-stock acquisition-layer assertion.
- The broad cashier API snapshot differs only on pre-existing Z-report receipt text after adding the intentional bootstrap metadata to its fixture. Do not refresh unrelated receipt expectations as part of costing. Two broad device tests also contain fixed timestamps outside the request's rolling acceptance window.
- MySQL row-lock acceptance passed using two independent connections: policy change waits for posting, concurrent issue waits for the last-layer allocation, and a subsequent issue cannot reuse the exhausted layer. This caught and fixed MySQL's 64-character index-name limit in the new adjustment ledger migration.
- Still required before release: a real tablet/web walkthrough and representative large-layer MAV performance measurement. Existing production data reconstruction and deployment were not performed.
- Stock surplus uses the carrying merchandise cost (catalog fallback when empty), with zero new delivery charge. The valuation rule is disclosed on web/app adjustment forms and in the management Stock Opname approval confirmation; shortages use the selected costing strategy.

Final verification recorded in this implementation session:

- Focused SQLite backend run: 84 passing tests, 1 explicitly skipped MySQL-only test; 1,604 assertions.
- Import run: 20 passing tests; 229 assertions.
- Targeted receiving/sale-sync API run: 4 passing tests; 169 assertions.
- MySQL-only run: 1 passing test; 14 assertions, exercising independent connection contention and exhausted-layer protection. The disposable verification database was removed after testing; rerunning requires recreating that explicitly named disposable schema.
- Full Flutter suite: 217 passing tests. Final affected inventory model/widget rerun: 21 passing tests. Flutter analysis: no issues.
- New costing core PHP static analysis: zero errors. Web TypeScript check and production build: passed. Patch whitespace check: passed.
- The existing broad API snapshot remains different on Z-report formatting only; this implementation updated only the new bootstrap metadata in the snapshot. Those receipt-text expectations and fixed-date device tests remain outside this feature's changes.
