# PrimaPOS Multi Location Pricing

## Document Status

- Status: Implemented in working tree and pending review
- Last updated: 4 October 2026
- Product: PrimaPOS
- Intended readers: Product, engineering, operations, and QA
- Implementation status: Complete and awaiting migration and product review

## 1. Summary

PrimaPOS will support businesses operating more than one location where the same product may have a different normal selling price at each location. It will also support immediate and scheduled changes to normal selling prices without treating those changes as promotions or discounts.

The proposed model has one standard price for each product unit and optional location-specific overrides. A location uses its override when one is currently effective; otherwise, it automatically uses the standard price. Every change creates a new effective-dated price record so past prices remain auditable and completed sales remain unchanged.

This document defines the product behavior and requirements for review. It does not authorize implementation.

## 2. Problem Statement

PrimaPOS currently resolves a retail price from a product unit without considering the selling location. This is insufficient for multi-location businesses because operating costs, local demand, and local pricing decisions may differ between locations.

The business also needs to change a normal selling price immediately or on a future date. These changes are not promotions. They must not create promotional labels, crossed-out prices, campaign reporting, or discount calculations.

Without a centralized pricing rule, different parts of the system could return different amounts for the same product. Product management, shelf labels, cashier search, held transactions, offline caches, and checkout must all agree on the effective price.

## 3. Product Decision

The proposed pricing hierarchy is:

1. Use the active location-specific price for the product unit at the requested time.
2. If no location-specific price exists, use the active standard price for the product unit.
3. If neither price exists, the product unit cannot be sold.

Price changes are stored as effective-dated versions. Completed sales store the resolved price as a transaction snapshot. Promotions and manual discounts remain separate concepts that may adjust the resolved normal price later.

## 4. Goals

### 4.1 Business Goals

- Allow a business to maintain different normal selling prices by location.
- Let locations inherit standard prices without duplicating data.
- Allow authorized staff to change a price now or schedule a future change.
- Preserve a clear audit history of who changed a price, when it changed, and why.
- Ensure every selling surface uses the same effective price.

### 4.2 User Goals

- An Admin can see the standard price and the effective price at each location.
- An Admin can override a price for one or more locations.
- An Admin can schedule a future standard or location price.
- An Admin can return a location to the standard price without copying the standard amount.
- A cashier receives the correct price for the active location without choosing a pricing scope.
- A reviewer can determine which price record was used for a completed sale.

### 4.3 System Goals

- Resolve prices deterministically from product unit, location, and time.
- Prevent overlapping price periods within the same pricing scope.
- Keep historical sales stable when product prices change.
- Invalidate or refresh cashier data when an effective price changes.
- Use the same resolver for checkout, cashier product data, labels, and administrative displays.

## 5. Non Goals

The first version will not include:

- Promotional campaigns
- Buy one get one rules
- Customer-specific or membership pricing
- Quantity tiers or wholesale pricing
- Day-of-week or hour-of-day pricing rules
- Automatic competitor-based pricing
- Approval workflows involving multiple reviewers
- Spreadsheet import unless operational volume later demonstrates the need
- Automatic price calculation from margin targets or moving average cost

These features may be introduced later without changing the distinction between a normal price and a promotional adjustment.

## 6. Users and Permissions

### 6.1 Admin

An Admin can view and manage standard prices, location overrides, future prices, and price history for every accessible location in the business.

### 6.2 Manager

Manager access is an open product decision. The recommended default is that a Manager may view prices for assigned locations but cannot change prices until a specific pricing permission is introduced.

### 6.3 Cashier

A Cashier cannot configure prices. The cashier application receives the effective price for the location associated with its Mesin POS and Shift.

### 6.4 Authorization Requirements

- A user must not view or modify pricing outside their business.
- A location-specific price must reference a location belonging to the same business as the product.
- Server-side authorization must be applied even when the interface hides an action.

## 7. Pricing Concepts

### 7.1 Product Unit

