# Inventory costing contract

COGS is computed by the server during inventory posting. A successful sale sync acknowledges the commercial sale; it does not guarantee finalized COGS. No client-authored costing method or acquisition cost is accepted as a valuation input. The sale payload, receipt text, and idempotency fingerprint are unchanged.

`GET /api/bootstrap` adds `inventory_costing`: `method` (`mav` or `fifo`) and `receiving_delivery_cost` (true). Method metadata can be cached but is not authoritative for a future posting. No accounting-policy mutation is exposed to cashier devices.

`POST /api/cashier/inventory/receivings` and `PUT /api/cashier/inventory/receivings/{id}` accept optional numeric `delivery_cost`, default zero, nonnegative. Existing callers remain valid. Sending a positive charge when the total merchandise value is zero fails validation under `delivery_cost`. The server allocates freight by merchandise value when completing the document. Supplier unit prices are preserved.

Receiving detail (`draft` response) adds numeric `delivery_cost`, `delivery_cost_label`, and `landed_total_label`. Each displayed line adds `allocated_delivery_cost_label` and `landed_subtotal_label`. Labels are server formatted. Saved drafts retain the entered charge. Completed financial fields cannot be edited. Freight added after completion requires a future dedicated adjustment workflow.

Sale items persist `inventory_costing_policy_id`, `costing_method`, `costing_status`, `costed_at`, `merchandise_cost_total`, `delivery_cost_total`, combined `unit_cost` per base unit, and authoritative `cost_total`. Before posting the method and combined cost fields are null and status is pending. Provisional means stock was posted with a remaining negative-stock obligation. Final means that obligation has settled, possibly with linked correction entries. Original item snapshots are not rewritten by policy changes or receipt corrections.

Cashier sales/receipts do not expose confidential cost amounts. Authorized management reporting shows merchandise COGS and inbound freight separately and includes corrections once. Customer delivery charges are unrelated to inbound freight.

Method changes apply at committed server posting order. A pending sale uses the method current when its inventory is posted. Posted sale retries retain the original method. Both MAV and FIFO retain receipt layers; MAV records carrying-value adjustments that do not rewrite original purchase values.