Prices belong to a product unit rather than directly to a product. Each saleable unit, such as Piece, Box, or Carton, may have its own price.

### 7.2 Standard Price

The standard price is the business-wide fallback for a product unit. It applies to every location that does not currently have an effective location override.

### 7.3 Location Override

A location override replaces the standard price only for the selected location and effective period. It is still a normal selling price and must not be presented as a promotion.

### 7.4 Price Version

A price version contains an amount, scope, start time, optional end time, creator, and optional reason. A new amount creates a new version rather than overwriting the prior amount.

### 7.5 Effective Price

The effective price is the result returned by the pricing resolver for a product unit, location, and point in time.

## 8. Functional Requirements

### 8.1 View Effective Prices

The system must:

- Show the effective price for the active location on the product list.
- Identify whether the effective price comes from the standard price or a location override.
- Show the current standard price on the product detail page.
- Show the current effective price for every accessible location.
- Show the next scheduled price change when one exists.
- Display all monetary values using Indonesian currency formatting.

### 8.2 Change a Price Immediately

An authorized user must be able to:

1. Select the product unit.
2. Select either the standard scope or one or more locations.
3. Enter the new amount using the shared `CurrencyInput` control.
4. Select `Ubah sekarang`.
5. Optionally enter a reason.
6. Review the affected locations and current amounts.
7. Confirm the change.

The system must close the previous effective version and create the new version in one transaction.

### 8.3 Schedule a Future Price

An authorized user must be able to:

1. Select `Jadwalkan perubahan`.
2. Enter a future local date and time.
3. Enter the new amount.
4. Optionally enter a reason.
5. Review the current price, scheduled price, scope, and affected locations.
6. Confirm the schedule.

The interface must use the shared Indonesian date and time controls. The selected local time must be converted to UTC for storage using the applicable location timezone.

For a standard price affecting multiple locations, the interface must explain the timezone used for scheduling. The recommended first-version rule is to schedule the standard price using the business timezone. Location overrides use their location timezone.

### 8.4 Return a Location to the Standard Price

An authorized user must be able to choose `Gunakan harga standar` for a location override.

This action ends the override at the selected time. It must not create a new location row containing a copied standard amount. After the override ends, price resolution automatically falls back to the standard price that is effective at that time.

### 8.5 Cancel a Scheduled Price

An authorized user must be able to cancel a future price before it becomes effective.

Cancellation must:

- Preserve the record for audit purposes.
- Mark it inactive or deleted according to the established operational deletion rules.
- Restore the preceding schedule without creating overlapping effective periods.
- Use the interface term `Hapus` where the action is presented as removal, consistent with PrimaPOS terminology.

### 8.6 View Price History

The system must show a chronological history containing:

- Product and unit
- Scope, either `Harga standar` or a location name
- Amount
- Start and end time
- Status, such as current, scheduled, ended, or cancelled
- Reason when supplied
- User who created the change
- Creation timestamp

Historical rows must not be editable. Corrections require a new price version.

### 8.7 Cashier Price Resolution

The cashier product API and checkout process must resolve prices using the Mesin POS location.

The system must:

- Return only the effective normal price to the cashier.
- Avoid promotion or discount styling for a location price.
- Re-resolve the price on the server during checkout.
- Never trust a client-submitted price as the sale authority.
- Store the resolved amount in the sale item snapshot.
- Store a reference to the resolved price version when available.

### 8.8 Price Changes While a Cart Is Open

If the authoritative price differs from the price currently shown in the cart, the cashier must be informed before payment is completed.

Recommended behavior:

- Refresh the affected cart line to the current effective price.
- Show a clear message such as `Harga Beras 5 kg berubah dari Rp72.000 menjadi Rp74.000.`
- Require the operator to acknowledge the change before continuing payment.
- Recalculate item discounts and receipt totals from the new normal price.

Held transactions must follow the same rule when recalled. A held cart is not a guarantee of the prior product price.

### 8.9 Labels

Shelf and product labels that display a selling price must use the effective price for the selected location and print time. Label creation must require a location when multiple locations are available.

The printed label batch must continue storing its price snapshot so reprints remain reproducible.

## 9. User Experience Requirements

### 9.1 Product List

The `Harga jual` column shows the effective price for the active location.

When the value comes from a location override, show a quiet `Harga khusus` status label. Do not use discount colors, crossed-out amounts, or promotional language.

### 9.2 Product Form

The product unit section shows:

- `Harga standar`
- Current standard amount
- Next scheduled standard amount, when present
- `Ubah harga`
- `Atur harga lokasi`
- `Lihat riwayat`

The location switcher must not silently change which price a form edits. Every editor must state its scope explicitly.

### 9.3 Location Pricing View

The location pricing view should provide a compact matrix with one row per location and columns for:

- Location
- Effective price
- Source, standard or location override
- Start time
- Next scheduled price
- Actions

The view must support search when the business has many locations.

### 9.4 Price Editor

The editor must show:

- Product and unit
- Pricing scope
- Current effective price
- New price
- `Ubah sekarang` or `Jadwalkan perubahan`
- Effective date and time when scheduled
- Optional reason
- A review summary before confirmation

All user-facing copy remains primarily in Indonesian. Common retail terms such as POS and Shift remain untranslated.

## 10. Price Resolution Rules

For a requested product unit, location, and timestamp:

1. Find an active location price where the start time is less than or equal to the requested time and the end time is null or greater than the requested time.
2. If more than one result is found, reject the inconsistent pricing state and log an operational error.
3. If one location price is found, return it.
4. Otherwise, perform the same lookup for the standard scope.
5. If one standard price is found, return it.
6. Otherwise, return no price and prevent the unit from being sold.

Effective periods use half-open intervals:

```text
starts_at <= requested_time < ends_at
```

This avoids two versions being considered active at the exact transition time.

## 11. Data Requirements

### 11.1 Product Prices

The existing `product_prices` structure should evolve to support the following conceptual fields:

| Field                         | Requirement                          |
| ----------------------------- | ------------------------------------ |
| `product_unit_id`             | Required product unit reference      |
| `location_id`                 | Nullable; null means standard price  |
| `price_type`                  | `retail` for the initial version     |
| `amount`                      | Required non-negative decimal amount |
| `starts_at`                   | Required effective start timestamp   |
| `ends_at`                     | Nullable exclusive end timestamp     |
| `change_reason`               | Nullable human-readable audit reason |
| `created_by`                  | Nullable user reference for audit    |
| `is_active`                   | Administrative activation state      |
| `created_at` and `updated_at` | Standard timestamps                  |
| `deleted_at`                  | Soft deletion timestamp              |

Recommended non-unique indexes:

- `product_unit_id`
- `location_id`
- `starts_at`
- Composite index on `product_unit_id`, `location_id`, `price_type`, and `starts_at`

No database foreign-key constraints or unique indexes will be added, in accordance with PrimaPOS engineering rules.

### 11.2 Sale Items

`sale_items.unit_price` remains the authoritative historical monetary snapshot.

A nullable `product_price_id` reference is recommended to identify the source price version. Historical display and financial calculations must continue using the snapshot even if the source record is later removed.

### 11.3 Audit Logging

Creating, scheduling, cancelling, ending, or deleting a price must create an activity log entry that identifies:

- Product and unit
- Scope
- Previous amount when applicable
- New amount when applicable
- Effective time
- Acting user
- Reason when supplied

## 12. Validation and Business Rules

- A price amount must be zero or greater.
- A start time is required for every new price version.
- An end time, when provided, must be later than the start time.
- Effective periods must not overlap for the same product unit, location scope, and price type.
- Standard and location periods may overlap because they belong to different scopes.
- A location override may equal the standard amount, although the interface should warn that the override is unnecessary.
- A location must belong to the same business as the product.
- A deleted or inactive location cannot receive a new override.
- A deleted or inactive product unit cannot receive a new price.
- All validations must execute on the server.
- Price creation and closure must occur inside a database transaction.
- Concurrent changes to the same pricing scope must be serialized through row locking or an equivalent transactional strategy.

## 13. Technical Boundaries

### 13.1 Central Price Resolver

All consumers must call one domain service that accepts:

```text
product unit
location
requested timestamp
```

The resolver returns the selected price version, amount, and source scope. Direct ad hoc queries for a current price should be removed from selling and labeling flows.

### 13.2 Pricing Management Service

A transactional catalog pricing service owns:

- Immediate price changes
- Future scheduling
- Ending an override
- Cancelling a future price
- Overlap validation
- Activity logging

Controllers remain thin and validated request objects provide normalized input.

### 13.3 Cashier Cache Invalidation

A change to a `ProductPrice` must make the affected cashier catalog record appear updated. The current product resource timestamp must not rely only on product and product-unit timestamps.

Acceptable strategies include:

- Including the resolved price version timestamp in the cashier resource version.
- Maintaining a per-location catalog version that increments for pricing changes.

The selected strategy must also handle a scheduled price becoming effective without a database write at that exact time.

### 13.4 Timezone Handling

- Timestamps are stored in UTC.
- Location-specific schedules are entered and displayed in the location timezone.
- Standard schedules use the business timezone in the first version.
- Daylight saving behavior must use named timezones rather than fixed offsets when a location supports them.

## 14. Relationship to Promotions and Discounts

The pricing order is:

```text
effective normal price
-> promotion adjustment
-> manual item discount
-> receipt discount allocation
-> final sale amount
```

Only the first step is in scope for this PRD.

A location override or scheduled price change must not populate discount fields, produce a promotion label, or contribute to promotion reporting. Manual discount snapshots continue to be calculated from the resolved normal price.

## 15. Acceptance Criteria

### 15.1 Standard Price

- Given a product unit with a current standard price and no location override, every location receives the standard price.
- Changing the standard price creates a new version and leaves the previous version available in history.
- Completed sales created before the change keep their original unit price.

### 15.2 Location Override

- Given a current override for Location A, Location A receives the override while Location B receives the standard price.
- Ending the override causes Location A to use the standard price effective at that time.
- A location override is shown as a normal price, not as a promotion.

### 15.3 Scheduling

- A future price does not affect sales before its start time.
- At the exact start time, the new price becomes effective and the preceding version is no longer effective.
- The system rejects overlapping periods in the same scope.
- A cancelled future price never becomes effective.

### 15.4 Checkout

- Checkout resolves the price from the Shift location on the server.
- A manipulated client price cannot change the authoritative sale amount.
- The resolved amount and price version reference are stored with the sale item.
- A changed price in an open or recalled cart is disclosed to the operator before payment.

### 15.5 Cashier Synchronization

- A newly effective price reaches the relevant location's cashier catalog without requiring a product edit.
- A price change for Location A does not invalidate or change the effective catalog price for unrelated locations unless the standard price changed.
- Checkout remains correct even if a device has stale cached data.

### 15.6 Audit

- Price history identifies the scope, amount, period, creator, and reason.
- Historical rows cannot be overwritten through the interface.
- Activity logs use user-facing Indonesian descriptions and the established `Hapus` terminology.

## 16. Edge Cases

- A standard price changes while a location override is active. The location continues using its override and falls back to the then-current standard price when the override ends.
- An override is scheduled to end at the same time another override starts. The new override becomes active with no gap or overlap.
- A product has multiple sale units. Each unit resolves independently.
- A future standard price exists when a new location is created. The new location automatically inherits the effective standard schedule.
- A location is made inactive while it has scheduled prices. Those prices remain in history but are not offered for new sales.
- A price changes between adding an item and completing payment. Checkout detects and discloses the difference.
- A refund is processed after the original price changed. Refund calculations use the original sale item snapshot.
- A label is reprinted after the product price changed. Reprinting the old batch uses the label batch snapshot.
- The resolver finds multiple effective rows due to inconsistent data. It fails safely, records an operational error, and prevents checkout from choosing an arbitrary amount.

## 17. Reporting Requirements

The initial release does not require dedicated pricing analytics. Existing sales reports continue using sale snapshots.

The data model should permit future reporting for:

- Sales by price version
- Location price comparison
- Gross margin before and after a price change
- Scheduled price changes awaiting activation
- Price changes by user

## 18. Success Measures

After release:

- No completed sale uses a price from another location.
- No completed sale changes when a catalog price is edited later.
- Checkout price mismatches caused by stale cashier data are detected and disclosed.
- Authorized users can identify the source and history of an effective price without database access.
- Support can explain which price was used for a sale from stored audit data.

## 19. Rollout Plan

### Phase 1 Data Foundation

- Add pricing scope and audit fields.
- Treat existing price rows as standard prices.
- Normalize effective periods.
- Add a central resolver and overlap protection.
- Preserve all current sale snapshots.

### Phase 2 Selling Surfaces

- Update checkout to use location-aware resolution.
- Update cashier product data and cache invalidation.
- Update held transaction recall behavior.
- Update label pricing.
- Add automated tests for fallback, scheduling, concurrency, and stale clients.

### Phase 3 Administration UI

- Show effective location prices on the product list.
- Add standard and location price editors.
- Add scheduled changes and price history.
- Add the return-to-standard action.

### Phase 4 Operational Validation

- Test with at least two locations and multiple product units.
- Verify behavior across location and business timezones.
- Verify offline or stale cashier behavior.
- Verify sales, refunds, labels, and activity logs.
- Release behind a controlled business-level capability if required.

## 20. Risks and Mitigations

### Conflicting Price Periods

Risk: Two versions become effective in the same scope.

Mitigation: Validate inside a transaction, lock the relevant pricing scope, use half-open periods, and fail safely if inconsistent records are detected.

### Stale Cashier Data

Risk: A device shows an old price after a change or scheduled activation.

Mitigation: Version location catalogs, refresh affected products, re-resolve at checkout, and disclose cart price changes.

### Ambiguous Editing Scope

Risk: An Admin believes they are changing one location but changes the standard price.

Mitigation: Always display the scope explicitly, show affected locations before confirmation, and do not let the global location switcher silently choose the edit scope.

### History Corruption

Risk: Editing a price row changes reports or obscures what happened.

Mitigation: Make versions append-only and keep sale item amounts as immutable snapshots.

### Scheduling Across Timezones

Risk: A price starts at an unexpected local time.

Mitigation: Display the applicable timezone in the editor, store UTC, and test timezone conversion at boundaries.

## 21. Open Decisions for Review

The following decisions require approval before implementation:

1. May Managers change prices for their assigned locations, or is pricing Admin-only in the first version?
2. Should a reason be optional or required for price changes?
3. Should standard scheduled prices use the business timezone, or should the same standard price activate separately at local midnight in each location?
4. Should an immediate price change affect items already placed in an unpaid cart, or only items added afterward? The recommended approach is to use the current price at checkout and disclose the change.
5. Is bulk editing needed in the first release, or is per-product editing sufficient?
6. Should a zero selling price be permitted, or should the minimum normal price be greater than zero?
7. How quickly must scheduled changes appear on cashier devices when they become effective?
8. Does the initial release need price-change export or reporting?

## 22. Approval Checklist

- [ ] Pricing hierarchy approved
- [ ] Standard price and location override terminology approved
- [ ] Immediate and scheduled change behavior approved
- [ ] Cart price-change behavior approved
- [ ] Manager permission approved
- [ ] Timezone rule approved
- [ ] First-release scope approved
- [ ] Data retention and audit requirements approved
- [ ] Implementation may begin
